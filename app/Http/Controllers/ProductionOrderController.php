<?php

namespace App\Http\Controllers;

use App\Models\Formula;
use App\Models\Product;
use App\Models\ProductionLine;
use App\Models\ProductionOrder;
use App\Models\ProductionStep;
use App\Models\ProductionLog;
use App\Models\Customer;
use App\Models\FormulaDetail;
use App\Models\ProductionFormulaDetail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use App\Models\PhysicalFormula;
use App\Models\Filling;
use App\Models\StockMovement;
use App\Services\StokService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Services\MkwepBatchNumber;


class ProductionOrderController extends Controller
{
    // Production manager / admin: server-side permission for starting work orders.
    private function mayStartProduction(): bool
    {
        $user = Auth::user();
        return $user !== null && ($user->hasRole('admin') || $user->can('production-orders.start'));
    }

    public function index(Request $request)
    {
        $request->validate([
            'q' => 'nullable|string|max:120',
            'status_group' => 'nullable|in:all,planned,in_production,produced,in_filling,filled,cancelled,conditional',
        ]);
        $group = $request->input('status_group', 'all');
        $q = trim((string) $request->input('q', ''));
        $query = ProductionOrder::query();
        if ($group === 'conditional') {
            $query->where('status', 'in_filling')->whereHas('logs', fn ($sub) => $sub->where('event','Dolum Sapma Bildirimi')->whereRaw("id = (SELECT MAX(pl2.id) FROM production_logs pl2 WHERE pl2.production_order_id = production_orders.id AND pl2.event IN ('Dolum Sapma Bildirimi','Dolum Kalan Yeniden Sevk','Dolum Sartli Kapatildi'))"));
        } elseif ($group === 'in_production') {
            $query->whereIn('status', ['in_production', 'addition']);
        } elseif ($group !== 'all') {
            $query->where('status', $group);
        }
        if ($q !== '') {
            $query->where(function ($query) use ($q) {
                $query->where('batch_number', 'like', '%' . $q . '%')
                    ->orWhereHas('stockCard', fn($sub) => $sub->where('stock_code', 'like', '%' . $q . '%')->orWhere('stock_name', 'like', '%' . $q . '%'))
                    ->orWhereHas('product', fn($sub) => $sub->where('name', 'like', '%' . $q . '%'))
                    ->orWhereHas('productionCustomer', fn($sub) => $sub->where('name', 'like', '%' . $q . '%')->orWhere('customer_code', 'like', '%' . $q . '%'))
                    ->orWhereHas('orderItem.order', fn($sub) => $sub->where('customer_name', 'like', '%' . $q . '%'));
                // Order number may be derived from orders.id (e.g. MK-000001 / 26-0001).
                if (preg_match('/(?:MK-|\d{2}-)?0*(\d+)$/i', $q, $matches)) {
                    $query->orWhereHas('orderItem', fn($sub) => $sub->where('order_id', (int) $matches[1]));
                }
            });
        }
        $orders = $query->with(['product', 'formula', 'line', 'creator', 'customer', 'productionCustomer', 'stockCard', 'orderItem.order', 'logs' => fn ($q) => $q->whereIn('event', ['Dolum Sapma Bildirimi','Dolum Kalan Yeniden Sevk','Dolum Sartli Kapatildi'])->with('user')->orderByDesc('id')])
            ->orderByDesc('planned_at')->paginate(30)->withQueryString();
        $counts = ProductionOrder::selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $conditionalCount = ProductionOrder::where('status', 'in_filling')
            ->whereHas('logs', fn ($q) => $q->where('event','Dolum Sapma Bildirimi')->whereRaw("id = (SELECT MAX(pl2.id) FROM production_logs pl2 WHERE pl2.production_order_id = production_orders.id AND pl2.event IN ('Dolum Sapma Bildirimi','Dolum Kalan Yeniden Sevk','Dolum Sartli Kapatildi'))"))->count();
        return view('production_orders.index', [
            'orders' => $orders, 'counts' => $counts, 'statusGroup' => $group,
            'conditionalCount'=>$conditionalCount, 'searchTerm' => $q, 'canStartProduction' => $this->mayStartProduction(),
        ]);
    }

    public function create()
    {
        // All new jobs originate from approved order items. Keep the legacy route for bookmarks.
        return redirect()->route('production_orders.planning.index');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'production_line_id' => 'required|exists:production_lines,id',
            'formula_id' => 'required|exists:formulas,id',
            'customer_id' => 'required|exists:customers,id',
            'planned_at' => 'required|date',
            'planned_end_at' => 'nullable|date|after_or_equal:planned_at',
            'quantity_kg' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string',
        ]);

        $line = ProductionLine::findOrFail($validated['production_line_id']);
        if ($line->type !== 'harmanlama') {
            return back()->withInput()->with('error', 'Üretim için harmanlama hattı seçilmelidir.');
        }
        $formulaCheck = Formula::with('details.rawMaterial')->findOrFail($validated['formula_id']);
        if ($formulaCheck->details->isEmpty() || $formulaCheck->details->contains(fn ($d) => !$d->rawMaterial || $d->percentage === null)) {
            return back()->withInput()->with('error', 'Reçetede geçerli hammadde detayları bulunamadı.');
        }
        return DB::transaction(function () use ($validated) {
        $batchNumber = MkwepBatchNumber::next();

        $order = ProductionOrder::create([
            ...$validated,
            'batch_number' => $batchNumber,
            'unit' => 'kg',
            'created_by' => Auth::id(),
            'status' => 'planned',
        ]);


        $formula = Formula::with('details.rawMaterial')->find($validated['formula_id']);

        foreach ($formula->details as $i => $detail) {
            $requiredQty = ($detail->percentage / 100) * $validated['quantity_kg'];

            ProductionFormulaDetail::create([
                'production_order_id' => $order->id,
                'formula_detail_id' => $detail->id,
                'calculated_amount' => round($requiredQty, 2),
            ]);

            ProductionStep::create([
                'formula_id' => $formula->id,
                'production_order_id' => $order->id,
                'step' => 'Adım ' . ($i + 1) . ': ' . $detail->rawMaterial->name,
                'status' => 'planlandı',
            ]);
        }

        ProductionLog::create([
            'production_order_id' => $order->id,
            'event' => 'Oluşturuldu',
            'description' => 'İş emri oluşturuldu',
            'user_id' => Auth::id(),
        ]);

        return redirect()->route('production_orders.index')->with('success', 'İş emri başarıyla oluşturuldu.');
        });
    }

public function edit(ProductionOrder $productionOrder)
{
    if ($productionOrder->order_item_id && $productionOrder->status === 'planned') {
        return redirect()->route('production_orders.planning.edit', $productionOrder);
    }
    $products = Product::all();
    $lines = ProductionLine::all();
    $formulas = Formula::all();
    $customers = Customer::all();

    // ✅ Tüm fiziksel reçeteleri parametreleriyle birlikte çekiyoruz
    $physicalFormulas = PhysicalFormula::with('details.parameter')->get();

    // ✅ Üretim emrindeki ürünün koduna göre fiziksel reçeteyi eşleştiriyoruz
    $productCode = $productionOrder->product->code ?? null;
    $physicalFormula = PhysicalFormula::where('product_code', $productCode)->first();

    return view('production_orders.edit', compact(
        'productionOrder',
        'products',
        'lines',
        'formulas',
        'customers',
        'physicalFormulas',
        'physicalFormula' // ✅ Blade'de otomatik seçim için
    ));
}


public function update(Request $request, ProductionOrder $productionOrder)
{
    if ($productionOrder->order_item_id) {
        return redirect()->route('production_orders.show', $productionOrder)
            ->with('error', 'Siparise bagli is emri planlamadan duzenlenir.');
    }
    $validated = $request->validate([
        'product_id' => 'required|exists:products,id',
        'production_line_id' => 'required|exists:production_lines,id',
        'formula_id' => 'required|exists:formulas,id',
        'customer_id' => 'required|exists:customers,id',
        'planned_at' => 'required|date',
        'planned_end_at' => 'nullable|date|after_or_equal:planned_at',
        'quantity_kg' => 'required|numeric|min:0.01',
        'notes' => 'nullable|string',
        'status' => 'required|in:planned,cancelled,addition',
    ]);
    return DB::transaction(function () use ($productionOrder, $validated) {
        $order = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
        if ($order->order_item_id !== null) {
            return back()->with('error', 'Siparişten planlanan iş emrinin ürün, reçete ve miktar bilgileri bu ekrandan değiştirilemez.');
        }
        if (!in_array($order->status, ['planned','addition'], true)) {
            return back()->with('error', 'Üretime alınmış iş emrinin reçete/miktar bilgisi doğrudan değiştirilemez.');
        }
        if ($order->status === 'planned' && !in_array($validated['status'], ['planned','cancelled'], true)) {
            return back()->with('error', 'Üretim başlatmak için İş Emri Detayı sayfasını kullanın.');
        }
        if ($order->status === 'addition' && $validated['status'] !== 'addition') {
            return back()->with('error', 'İlave durumunda yalnızca ilave revizyonu kaydedilebilir.');
        }
        $line = ProductionLine::findOrFail($validated['production_line_id']);
        if ($line->type !== 'harmanlama') {
            return back()->with('error', 'Üretim iş emri için harmanlama hattı seçin.');
        }
        if ($order->status === 'addition' &&
            ((int)$validated['formula_id'] !== (int)$order->formula_id ||
             (int)$validated['product_id'] !== (int)$order->product_id)) {
            return back()->with('error', 'İlave revizyonunda ürün ve reçete değiştirilemez.');
        }
        if (StockMovement::where('related_recipe_id', $order->id)->where('type','out')->exists()) {
            return back()->with('error', 'Stok tüketimi olan iş emri revize edilemez.');
        }
        $formula = Formula::with('details.rawMaterial')->findOrFail($validated['formula_id']);
        if ($formula->details->isEmpty()) {
            return back()->with('error', 'Seçili reçetede hammadde bulunamadı.');
        }
        foreach ($formula->details as $d) {
            if (!$d->rawMaterial || $d->percentage === null || $d->percentage < 0) {
                return back()->with('error', 'Reçete detaylarında eksik hammadde/oran var.');
            }
        }
        $oldKg = $order->quantity_kg;
        $order->update(collect($validated)->except('status')->all());
        if ($order->status === 'addition') {
            $order->revision_no = ((int)$order->revision_no) + 1;
            $order->revised_at = now();
            $order->revised_by = Auth::id();
            $order->status = 'in_production';
            $order->save();
        } else {
            $order->update(['status' => $validated['status']]);
        }
        // Refresh production snapshot, matching original recipe and requested kg.
        $order->productionFormulaDetails()->delete();
        $order->steps()->delete();
        foreach ($formula->details as $i => $d) {
            ProductionFormulaDetail::create([
                'production_order_id' => $order->id,
                'formula_detail_id' => $d->id,
                'calculated_amount' => round(((float)$d->percentage / 100) * (float)$validated['quantity_kg'], 2),
            ]);
            ProductionStep::create([
                'formula_id' => $formula->id,
                'production_order_id' => $order->id,
                'step' => 'Adım ' . ($i+1) . ': ' . $d->rawMaterial->name,
                'status' => 'planlandı',
            ]);
        }
        ProductionLog::create([
            'production_order_id' => $order->id,
            'event' => 'İş Emri Revize Edildi',
            'description' => "Miktar {$oldKg} kg → {$validated['quantity_kg']} kg. Reçete adımları yeniden hesaplandı.",
            'user_id' => Auth::id(), 'logged_at' => now(),
        ]);
        return redirect()->route('production_orders.show',$order->id)
            ->with('success','İş emri güncellendi; reçete miktarları yeniden hesaplandı.');
    });
}

public function addition(ProductionOrder $order)
{
    return DB::transaction(function () use ($order) {
        $current = ProductionOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
        if ($current->status !== 'in_production' ||
            StockMovement::where('related_recipe_id',$current->id)->where('type','out')->exists()) {
            return back()->with('error','İlave yalnızca henüz stok tüketimi kapanmamış aktif üretime uygulanabilir.');
        }
        $current->update(['status'=>'addition']);
        ProductionLog::create([
            'production_order_id' => $current->id,
            'event' => 'İlave Talebi',
            'description' => 'İş emri ilave revizyonu için planlamaya alındı.',
            'user_id' => Auth::id(), 'logged_at' => now(),
        ]);
        return redirect()->route('production_orders.edit',$current->id)
            ->with('success','Revizyon miktarını kontrol edip kaydedin.');
    });
}

    public function show(ProductionOrder $productionOrder)
    {
        $productionOrder->load([
            'customer',
            'productionCustomer',
            'orderItem.order',
            'stockCard',
            'line',
            'formula',
            'productionFormulaDetails.formulaDetail.rawMaterial',
            'logs.user'
        ]);

        $relatedOrders = ProductionOrder::where('batch_number', $productionOrder->batch_number)
            ->where('id', '!=', $productionOrder->id)
            ->with(['product', 'line', 'customer'])
            ->get();

        return view('production_orders.show', compact('productionOrder', 'relatedOrders'));
    }



public function calendar()
{
    $events = ProductionOrder::with(['product', 'customer'])->get()->map(function ($order) {
        return [
            'title' => ($order->product?->name ?? 'Ürün Yok') . ' - ' . ($order->customer?->name ?? 'Müşteri Yok'),
            'start' => $order->planned_at?->format('Y-m-d\TH:i:s'),
            'end'   => optional($order->planned_end_at)->format('Y-m-d\TH:i:s'),
            'url'   => route('production_orders.show', $order->id),
            'color' => match($order->status) {
                'planned'       => '#6c757d',
                'in_production' => '#0d6efd',
                'produced'      => '#198754',
                'in_filling'    => '#ffc107',
                'filled'        => '#20c997',
                'cancelled'     => '#dc3545',
                default         => '#6c757d',
            }
        ];
    });

    return view('production_orders.calendar', ['events' => $events]);
}

    public function process()
    {
        $orders = ProductionOrder::with(['product', 'line', 'formula', 'steps', 'productionCustomer', 'stockCard', 'orderItem.order'])
            ->where('status', 'in_production')
            ->orderBy('planned_at')
            ->get();

        return view('production_orders.process', compact('orders'));
    }

        public function showStep(ProductionStep $step)
    {
        return view('production_orders.step', compact('step'));
    }

    public function completeStep(ProductionStep $step)
    {
        return DB::transaction(function () use ($step) {
            $order = ProductionOrder::whereKey($step->production_order_id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'in_production') {
                return back()->with('error', 'Sadece üretimdeki iş emirlerinin adımları tamamlanabilir.');
            }
            if ($step->status !== 'tamamlandı') {
                $step->update(['status' => 'tamamlandı', 'finished_at' => now(), 'executed_by' => Auth::id()]);
                ProductionLog::create([
                    'production_order_id' => $order->id,
                    'event' => 'Üretim Adımı Tamamlandı',
                    'description' => $step->step,
                    'user_id' => Auth::id(),
                    'logged_at' => now(),
                ]);
            }
            return back()->with('success', 'Üretim adımı tamamlandı.');
        });
    }

    public function complete(Request $request, ProductionOrder $productionOrder)
    {
        $selected = $request->validate([
            'completed_materials' => 'required|array|min:1',
            'completed_materials.*' => 'required|integer|distinct',
        ])['completed_materials'];
        return DB::transaction(function () use ($productionOrder, $selected) {
            $order = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'in_production') {
                return back()->with('error', 'Üretim sadece Üretimde durumundayken tamamlanabilir.');
            }
            $details = ProductionFormulaDetail::with('formulaDetail.rawMaterial')
                ->where('production_order_id', $order->id)->lockForUpdate()->get();
            if ($details->isEmpty()) {
                return back()->with('error', 'İş emrine ait reçete detayı bulunamadı.');
            }
            $expected = $details->pluck('formula_detail_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
            $actual = collect($selected)->map(fn ($v) => (int) $v)->sort()->values()->all();
            if ($expected !== $actual) {
                return back()->with('error', 'Üretimi bitirmek için reçetedeki bütün hammaddeleri işaretleyin.');
            }
            foreach ($details as $detail) {
                if (!$detail->formulaDetail?->rawMaterial) {
                    return back()->with('error', 'Reçetede tanımsız hammadde var; üretim kapatılamadı.');
                }
                if ((float) $detail->calculated_amount <= 0) {
                    return back()->with('error', 'Reçete miktarları eksik; stok hareketi oluşturulmadı.');
                }
            }
            // Idempotency: completed order cannot reach here; existing movement is an additional guard.
            if (StockMovement::where('related_recipe_id', $order->id)->where('type', 'out')->exists()) {
                return back()->with('error', 'Bu iş emri için stok çıkışı zaten var. Mükerrer işlem engellendi; mevcut hareketleri kontrol edin.');
            }
            foreach ($details as $detail) {
                $detail->update(['is_completed' => true]);
                StockMovement::create([
                    'type' => 'out',
                    'material_id' => $detail->formulaDetail->rawMaterial->id,
                    'material_type' => get_class($detail->formulaDetail->rawMaterial),
                    'amount' => round((float)$detail->calculated_amount, 2),
                    'related_recipe_id' => $order->id,
                    'triggered_by' => Auth::id(),
                ]);
            }
            $order->steps()->where('status', '!=', 'tamamlandı')->update([
                'status' => 'tamamlandı', 'finished_at' => now(), 'executed_by' => Auth::id(),
            ]);
            $order->update(['status' => 'produced']);
            $requestNo = ((int) (\App\Models\SampleAcceptance::max('request_no') ?? 0)) + 1;
            \App\Models\SampleAcceptance::create([
                'product_id' => $order->product_id,
                'company_name' => $order->customer?->name ?? '-',
                'batch_no' => $order->batch_number,
                'request_no' => $requestNo,
                'sample_type' => 'madeni yağ',
                'taken_place' => 'üretim hattı',
                'taken_by' => Auth::user()?->name ?? 'üretim çalışanı',
                'taken_at' => now(),
                'amount' => 300,
                'protection' => 'bilinmiyor',
                'status' => 'pending',
            ]);
            ProductionLog::create([
                'production_order_id' => $order->id,
                'event' => 'Üretim Tamamlandı',
                'description' => 'Reçete hammaddeleri doğrulandı, stok bir kez düşüldü ve laboratuvar numunesi açıldı.',
                'user_id' => Auth::id(), 'logged_at' => now(),
            ]);
            return redirect()->route('production_orders.show', $order->id)
                ->with('success', 'Üretim tamamlandı, tek stok çıkışı ve laboratuvar kaydı oluşturuldu.');
        });
    }

    public function print(ProductionOrder $productionOrder)
    {
        $productionOrder->load([
            'product', 'line', 'formula', 'customer', 'productionCustomer', 'stockCard',
            'orderItem.order', 'productionFormulaDetails.formulaDetail.rawMaterial',
            'steps', 'creator',
        ]);
        return view('production_orders.print', compact('productionOrder'));
    }

    public function start(ProductionOrder $productionOrder)
    {
        abort_unless($this->mayStartProduction(), 403, 'İş emrini yalnız yetkili üretim yöneticisi başlatabilir.');
        return DB::transaction(function () use ($productionOrder) {
            $order = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'planned') {
                return back()->with('error', 'Yalnızca planlanan iş emri başlatılabilir.');
            }
            if (!$order->productionFormulaDetails()->exists()) {
                return back()->with('error', 'Reçete detayları olmayan iş emri başlatılamaz.');
            }
            $order->update(['status' => 'in_production']);
            ProductionLog::create([
                'production_order_id' => $order->id,
                'event' => 'Üretim Başlatıldı',
                'description' => 'İş emri üretime alındı.',
                'user_id' => Auth::id(), 'logged_at' => now(),
            ]);
            return redirect()->route('production_orders.show', $order->id)
                ->with('success', 'Üretim başlatıldı.');
        });
    }

    public function destroy(ProductionOrder $productionOrder)
    {
        if ($productionOrder->status !== 'planned') {
            return back()->with('error', 'Başlatılmış iş emri silinemez; işlem geçmişi korunmalıdır.');
        }
        if (StockMovement::where('related_recipe_id', $productionOrder->id)->exists()) {
            return back()->with('error', 'Stok hareketi bulunan iş emri silinemez.');
        }
        // V5: Taslak dolum plani is emri ile birlikte silinmelidir;
        // aksi halde FK hatasi ve hayalet kapasite rezervasyonu olusabilir.
        return DB::transaction(function () use ($productionOrder) {
            $order = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'planned') {
                return back()->with('error','Yalniz planlanan is emri silinebilir.');
            }
            $filling = Filling::where('production_order_id',$order->id)->lockForUpdate()->first();
            if ($filling && $filling->status !== 'pending') {
                return back()->with('error','Baslamis dolum planina bagli is emri silinemez.');
            }
            if (StockMovement::where('related_recipe_id',$order->id)->exists()) {
                return back()->with('error','Stok hareketi bulunan is emri silinemez.');
            }
            $filling?->delete();
            $order->steps()->delete();
            $order->productionFormulaDetails()->delete();
            $order->logs()->delete();
            $order->delete();
            return redirect()->route('production_orders.index')->with('success','Is emri ve taslak dolum rezervasyonu silindi.');
        });

        return redirect()->route('production_orders.index')->with('success', 'İş emri ve bağlı kayıtlar silindi.');
    }
    public function sendToFillingForm(ProductionOrder $productionOrder)
{
    if ($productionOrder->status !== 'produced') {
        return back()->with('error', 'Sadece üretimi tamamlanmış iş emirleri doluma gönderilebilir.');
    }

    $formulas = Formula::with('details.rawMaterial')->get();
    $lines = ProductionLine::all();

    return view('production_orders.send_to_filling', compact('productionOrder', 'formulas', 'lines'));
}

public function storeFilling(Request $request, ProductionOrder $productionOrder)
{
    // Legacy endpoint: dolum sevki yalnizca yonetici onay akisindan yapilir.
    return redirect()->route('production_orders.filling-plan.show', $productionOrder)
        ->with('error', 'Doluma gondermek icin dolum planini uretim yoneticisi onaylamalidir.');
}

public function tvShow()
{
    $orders = ProductionOrder::with(['product', 'formula', 'customer', 'productionLine'])
        ->orderBy('planned_at')
        ->get();

    return view('tv.show', compact('orders'));
}

}