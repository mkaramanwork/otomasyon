<?php

namespace App\Http\Controllers;

use App\Models\Personnel;
use App\Models\OrientationPlan;
use App\Models\OrientationActivity;
use App\Models\Competency;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class PersonnelController extends Controller
{
    // 📋 Personel Listeleme
    public function index()
    {
        $personnel = Personnel::with('orientationPlans.activities','competencies')->get();
        return view('personnel.index', compact('personnel'));
    }

    // ➕ Personel Ekleme Formu
    public function create()
    {
        return view('personnel.create');
    }

    // ➕ Personel Kaydet
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'=>'required',
            'title'=>'required',
            'duty'=>'required',
            'start_date'=>'required|date',
            'deputy'=>'nullable'
        ]);

        $personnel = Personnel::create($validated);

        // ✅ Mail gönder
        Mail::send('personnel.mail', [
            'type'=>'new',
            'personnel'=>$personnel
        ], function($message) use ($personnel) {
            $message->to('m.karaman.work@gmail.com')
                    ->cc(['kalite@firma.com'])
                    ->subject("Yeni Personel - {$personnel->name}");
        });

        return redirect()->route('personnel.index')->with('success','Personel eklendi ve mail gönderildi ✅');
    }

    // 📄 Personel Detay
    public function show(Personnel $personnel)
    {
        // Existing orientation and legacy competencies stay unchanged.
        $personnel->load('orientationPlans.activities.labParameter','competencies',
            'methodCompetencies.labParameter', 'methodCompetencies.events.changedBy');
        $labParameters = \App\Models\LabParameter::query()
            ->orderBy('method_tr')->orderBy('parameter')->get();
        $managerId = (int) \Illuminate\Support\Facades\DB::table('lab_report_settings')
            ->value('laboratory_manager_user_id');
        $canManageMethods = auth()->check()
            && \Illuminate\Support\Facades\Gate::allows('approve-lab-reports')
            && $managerId > 0 && $managerId === (int) auth()->id();
        return view('personnel.show', compact('personnel', 'labParameters', 'canManageMethods'));
    }

    // ✏️ Personel Güncelleme Formu
    public function edit(Personnel $personnel)
    {
        return view('personnel.edit', compact('personnel'));
    }

    // ✏️ Personel Güncelle
    public function update(Request $request, Personnel $personnel)
    {
        $validated = $request->validate([
            'name'=>'required',
            'title'=>'required',
            'duty'=>'required',
            'start_date'=>'required|date',
            'deputy'=>'nullable'
        ]);

        $personnel->update($validated);

        Mail::send('personnel.mail', [
            'type'=>'update',
            'personnel'=>$personnel
        ], function($message) use ($personnel) {
            $message->to('m.karaman.work@gmail.com')
                    ->subject("Personel Güncellendi - {$personnel->name}");
        });

        return redirect()->route('personnel.index')->with('success','Personel güncellendi ve mail gönderildi ✅');
    }

    // ➕ Oryantasyon Planı
    public function storeOrientationPlan(Request $request, Personnel $personnel)
    {
        $validated = $request->validate([
            'department'=>'required',
            'purpose'=>'required'
        ]);

        $plan = $personnel->orientationPlans()->create($validated);

        Mail::send('personnel.mail', [
            'type'=>'orientation',
            'personnel'=>$personnel,
            'plan'=>$plan
        ], function($message) use ($personnel) {
            $message->to('m.karaman.work@gmail.com')
                    ->subject("Oryantasyon Planı - {$personnel->name}");
        });

        return back()->with('success','Oryantasyon planı eklendi ve mail gönderildi ✅');
    }

    // ➕ Faaliyet Ekle
    public function storeActivity(Request $request, OrientationPlan $plan)
    {
        $validated = $request->validate([
            'activity'=>'required',
            'trainer'=>'required',
            'start_date'=>'required|date',
            'end_date'=>'required|date|after_or_equal:start_date',
            'result'=>'nullable',
            'lab_parameter_id'=>'nullable|integer|exists:lab_parameters,id'
        ]);

        // Selecting a laboratory method also creates a competency plan entry.
        // Restrict this addition to the existing authorized laboratory manager.
        if (!empty($validated['lab_parameter_id'])) {
            $managerId = (int) \Illuminate\Support\Facades\DB::table('lab_report_settings')
                ->value('laboratory_manager_user_id');
            abort_unless(auth()->check()
                && \Illuminate\Support\Facades\Gate::allows('approve-lab-reports')
                && $managerId > 0 && $managerId === (int) auth()->id(), 403);
        }

        $activity = \Illuminate\Support\Facades\DB::transaction(function () use ($plan, $validated) {
            $activity = $plan->activities()->create($validated);
            if (!empty($validated['lab_parameter_id'])) {
                $record = \App\Models\PersonnelMethodCompetency::firstOrCreate(
                    ['personnel_id' => $plan->personnel_id, 'lab_parameter_id' => $validated['lab_parameter_id']],
                    ['status' => 'planned']
                );
                // Method is only included in the competency PLAN. No authorization granted.
                if ($record->wasRecentlyCreated) {
                    $param = \App\Models\LabParameter::find($validated['lab_parameter_id']);
                    \App\Models\PersonnelMethodCompetencyEvent::create([
                        'personnel_method_competency_id' => $record->id,
                        'action' => 'planned_from_orientation',
                        'details' => [
                            'orientation_plan_id' => $plan->id,
                            'orientation_activity_id' => $activity->id,
                            'method_at_event' => $param?->method_tr,
                            'parameter_at_event' => $param?->parameter,
                        ],
                        'changed_by' => auth()->id(),
                        'created_at' => now(),
                    ]);
                }
            }
            return $activity;
        });

        Mail::send('personnel.mail', [
            'type'=>'activity',
            'plan'=>$plan,
            'activity'=>$activity
        ], function($message) use ($plan) {
            $message->to('m.karaman.work@gmail.com')
                    ->subject("Oryantasyon Faaliyeti - {$plan->personnel->name}");
        });

        return back()->with('success','Faaliyet eklendi ve mail gönderildi ✅');
    }

    // ✔️ Oryantasyon Tamamlama
    public function completeOrientation(Request $request, OrientationPlan $plan)
    {
        $validated = $request->validate([
            'evaluation_date'=>'required|date',
            'approval_date'=>'required|date'
        ]);

        $plan->update([
            'evaluation_date'=>$validated['evaluation_date'],
            'approval_date'=>$validated['approval_date'],
            'is_completed'=>true
        ]);

        Mail::send('personnel.mail', [
            'type'=>'complete',
            'plan'=>$plan
        ], function($message) use ($plan) {
            $message->to('m.karaman.work@gmail.com')
                    ->subject("Oryantasyon Tamamlandı - {$plan->personnel->name}");
        });

        return back()->with('success','Oryantasyon tamamlandı ve mail gönderildi ✅');
    }

    // Legacy competency endpoint remains routable, but no new duplicate free-text
    // method assignments are created. Old personnel_competencies data is preserved.
    public function assignCompetency(Request $request, Personnel $personnel)
    {
        return redirect()->route('personnel.show', $personnel->id)
            ->with('error', 'Eski yetkinlik atamasi kapatildi. Lab Parameters uzerinden Metot Bazli Yetkinlikler alanini kullanin.');
    }
}
