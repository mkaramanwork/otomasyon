<?php

namespace App\Http\Controllers;

use App\Models\PhysicalParameter;
use App\Models\PhysicalQualityCheck;
use App\Models\QualityCheck;
use App\Models\RawMaterial;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QualityCheckController extends Controller
{
    /** 20 bin+ kalite kaydi icin filtreler SQL'de, liste 25'li sayfalarda. */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'kind' => ['nullable', Rule::in(['all', 'raw', 'physical'])],
            'status' => ['nullable', Rule::in(['bekliyor', 'onaylandı', 'reddedildi'])],
            'q' => 'nullable|string|max:120',
            'supplier' => 'nullable|string|max:120',
            'delivery' => 'nullable|string|max:120',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);
        $kind = $filters['kind'] ?? 'all';
        $apply = function ($query, string $type) use ($filters) {
            if (!empty($filters['status'])) $query->where('status', $filters['status']);
            if (!empty($filters['start_date'])) $query->whereDate('received_at', '>=', $filters['start_date']);
            if (!empty($filters['end_date'])) $query->whereDate('received_at', '<=', $filters['end_date']);
            if (!empty($filters['supplier'])) $query->where('supplier_name', 'like', '%'.$filters['supplier'].'%');
            if (!empty($filters['delivery'])) $query->where('delivery_note_number', 'like', '%'.$filters['delivery'].'%');
            if (!empty($filters['q'])) {
                $q = $filters['q'];
                $relation = $type === 'physical' ? 'physicalParameter' : 'rawMaterial';
                $query->where(function ($w) use ($relation, $q) {
                    $w->whereHas($relation, fn ($m) => $m->where('name', 'like', '%'.$q.'%')
                        ->orWhere('stock_code', 'like', '%'.$q.'%'))
                        ->orWhere('batch_number', 'like', '%'.$q.'%');
                });
            }
            return $query;
        };

        $checks = $kind === 'physical' ? null : $apply(QualityCheck::with(['rawMaterial:id,stock_code,name,unit', 'user:id,name']), 'raw')
            ->orderByDesc('id')->paginate(25, ['*'], 'raw_page')->withQueryString();
        $physicalChecks = $kind === 'raw' ? null : $apply(PhysicalQualityCheck::with(['physicalParameter:id,stock_code,name,group,unit', 'user:id,name']), 'physical')
            ->orderByDesc('id')->paginate(25, ['*'], 'physical_page')->withQueryString();

        return view('quality_checks.index', compact('checks', 'physicalChecks', 'filters', 'kind'));
    }

    /** AJAX selectbox: 20 sonuc, ilk yuklemede tum kartlar gelmez. */
    public function materialSearch(Request $request)
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['raw', 'physical'])],
            'q' => 'nullable|string|max:100',
        ]);
        $q = trim($data['q'] ?? '');
        if ($data['kind'] === 'physical') {
            $items = PhysicalParameter::query()->where('is_active', true)->whereNotNull('stock_code');
        } else {
            $items = RawMaterial::query();
        }
        if ($q !== '') $items->where(fn ($w) => $w->where('stock_code', 'like', '%'.$q.'%')
            ->orWhere('name', 'like', '%'.$q.'%'));
        return response()->json(['results' => $items->orderBy('name')->limit(20)
            ->get(['id','stock_code','name','unit'])->map(fn ($m) => [
                'id' => $m->id,
                'text' => trim(($m->stock_code ?? '').' - '.$m->name.' ('.$m->unit.')'),
                'unit' => $m->unit,
            ])->values()]);
    }

    public function create()
    {
        // Secimler AJAX ile yapilir; onceden binlerce kart yuklenmez.
        return view('quality_checks.create');
    }

    /** Sadece bekleyen girisler duzenlenebilir; onayli kayit degismez. */
    public function edit(string $kind, int $id)
    {
        $check = $this->findQualityCheck($kind, $id);
        abort_if($check->status !== 'bekliyor' || $check->stock_movement_id !== null, 403,
            'Yalnizca bekleyen ve stok hareketi olmayan kayit duzenlenebilir.');
        $material = $kind === 'physical' ? $check->physicalParameter : $check->rawMaterial;
        return view('quality_checks.edit', compact('check', 'kind', 'material'));
    }

    public function update(Request $request, string $kind, int $id)
    {
        $data = $request->validate([
            'batch_number' => 'nullable|string|max:255',
            'delivery_note_number' => 'nullable|string|max:255',
            'received_at' => 'required|date',
            'supplier_name' => 'nullable|string|max:255',
            'amount' => 'required|numeric|gt:0',
            'notes' => 'nullable|string',
        ]);
        DB::transaction(function () use ($kind, $id, $data) {
            $model = $this->qualityModel($kind);
            $check = $model::query()->lockForUpdate()->findOrFail($id);
            if ($check->status !== 'bekliyor' || $check->stock_movement_id !== null)
                throw ValidationException::withMessages(['status' => 'Yalnizca bekleyen kayit guncellenebilir.']);
            if ($check->unit === 'adet' && floor((float)$data['amount']) !== (float)$data['amount'])
                throw ValidationException::withMessages(['amount' => 'Adet miktari tam sayi olmalidir.']);
            $this->ensureStockAmountFits($data['amount']);
            $check->update($data);
        }, 3);
        return redirect()->route('quality-checks.index')->with('success', 'Bekleyen kalite kaydi guncellendi.');
    }

    /** Onayli/reddedilen kayit korunur. Yalnizca bekleyen ve stoksuz kayit kaldirilir. */
    public function destroy(string $kind, int $id)
    {
        DB::transaction(function () use ($kind, $id) {
            $model = $this->qualityModel($kind);
            $check = $model::query()->lockForUpdate()->findOrFail($id);
            if ($check->status !== 'bekliyor' || $check->stock_movement_id !== null)
                throw ValidationException::withMessages(['status' => 'Onaylanan veya reddedilen kayit kaldirilamaz.']);
            $check->delete();
        }, 3);
        return redirect()->route('quality-checks.index')->with('success', 'Bekleyen kayit kaldirildi.');
    }

    /**
     * Do not rely on the quality-check decimal size: the movement column may
     * be narrower. Check the actual MySQL column before posting stock.
     */
    private function ensureStockAmountFits($amount): void
    {
        $column = DB::selectOne(
            "SELECT DATA_TYPE AS data_type, NUMERIC_PRECISION AS numeric_precision, NUMERIC_SCALE AS numeric_scale " .
            "FROM information_schema.COLUMNS " .
            "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND COLUMN_NAME = 'amount' LIMIT 1"
        );
        if (!$column) {
            throw ValidationException::withMessages(['amount' => 'Stok hareketi miktar kolonu bulunamadi.']);
        }
        $type = strtolower((string) $column->data_type);
        if (in_array($type, ['decimal', 'numeric'], true)) {
            $precision = (int) $column->numeric_precision;
            $scale = (int) $column->numeric_scale;
            $digits = $precision - $scale;
            if ($digits <= 0 || $digits > 18) {
                throw ValidationException::withMessages(['amount' => 'Stok miktari kolonunun sayisal tanimi kontrol edilmeli.']);
            }
            // Safety margin: do not allow a value near the column overflow boundary.
            $max = (float) str_repeat('9', $digits);
            if (!is_numeric($amount) || (float) $amount <= 0 || (float) $amount > $max) {
                throw ValidationException::withMessages(['amount' =>
                    'Miktar stock_movements.amount kolonunun kapasitesini asiyor (en fazla yaklasik '.number_format($max, 0, ',', '.').'). Miktari duzeltin veya kolon tipini kontrollu sekilde genisletin.']);
            }
            // Protect against scale overflow by requiring no more fractional digits than the column can store.
            $parts = explode('.', rtrim((string) $amount, '0'));
            if (isset($parts[1]) && strlen($parts[1]) > $scale) {
                throw ValidationException::withMessages(['amount' =>
                    'Miktar en fazla '.$scale.' ondalik basamak icerebilir.']);
            }
        } elseif (in_array($type, ['tinyint', 'smallint', 'mediumint', 'int', 'bigint'], true)) {
            throw ValidationException::withMessages(['amount' =>
                'Stok hareketi miktar kolonu tamsayi tipinde; ondalikli hareketler icin veri tabani semasi incelenmeli.']);
        }
    }

    private function qualityModel(string $kind): string
    {
        abort_unless(in_array($kind, ['raw', 'physical'], true), 404);
        return $kind === 'physical' ? PhysicalQualityCheck::class : QualityCheck::class;
    }

    private function findQualityCheck(string $kind, int $id)
    {
        return $this->qualityModel($kind)::findOrFail($id);
    }

    public function store(Request $request)
    {
        $kind = $request->input('material_kind', 'raw');
        $request->merge(['material_kind' => $kind]);
        $common = [
            'material_kind' => ['required', Rule::in(['raw', 'physical'])],
            'batch_number' => 'nullable|string|max:255',
            'delivery_note_number' => 'nullable|string|max:255',
            'received_at' => 'required|date',
            'supplier_name' => 'nullable|string|max:255',
            'amount' => 'required|numeric|gt:0',
            'notes' => 'nullable|string',
            'status' => ['required', Rule::in(['bekliyor', 'onaylandı', 'reddedildi'])],
        ];

        if ($kind === 'physical') {
            $data = $request->validate(array_merge($common, [
                'physical_parameter_id' => 'required|integer|exists:physical_parameters,id',
            ]));
            $material = PhysicalParameter::findOrFail($data['physical_parameter_id']);
            if (! $material->is_active || ! filled($material->stock_code)
                || ! in_array($material->unit, ['adet', 'kg', 'L', 'm2'], true)) {
                throw ValidationException::withMessages([
                    'physical_parameter_id' => 'Stok kodu ve gecerli birimi olan aktif fiziksel malzeme seciniz.',
                ]);
            }
            if ($material->unit === 'adet' && floor((float) $data['amount']) !== (float) $data['amount']) {
                throw ValidationException::withMessages([
                    'amount' => 'Adet birimindeki stok girisi tam sayi olmalidir.',
                ]);
            }

            DB::transaction(function () use ($data, $material) {
                $check = PhysicalQualityCheck::create([
                    'physical_parameter_id' => $material->id,
                    'batch_number' => $data['batch_number'] ?? null,
                    'delivery_note_number' => $data['delivery_note_number'] ?? null,
                    'received_at' => $data['received_at'],
                    'supplier_name' => $data['supplier_name'] ?? null,
                    'amount' => $data['amount'],
                    'unit' => $material->unit,
                    'notes' => $data['notes'] ?? null,
                    'status' => $data['status'],
                    'checked_by' => Auth::id(),
                ]);

                if ($data['status'] === 'onaylandı') {
                    $this->ensureStockAmountFits($data['amount']);
                    $movement = StockMovement::create([
                        'type' => 'in',
                        'material_id' => $material->id,
                        'material_type' => $material->getMorphClass(),
                        'amount' => $data['amount'],
                        'related_recipe_id' => null,
                        'triggered_by' => Auth::id(),
                    ]);
                    $check->update(['stock_movement_id' => $movement->id]);
                }
            });

            return redirect()->route('quality-checks.index')->with('success',
                'Fiziksel malzeme kalite kaydi olusturuldu. '.
                ($data['status'] === 'onaylandı' ? 'Onayli stok girisi de kaydedildi.' : 'Stok girisi yapilmadi.'));
        }

        $data = $request->validate(array_merge($common, [
            'raw_material_id' => 'required|integer|exists:raw_materials,id',
            'kategori' => ['required', Rule::in(['katık', 'baz yağ', 'meg'])],
            'unit' => 'required|string|max:10',
        ]));
        $raw = RawMaterial::findOrFail($data['raw_material_id']);
        if (mb_strtolower(trim($data['unit']), 'UTF-8') !== mb_strtolower(trim($raw->unit), 'UTF-8')) {
            throw ValidationException::withMessages([
                'unit' => 'Birim ham madde stok kartiyla ayni olmalidir: '.$raw->unit,
            ]);
        }

        DB::transaction(function () use ($data, $raw) {
            $check = QualityCheck::create([
                'raw_material_id' => $raw->id,
                'batch_number' => $data['batch_number'] ?? null,
                'delivery_note_number' => $data['delivery_note_number'] ?? null,
                'received_at' => $data['received_at'],
                'supplier_name' => $data['supplier_name'] ?? null,
                'kategori' => $data['kategori'],
                'amount' => $data['amount'],
                'unit' => $raw->unit,
                'notes' => $data['notes'] ?? null,
                'status' => $data['status'],
                'checked_by' => Auth::id(),
            ]);
            if ($data['status'] === 'onaylandı') {
                $this->ensureStockAmountFits($data['amount']);
                $movement = StockMovement::create([
                    'type' => 'in',
                    'material_id' => $raw->id,
                    'material_type' => $raw->getMorphClass(),
                    'amount' => $data['amount'],
                    'related_recipe_id' => null,
                    'triggered_by' => Auth::id(),
                ]);
                $check->update(['stock_movement_id' => $movement->id]);
            }
        });

        return redirect()->route('quality-checks.index')->with('success',
            'Ham madde kalite kaydi olusturuldu. '.
            ($data['status'] === 'onaylandı' ? 'Onayli stok girisi de kaydedildi.' : 'Stok girisi yapilmadi.'));
    }

    /**
     * Bekleyen kaydi ayni kisi de onaylayabilir. Karar bir kez verilir.
     * Satir kilidi ve transaction tekrar POST edilse dahi ikinci stok girisini engeller.
     */
    public function decide(Request $request, string $kind, int $id)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['onaylandı', 'reddedildi'])],
        ]);
        if (! in_array($kind, ['raw', 'physical'], true)) abort(404);

        DB::transaction(function () use ($kind, $id, $data) {
            $model = $kind === 'physical' ? PhysicalQualityCheck::class : QualityCheck::class;
            $check = $model::query()->lockForUpdate()->findOrFail($id);
            if ($check->status !== 'bekliyor') {
                throw ValidationException::withMessages([
                    'status' => 'Yalnizca bekleyen kayitlar karara baglanabilir. Onaylanan veya reddedilen kayit tekrar islenemez.',
                ]);
            }
            if ($check->stock_movement_id !== null) {
                throw ValidationException::withMessages([
                    'status' => 'Bu kayda zaten stok hareketi baglanmis. Tekrar islenemez.',
                ]);
            }
            if ($data['status'] === 'onaylandı') {
                $material = $kind === 'physical'
                    ? PhysicalParameter::findOrFail($check->physical_parameter_id)
                    : RawMaterial::findOrFail($check->raw_material_id);
                if ((string) $material->unit !== (string) $check->unit) {
                    throw ValidationException::withMessages([
                        'status' => 'Kalite kaydi birimi ve stok karti birimi farkli. Stok girisi yapilmadi.',
                    ]);
                }
                $this->ensureStockAmountFits($check->amount);
                $movement = StockMovement::create([
                    'type' => 'in',
                    'material_id' => $material->id,
                    'material_type' => $material->getMorphClass(),
                    'amount' => $check->amount,
                    'related_recipe_id' => null,
                    'triggered_by' => Auth::id(),
                ]);
                $check->stock_movement_id = $movement->id;
            }
            $check->status = $data['status'];
            $check->checked_by = Auth::id();
            $check->save();
        }, 3);

        return redirect()->route('quality-checks.index')->with('success',
            $data['status'] === 'onaylandı'
                ? 'Kalite kaydi onaylandi; stok girisi bir kez olusturuldu.'
                : 'Kalite kaydi reddedildi; stok girisi olusturulmadi.');
    }
}
