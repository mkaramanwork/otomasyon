<?php
namespace App\Http\Controllers;

use App\Models\Equipment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class EquipmentController extends Controller
{
    // Mevcut cihaz durumlarina gore ayri listeler; yeni tablo gerekmez.
    public function index()
    {
        $all = Equipment::with('calibrations')->get()->map(function ($eq) {
            $latest = $eq->calibrations->sortByDesc(function ($c) {
                return sprintf('%s-%010d', substr((string) $c->performed_at, 0, 10), $c->id);
            })->first();
            $eq->latest_calibration_for_list = $latest;

            // Cihaz duzenleme ekraninda girilen hedef tarih onceliklidir.
            // Bos ise mevcut en son kalibrasyon kaydindan gecerlilik tarihi alinir.
            $due = $eq->calibration_due_at ?: ($latest ? $latest->valid_until : null);
            $eq->calibration_valid_until = $due ? substr((string) $due, 0, 10) : null;
            $eq->days_left = $due
                ? (int) Carbon::today()->diffInDays(Carbon::parse($due)->startOfDay(), false)
                : null;
            return $eq;
        });

        $activeEquipments = $all->where('status', 'active')->values();
        $inactiveEquipments = $all->where('status', 'inactive')->values();
        $outOfServiceEquipments = $all->where('status', 'out_of_service')->values();
        // Eski 30 gun kontrolu korunur; gecikenler ayri tabloda gorunur.
        $overdueEquipments = $activeEquipments->filter(fn ($eq) => $eq->days_left !== null && $eq->days_left < 0)->values();
        $upcomingEquipments = $activeEquipments->filter(fn ($eq) => $eq->days_left !== null && $eq->days_left >= 0 && $eq->days_left <= 30)->values();
        $criticalEquipments = $overdueEquipments->concat($upcomingEquipments)->values();

        // Eski mail_alert sablonunu koru. Liste acilisinda ayni cihaza
        // her defasinda mail atmamak icin yalnizca FILE cache kullan.
        // Bu akis Scheduler, yeni route veya veritabani tablosu istemez.
        foreach ($criticalEquipments as $critical) {
            $dateKey = Carbon::today()->toDateString();
            $dueKey = (string) $critical->calibration_valid_until;
            $cacheKey = 'equipment-calibration-alert:' . sha1($critical->id . '|' . $dueKey . '|' . $dateKey);
            try {
                if (!Cache::store('file')->add($cacheKey, true, Carbon::now()->endOfDay())) {
                    continue;
                }
                try {
                    Mail::send('equipment.mail_alert', ['equipment' => $critical], function ($message) use ($critical) {
                        $message->to('mrt.krmn.55@gmail.com')
                            ->subject('Kalibrasyon hatirlatmasi - ' . $critical->name . ' (' . $critical->days_left . ' gun)');
                    });
                } catch (\Throwable $e) {
                    Cache::store('file')->forget($cacheKey);
                    Log::warning('Kalibrasyon hatirlatma maili gonderilemedi', [
                        'equipment_id' => $critical->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Kalibrasyon hatirlatma cache sorunu', [
                    'equipment_id' => $critical->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return view('equipment.index', compact('activeEquipments', 'inactiveEquipments', 'outOfServiceEquipments', 'criticalEquipments', 'overdueEquipments', 'upcomingEquipments'));
    }

    // Dosyayi mevcut equipment.show route'u uzerinden sunar; yeni route gerekmez.
    public function show(Request $request, Equipment $equipment)
    {
        if ($request->query('certificate_id') !== null) {
            $calibrationId = $request->query('certificate_id');
            abort_unless(ctype_digit((string) $calibrationId), 404);
            $calibration = $equipment->calibrations()->whereKey($calibrationId)->firstOrFail();
            $path = $calibration->certificate_file;
            abort_unless(is_string($path) && $path !== '' && str_starts_with($path, 'certificates/'), 404);
            $disk = Storage::disk('public');
            abort_unless($disk->exists($path), 404, 'Kalibrasyon sertifikasi depolamada bulunamadi.');
            abort_unless(strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf', 404);
            $absolute = $disk->path($path);
            $filename = 'kalibrasyon-' . $equipment->id . '-' . $calibration->id . '.pdf';
            return response()->file($absolute, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        $equipment->load(['calibrations', 'maintenances', 'iqcRecords', 'eqcRecords']);
        return view('equipment.show', compact('equipment'));
    }

    // En son kalibrasyona gore cihaz hedef tarihini senkronize et.
    private function syncCalibrationDueDate(Equipment $equipment): void
    {
        $latest = $equipment->calibrations()
            ->orderByDesc('performed_at')->orderByDesc('id')->first();
        if ($latest && $latest->valid_until) {
            $equipment->calibration_due_at = $latest->valid_until;
            $equipment->save();
        }
    }

    // Kalibrasyon kaydi (PDF istege bagli, en fazla 2 MB).
    public function storeCalibration(Request $request, Equipment $equipment)
    {
        $validated = $request->validate([
            'certificate_no' => 'required|string|max:255',
            'provider' => 'required|string|max:255',
            'performed_at' => 'required|date',
            'valid_until' => 'required|date|after_or_equal:performed_at',
            'result' => 'nullable|string',
            'certificate_file' => 'nullable|file|mimes:pdf|max:2048',
        ]);

        $path = null;
        if ($request->hasFile('certificate_file')) {
            try {
                $path = $request->file('certificate_file')->store('certificates', 'public');
            } catch (\Throwable $e) {
                Log::error('Kalibrasyon PDF yukleme hatasi', [
                    'equipment_id' => $equipment->id,
                    'exception' => $e->getMessage(),
                ]);
                return back()->withInput()->withErrors([
                    'certificate_file' => 'PDF dosyasi kaydedilemedi. Depolama izinlerini kontrol edin.',
                ]);
            }
            if (!$path) {
                return back()->withInput()->withErrors([
                    'certificate_file' => 'PDF dosyasi depolama alanina yazilamadi.',
                ]);
            }
            $validated['certificate_file'] = $path;
        }

        try {
            $calibration = $equipment->calibrations()->create($validated);
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
            Log::error('Kalibrasyon kaydi olusturulamadi', [
                'equipment_id' => $equipment->id,
                'exception' => $e->getMessage(),
            ]);
            return back()->withInput()->withErrors([
                'calibration' => 'Kalibrasyon kaydi olusturulamadi. Hata ayrintisi Laravel logunda.',
            ]);
        }

        $this->syncCalibrationDueDate($equipment);

        try {
            Mail::send('equipment.mail_calibration', [
                'equipment' => $equipment, 'calibration' => $calibration,
            ], function ($message) use ($equipment, $calibration) {
                $message->to('mrt.krmn.55@gmail.com')
                    ->cc(['yonetici@firma.com'])
                    ->subject("Yeni Kalibrasyon - {$equipment->name} ({$calibration->certificate_no})");
            });
        } catch (\Throwable $e) {
            Log::warning('Kalibrasyon kaydi olustu ancak bildirim e-postasi gonderilemedi', [
                'equipment_id' => $equipment->id,
                'calibration_id' => $calibration->id,
                'exception' => $e->getMessage(),
            ]);
            return back()->with('warning', 'Kalibrasyon kaydedildi; bildirim e-postasi gonderilemedi.');
        }

        return back()->with('success', 'Kalibrasyon kaydi ve sertifika basariyla kaydedildi.');
    }

    // Mevcut kalibrasyon kaydini gunceller. Sertifika PDF istege baglidir.
    public function updateCalibration(Request $request, Equipment $equipment, $calibration)
    {
        // Baska bir cihazin kalibrasyon kaydini degistirmeyi engelle.
        $record = $equipment->calibrations()->whereKey($calibration)->firstOrFail();

        $validated = $request->validate([
            'certificate_no' => 'required|string|max:255',
            'provider' => 'required|string|max:255',
            'performed_at' => 'required|date',
            'valid_until' => 'required|date|after_or_equal:performed_at',
            'certificate_file' => 'nullable|file|mimes:pdf|max:2048',
        ]);

        $newPath = null;
        if ($request->hasFile('certificate_file')) {
            try {
                $newPath = $request->file('certificate_file')->store('certificates', 'public');
            } catch (\Throwable $e) {
                Log::error('Kalibrasyon sertifikasi yuklenemedi', [
                    'equipment_id' => $equipment->id,
                    'calibration_id' => $record->id,
                    'exception' => $e->getMessage(),
                ]);
                return back()->withInput()->withErrors([
                    'certificate_file' => 'Sertifika PDF kaydedilemedi. Depolama izinlerini kontrol edin.',
                ]);
            }
            if (!$newPath) {
                return back()->withInput()->withErrors([
                    'certificate_file' => 'Sertifika PDF depolama alanina yazilamadi.',
                ]);
            }
        }

        // Eski PDF, yeni dosya secilmemisse aynen korunur.
        $oldPath = $record->certificate_file;
        try {
            $record->certificate_no = $validated['certificate_no'];
            $record->provider = $validated['provider'];
            $record->performed_at = $validated['performed_at'];
            $record->valid_until = $validated['valid_until'];
            if ($newPath !== null) {
                $record->certificate_file = $newPath;
            }
            $record->save();
        } catch (\Throwable $e) {
            if ($newPath !== null) {
                Storage::disk('public')->delete($newPath);
            }
            Log::error('Kalibrasyon kaydi guncellenemedi', [
                'equipment_id' => $equipment->id,
                'calibration_id' => $record->id,
                'exception' => $e->getMessage(),
            ]);
            return back()->withInput()->withErrors([
                'calibration' => 'Kalibrasyon bilgileri guncellenemedi. Laravel logunu kontrol edin.',
            ]);
        }

        $this->syncCalibrationDueDate($equipment);

        if ($newPath !== null) {
            // Eski sertifikayi silmeyerek dosya kaybini onle.
            Log::info('Kalibrasyon PDF degistirildi', [
                'equipment_id' => $equipment->id,
                'calibration_id' => $record->id,
                'old_file' => $oldPath,
                'new_file' => $newPath,
            ]);
        }
        return back()->with('success', 'Kalibrasyon bilgileri guncellendi.');
    }

    // ➕ Bakım Kaydı
    public function storeMaintenance(Request $request, Equipment $equipment)
    {
        $maintenance = $equipment->maintenances()->create($request->validate([
            'type'=>'required',
            'performed_at'=>'required|date',
            'checklist'=>'nullable',
            'result'=>'nullable'
        ]));

        // ✅ Mail gönder
        Mail::send('equipment.mail_maintenance', ['equipment'=>$equipment,'maintenance'=>$maintenance], function($message) use ($equipment,$maintenance) {
            $message->to('mrt.krmn.55@gmail.com')
                    ->cc(['yonetici@firma.com'])
                    ->subject("Yeni Bakım Kaydı - {$equipment->name}");
        });

        return back()->with('success','Bakım kaydı eklendi ve mail gönderildi ✅');
    }

    // ➕ IQC Kaydı
    public function storeIqc(Request $request, Equipment $equipment)
    {
        $iqc = $equipment->iqcRecords()->create($request->validate([
            'date'=>'required|date',
            'material'=>'required',
            'value'=>'required',
            'rule_status'=>'required',
            'note'=>'nullable'
        ]));

        // ✅ Mail gönder
        Mail::send('equipment.mail_iqc', ['equipment'=>$equipment,'iqc'=>$iqc], function($message) use ($equipment,$iqc) {
            $message->to('mrt.krmn.55@gmail.com')
                    ->subject("Yeni IQC Kaydı - {$equipment->name}");
        });

        return back()->with('success','IQC kaydı eklendi ve mail gönderildi ✅');
    }

    // ➕ EQC Kaydı
    public function storeEqc(Request $request, Equipment $equipment)
    {
        $eqc = $equipment->eqcRecords()->create($request->validate([
            'provider'=>'required',
            'round_no'=>'required',
            'result'=>'required',
            'z_score'=>'nullable',
            'action_plan'=>'nullable'
        ]));

        // ✅ Mail gönder
        Mail::send('equipment.mail_eqc', ['equipment'=>$equipment,'eqc'=>$eqc], function($message) use ($equipment,$eqc) {
            $message->to('m.karaman.work@gmail.com')
                    ->subject("Yeni EQC Kaydı - {$equipment->name}");
        });

        return back()->with('success','EQC kaydı eklendi ve mail gönderildi ✅');
    }

    // ➕ Yeni Cihaz
    public function create()
    {
        return view('equipment.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'tag' => 'required|unique:equipment',
            'name' => 'required',
            'model' => 'nullable',
            'serial_no' => 'nullable',
            'purchase_date' => 'nullable|date',
            'calibration_due_at' => 'nullable|date',
            'status' => 'required'
        ]);

        $equipment = Equipment::create($validated);

        // ✅ Mail gönder
        Mail::send('equipment.mail_new', ['equipment'=>$equipment], function($message) use ($equipment) {
            $message->to('m.karaman.work@gmail.com')
                    ->subject("Yeni Cihaz Eklendi - {$equipment->name}");
        });

        return redirect()->route('equipment.index')->with('success','Cihaz başarıyla eklendi ve mail gönderildi ✅');
    }
    // ✏️ Cihaz Güncelleme Formu
    public function edit(Equipment $equipment)
    {
        return view('equipment.edit', compact('equipment'));
    }

    // ✏️ Cihaz Güncelle
    public function update(Request $request, Equipment $equipment)
    {
        $validated = $request->validate([
            'tag' => 'required|unique:equipment,tag,'.$equipment->id,
            'name' => 'required',
            'model' => 'nullable',
            'serial_no' => 'nullable',
            'purchase_date' => 'nullable|date',
            'calibration_due_at' => 'nullable|date',
            'status' => 'required'
        ]);

        $equipment->update($validated);

        // ✅ Mail gönder
        Mail::send('equipment.mail_update', ['equipment'=>$equipment], function($message) use ($equipment) {
            $message->to('m.karaman.work@gmail.com')
                    ->cc(['bakim@firma.com','kalibrasyon@firma.com'])
                    ->subject("Cihaz Güncellendi - {$equipment->name} ({$equipment->tag})");
        });

        return redirect()->route('equipment.index')->with('success','Cihaz güncellendi ve mail gönderildi ✅');
    }

    // ❌ Cihaz Sil
    public function destroy(Equipment $equipment)
    {
        $equipment->delete();

        // ✅ Mail gönder
        \Mail::send('equipment.mail_destroy', ['equipment'=>$equipment], function($message) use ($equipment) {
            $message->to('m.karaman.work@gmail.com')
                    ->cc(['bakim@firma.com','kalibrasyon@firma.com'])
                    ->subject("Cihaz Silindi - {$equipment->name} ({$equipment->tag})");
        });

        return redirect()->route('equipment.index')->with('success','Cihaz başarıyla silindi ve mail gönderildi ✅');
    }

}   