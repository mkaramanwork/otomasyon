<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;
use App\Models\Filling;
use App\Models\PhysicalFormula;
use App\Services\MkwepFillingCapacity;
use App\Models\ProductionOrder;
use App\Models\ProductionLine;
use App\Models\ProductionStep;
use App\Models\ProductionFormulaDetail;
use App\Models\ProductionLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use App\Services\MkwepBatchNumber;
use App\Models\StockMovement;

class ProductionOrderPlanningController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $items = OrderItem::query()
            ->with(['order.productionCustomer', 'stockCard'])
            ->whereHas('order', fn($query) => $query->where('type', 'sipariş')->where('status', 'approved'))
            ->whereNotNull('stock_card_id')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($where) use ($q) {
                    $where->whereHas('stockCard', fn($s) => $s->where('stock_code', 'like', '%'.$q.'%')->orWhere('stock_name', 'like', '%'.$q.'%'))
                        ->orWhereHas('order', fn($o) => $o->where('production_order_code', 'like', '%'.$q.'%')->orWhereHas('productionCustomer', fn($c) => $c->where('customer_code', 'like', '%'.$q.'%')->orWhere('name', 'like', '%'.$q.'%')));
                });
            })
            ->latest('id')->paginate(20)->withQueryString();
        $plannedByItem = ProductionOrder::query()->whereIn('order_item_id', $items->pluck('id'))
            ->where('status', '!=', 'cancelled')->selectRaw('order_item_id, SUM(planned_quantity) as qty')
            ->groupBy('order_item_id')->pluck('qty', 'order_item_id');
        return view('production_orders.planning.index', compact('items', 'plannedByItem', 'q'));
    }

    public function create(OrderItem $item)
    {
        $item->load(['order.productionCustomer', 'stockCard.product', 'stockCard.chemicalFormula.details.rawMaterial']);
        $this->assertReady($item);
        $already = (int) ProductionOrder::where('order_item_id', $item->id)->where('status', '!=', 'cancelled')->sum('planned_quantity');
        $remaining = max(0, (int)$item->quantity - $already);
        $lines = ProductionLine::where('type', 'harmanlama')->orderBy('name')->get();
        $fillingLines = ProductionLine::where('type','dolum')->orderBy('name')->get();
        return view('production_orders.planning.create', compact('item', 'lines', 'fillingLines', 'already', 'remaining'));
    }

    public function store(Request $request, OrderItem $item)
    {
        $data = $request->validate([
            'planned_quantity' => 'required|integer|min:1',
            'production_line_id' => 'required|exists:production_lines,id',
            'planned_at' => 'required|date',
            'planned_end_at' => 'nullable|date|after_or_equal:planned_at',
            'notes' => 'nullable|string|max:10000',
            'filling_line_id'=>'required|integer|exists:production_lines,id',
            'filling_start_at'=>'required|date',
            'filling_end_at'=>'required|date|after_or_equal:filling_start_at',
        ]);
        return DB::transaction(function () use ($item, $data) {
            $item = OrderItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $item->load(['order.productionCustomer', 'stockCard.product', 'stockCard.chemicalFormula.details.rawMaterial']);
            $this->assertReady($item);
            $card = $item->stockCard;
            $formula = $card->chemicalFormula;
            $line = ProductionLine::whereKey($data['production_line_id'])->firstOrFail();
            if ($line->type !== 'harmanlama') {
                throw ValidationException::withMessages(['production_line_id' => 'Harmanlama hatti secilmelidir.']);
            }
            $already = (int) ProductionOrder::where('order_item_id', $item->id)->where('status', '!=', 'cancelled')->sum('planned_quantity');
            $remaining = (int) $item->quantity - $already;
            if ($data['planned_quantity'] > $remaining) {
                throw ValidationException::withMessages(['planned_quantity' => "Planlanabilir kalan miktar: {$remaining} adet."]);
            }
            $litres = (float)$data['planned_quantity'] * (float)$card->packaging_liters;
            $kg = round($litres * (float)$card->density_kg_l, 2);
            if ($kg <= 0 || $kg > 99999999.99) {
                throw ValidationException::withMessages(['planned_quantity' => 'Hesaplanan kg degeri gecersiz veya alan sinirini asiyor.']);
            }
            if ($line->capacity_litre !== null && (float)$line->capacity_litre > 0 && $litres > (float)$line->capacity_litre) {
                throw ValidationException::withMessages(['planned_quantity' => 'Tek is emri hacmi secili kazanin kapasitesini asiyor. Is emrini birden fazla partiye bolun.']);
            }
            $details = $formula->details;
            if ($details->isEmpty() || $details->contains(fn($d) => !$d->rawMaterial || $d->percentage === null || (float)$d->percentage <= 0)) {
                throw ValidationException::withMessages(['planned_quantity' => 'Kimyasal recetede eksik veya gecersiz hammadde var.']);
            }
            $percent = $details->sum(fn($d) => (float)$d->percentage);
            if (abs($percent - 100) > 0.1) {
                throw ValidationException::withMessages(['planned_quantity' => 'Kimyasal recete yuzde toplami 100 olmali.']);
            }
            $batch = MkwepBatchNumber::next();
            $this->checkFillingCard($card);
            // Lock selected dolum line to serialize concurrent capacity reservations.
            ProductionLine::whereKey($data['filling_line_id'])->lockForUpdate()->firstOrFail();
            MkwepFillingCapacity::assertFits((int)$data['filling_line_id'],$data['filling_start_at'],$data['filling_end_at'],(int)$data['planned_quantity'],(float)$card->packaging_liters);
            $order = ProductionOrder::create([
                'order_item_id' => $item->id,
                'stock_card_id' => $card->id,
                'production_customer_id' => $item->order->production_customer_id,
                'product_id' => $card->product_id,
                'formula_id' => $formula->id,
                'customer_id' => null,
                'production_line_id' => $line->id,
                'planned_quantity' => (int)$data['planned_quantity'],
                'quantity_kg' => $kg,
                'planned_at' => $data['planned_at'],
                'planned_end_at' => $data['planned_end_at'] ?? null,
                'notes' => $data['notes'] ?? null,
                'unit' => 'kg',
                'batch_number' => $batch,
                'created_by' => Auth::id(),
                'status' => 'planned',
            ]);
            foreach ($details as $i => $detail) {
                ProductionFormulaDetail::create([
                    'production_order_id' => $order->id,
                    'formula_detail_id' => $detail->id,
                    'calculated_amount' => round($kg * (float)$detail->percentage / 100, 2),
                ]);
                ProductionStep::create([
                    'formula_id' => $formula->id,
                    'production_order_id' => $order->id,
                    'step' => 'Adim '.($i+1).': '.$detail->rawMaterial->name,
                    'status' => 'planlandı',
                ]);
            }
            ProductionLog::create([
                'production_order_id' => $order->id,
                'event' => 'Siparisten Planlandi',
                'description' => 'Siparis '.$item->order->tracking_code.' satir #'.$item->id.' - '.$data['planned_quantity'].' adet / '.$kg.' kg.',
                'user_id' => Auth::id(),
                'logged_at' => now(),
            ]);
            $this->saveInitialFilling($order,$data,$card);
            return redirect()->route('production_orders.show', $order->id)->with('success', 'Is emri ile birlikte dolum hatti ve tarih plani da kaydedildi.');
        });
    }

    public function edit(ProductionOrder $productionOrder)
    {
        abort_unless($productionOrder->order_item_id, 404);
        if ($productionOrder->status !== 'planned') {
            return redirect()->route('production_orders.show', $productionOrder)->with('error', 'Uretime baslamis is emri degistirilemez.');
        }
        $productionOrder->load(['orderItem.order.productionCustomer','stockCard.chemicalFormula','line','filling']);
        $lines = ProductionLine::where('type', 'harmanlama')->orderBy('name')->get();
        $alreadyOthers = (int) ProductionOrder::where('order_item_id', $productionOrder->order_item_id)
            ->whereKeyNot($productionOrder->id)->where('status', '!=', 'cancelled')->sum('planned_quantity');
        $maxQty = max(0, (int)$productionOrder->orderItem->quantity - $alreadyOthers);
        $fillingLines = ProductionLine::where('type','dolum')->orderBy('name')->get();
        return view('production_orders.planning.edit', compact('productionOrder', 'lines', 'fillingLines', 'maxQty'));
    }

    public function update(Request $request, ProductionOrder $productionOrder)
    {
        $data = $request->validate([
            'planned_quantity' => 'required|integer|min:1',
            'production_line_id' => 'required|exists:production_lines,id',
            'planned_at' => 'required|date',
            'planned_end_at' => 'nullable|date|after_or_equal:planned_at',
            'notes' => 'nullable|string|max:10000',
            'filling_line_id'=>'required|integer|exists:production_lines,id',
            'filling_start_at'=>'required|date',
            'filling_end_at'=>'required|date|after_or_equal:filling_start_at',
        ]);
        return DB::transaction(function () use ($productionOrder, $data) {
            // Lock the order item first, matching the lock order in store().
            $itemId = $productionOrder->order_item_id;
            abort_unless($itemId, 404);
            $item = OrderItem::whereKey($itemId)->lockForUpdate()->firstOrFail();
            $job = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
            if ($job->status !== 'planned') {
                throw ValidationException::withMessages(['planned_quantity'=>'Yalnizca baslatilmamis is emri duzenlenebilir.']);
            }
            if (StockMovement::where('related_recipe_id', $job->id)->exists()) {
                throw ValidationException::withMessages(['planned_quantity'=>'Stok hareketi bulunan is emri duzenlenemez.']);
            }
            $item->load(['order.productionCustomer','stockCard.product','stockCard.chemicalFormula.details.rawMaterial']);
            $this->assertReady($item);
            $otherQty = (int) ProductionOrder::where('order_item_id',$item->id)
                ->where('id','!=',$job->id)->where('status','!=','cancelled')->sum('planned_quantity');
            if ((int)$data['planned_quantity'] > (int)$item->quantity - $otherQty) {
                throw ValidationException::withMessages(['planned_quantity'=>'Siparis adedinden fazla planlama yapilamaz.']);
            }
            $line = ProductionLine::whereKey($data['production_line_id'])->firstOrFail();
            if ($line->type !== 'harmanlama') {
                throw ValidationException::withMessages(['production_line_id'=>'Harmanlama hatti secilmelidir.']);
            }
            $card = $item->stockCard;
            if ((int)$job->stock_card_id !== (int)$card->id || (int)$job->formula_id !== (int)$card->chemical_formula_id) {
                throw ValidationException::withMessages(['planned_quantity'=>'Stok karti veya bagli recete degismis. Planlama yoneticisi kontrol etmelidir.']);
            }
            $litres = (int)$data['planned_quantity'] * (float)$card->packaging_liters;
            $kg = round($litres * (float)$card->density_kg_l, 2);
            if ($kg <= 0 || $kg > 99999999.99) {
                throw ValidationException::withMessages(['planned_quantity'=>'Hesaplanan kg gecersiz.']);
            }
            if ((float)$line->capacity_litre > 0 && $litres > (float)$line->capacity_litre) {
                throw ValidationException::withMessages(['planned_quantity'=>'Hacim kazan kapasitesini asiyor.']);
            }
            $details = $card->chemicalFormula->details;
            if ($details->isEmpty() || $details->contains(fn($d)=>!$d->rawMaterial || (float)$d->percentage <= 0)
                || abs($details->sum(fn($d)=>(float)$d->percentage) - 100) > 0.1) {
                throw ValidationException::withMessages(['planned_quantity'=>'Recete hammaddeleri veya yuzde toplami gecersiz.']);
            }
            $this->checkFillingCard($card);
            ProductionLine::whereKey($data['filling_line_id'])->lockForUpdate()->firstOrFail();
            MkwepFillingCapacity::assertFits((int)$data['filling_line_id'],$data['filling_start_at'],$data['filling_end_at'],(int)$data['planned_quantity'],(float)$card->packaging_liters,$job->id);
            $job->update([
                'planned_quantity'=>(int)$data['planned_quantity'], 'quantity_kg'=>$kg,
                'production_line_id'=>$line->id, 'planned_at'=>$data['planned_at'],
                'planned_end_at'=>$data['planned_end_at']??null, 'notes'=>$data['notes']??null,
            ]);
            // Planned jobs have no executed steps: rebuild the snapshot.
            $job->productionFormulaDetails()->delete();
            $job->steps()->delete();
            foreach ($details as $i => $detail) {
                ProductionFormulaDetail::create([
                    'production_order_id'=>$job->id,'formula_detail_id'=>$detail->id,
                    'calculated_amount'=>round($kg * (float)$detail->percentage / 100,2),
                ]);
                ProductionStep::create([
                    'formula_id'=>$job->formula_id,'production_order_id'=>$job->id,
                    'step'=>'Adim '.($i+1).': '.$detail->rawMaterial->name,'status'=>'planlandı',
                ]);
            }
            $this->saveInitialFilling($job,$data,$card);
            ProductionLog::create([
                'production_order_id'=>$job->id, 'event'=>'Plan Revize Edildi',
                'description'=>'Planlanan adet: '.$data['planned_quantity'].'; miktar: '.$kg.' kg; hat: '.$line->name,
                'user_id'=>Auth::id(), 'logged_at'=>now(),
            ]);
            return redirect()->route('production_orders.show',$job)->with('success','Is emri planlamasi guncellendi.');
        });
    }

    private function checkFillingCard($card): void
    {
        if (!$card->physical_formula_id) {
            throw ValidationException::withMessages(['filling_line_id'=>'Stok kartinda fiziksel recete bulunmuyor.']);
        }
        $f = PhysicalFormula::with('details.parameter')->find($card->physical_formula_id);
        if (!$f || $f->details->isEmpty() || $f->details->contains(fn($d)=>!$d->parameter || (float)$d->quantity < 0)) {
            throw ValidationException::withMessages(['filling_line_id'=>'Fiziksel recete malzemelerini kontrol edin.']);
        }
    }

    private function saveInitialFilling(ProductionOrder $job,array $data,$card): void
    {
        $formula=PhysicalFormula::with('details.parameter')->findOrFail($card->physical_formula_id);
        $materials=$formula->details->map(fn($d)=>[
            'parameter'=>$d->parameter?->name ?? '-', 'label'=>$d->selection_label ?? '-',
            'per_unit'=>(float)$d->quantity,
            'calculated_quantity'=>round((float)$d->quantity*(int)$data['planned_quantity'],4),
        ])->all();
        $old=Filling::where('production_order_id',$job->id)->lockForUpdate()->first();
        if($old && $old->status!=='pending') {
            throw ValidationException::withMessages(['filling_line_id'=>'Aktif dolum plani planlamadan degistirilemez.']);
        }
        $values=[
            'filling_line_id'=>(int)$data['filling_line_id'],
            'planned_start_at'=>$data['filling_start_at'],
            'planned_end_at'=>$data['filling_end_at'],
            'physical_formula_id'=>$formula->id,
            'filled_quantity'=>(int)$data['planned_quantity'],
            'volume'=>(float)$card->packaging_liters,
            'density'=>(float)$card->density_kg_l,
            'calculated_materials'=>$materials,
            'status'=>'pending',
        ];
        // Date columns may not exist in Filling.fillable; forceFill explicitly.
        if($old){$old->forceFill($values)->save();}
        else {$f=new Filling();$f->production_order_id=$job->id;$f->forceFill($values)->save();}
        ProductionLog::create([
            'production_order_id'=>$job->id,'event'=>'Ilk Dolum Plani',
            'description'=>'Hat #'.$data['filling_line_id'].', '.$data['filling_start_at'].' - '.$data['filling_end_at'].', '.$data['planned_quantity'].' adet.',
            'user_id'=>Auth::id(),'logged_at'=>now(),
        ]);
    }

    private function assertReady(OrderItem $item): void
    {
        if (!$item->order || $item->order->type !== 'sipariş' || $item->order->status !== 'approved') {
            throw ValidationException::withMessages(['order_item' => 'Yalnizca onayli siparisler planlanabilir.']);
        }
        if (!$item->order->productionCustomer || !$item->stockCard || !$item->stockCard->is_active) {
            throw ValidationException::withMessages(['order_item' => 'Sipariste Production Cari veya aktif stok karti eksik.']);
        }
        if (!$item->stockCard->product || !$item->stockCard->chemicalFormula) {
            throw ValidationException::withMessages(['order_item' => 'Stok kartinda urun ya da kimyasal recete eksik.']);
        }
        if ((float)$item->stockCard->packaging_liters <= 0 || (float)$item->stockCard->density_kg_l <= 0) {
            throw ValidationException::withMessages(['order_item' => 'Stok kartinda ambalaj litresini ve yogunlugu tanimlayin.']);
        }
    }
}
