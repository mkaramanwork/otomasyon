<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;
use App\Models\ProductionOrder;
use App\Models\StockMovement;
use Illuminate\Support\Facades\Auth;

class ProductionMaterialNeedsController extends Controller
{
    private function key(string $parameter, string $label): string
    {
        return mb_strtoupper(trim($parameter), 'UTF-8').'|'.mb_strtoupper(trim($label), 'UTF-8');
    }

    private function physicalRows(ProductionOrder $order, array &$warnings): array
    {
        $filling = $order->filling;
        if (!$filling) {
            $warnings[] = "{$order->batch_number}: dolum planı bulunamadı.";
            return [];
        }
        $raw = $filling->calculated_materials ?? [];
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            $warnings[] = "{$order->batch_number}: fiziksel reçete verisi okunamadı.";
            return [];
        }
        if (!$raw) {
            $warnings[] = "{$order->batch_number}: fiziksel reçete boş.";
        }
        $rows = [];
        foreach ($raw as $r) {
            if (!is_array($r)) {
                $warnings[] = "{$order->batch_number}: geçersiz fiziksel reçete satırı.";
                continue;
            }
            $parameter = trim((string)($r['parameter'] ?? ''));
            $label = trim((string)($r['label'] ?? ''));
            $qty = $r['calculated_quantity'] ?? null;
            // Do not re-multiply: calculated_quantity already includes planned filling quantity.
            if ($parameter === '' || !is_numeric($qty) || (float)$qty < 0) {
                $warnings[] = "{$order->batch_number}: fiziksel reçete kalem adı veya miktarı geçersiz.";
                continue;
            }
            $rows[] = [
                'key' => $this->key($parameter, $label),
                'parameter' => $parameter,
                'label' => $label,
                'qty' => (float)$qty,
                'per_unit' => is_numeric($r['per_unit'] ?? null) ? (float)$r['per_unit'] : null,
            ];
        }
        return $rows;
    }

    private function movementBalance(string $materialType, int $materialId): ?array
    {
        $entries = StockMovement::query()
            ->where('material_type', $materialType)
            ->where('material_id', $materialId)
            ->orderBy('created_at')->orderBy('id')->get(['type', 'amount']);
        if ($entries->isEmpty()) return null;
        $balance = 0.0;
        foreach ($entries as $m) {
            $amount = (float)$m->amount;
            switch ($m->type) {
                case 'in': $balance += $amount; break;
                case 'out':
                case 'düşüm': $balance -= $amount; break;
                case 'adjustment': $balance = $amount; break;
                default: return null; // Unknown movement type: do not claim stock is sufficient.
            }
        }
        return ['balance' => $balance, 'count' => $entries->count()];
    }

    public function item(OrderItem $item)
    {
        // Use the same permission middleware on the route as the existing planning index.
        $orders = ProductionOrder::query()
            ->with(['stockCard', 'productionFormulaDetails.formulaDetail.rawMaterial', 'filling'])
            ->where('order_item_id', $item->id)
            ->where('status', '!=', 'cancelled')
            ->orderBy('id')->get();

        $warnings = [];
        $chemNeeds = [];
        $physicalNeeds = [];
        $consumedIds = StockMovement::query()
            ->whereIn('related_recipe_id', $orders->pluck('id'))
            ->whereIn('type', ['out', 'düşüm'])
            ->distinct()->pluck('related_recipe_id')->map(fn($v) => (int)$v)->all();

        foreach ($orders as $order) {
            // Chemical stock is deducted on production completion, physical materials
            // are needed until filling completion. They have distinct lifecycle rules.
            if (!in_array($order->status, ['planned','in_production','addition','produced','in_filling','filled'], true)) continue;
            if (!in_array((int)$order->id, $consumedIds, true)) {
                foreach ($order->productionFormulaDetails as $detail) {
                    $material = $detail->formulaDetail?->rawMaterial;
                    if (!$material || !is_numeric($detail->calculated_amount)) {
                        $warnings[] = "{$order->batch_number}: kimyasal reçete satırı eksik.";
                        continue;
                    }
                    $mtype = $material->getMorphClass();
                    $key = $mtype.':'.$material->getKey();
                    if (!isset($chemNeeds[$key])) $chemNeeds[$key] = [
                        'name' => $material->name, 'type'=>$mtype, 'id'=>$material->getKey(), 'need'=>0.0
                    ];
                    $chemNeeds[$key]['need'] += (float)$detail->calculated_amount;
                }
            }
            // 'filled' implies filling phase ended; do not plan packaging again.
            if ($order->status === 'filled' || $order->filling?->status === 'completed') continue;
            foreach ($this->physicalRows($order, $warnings) as $r) {
                $k = $r['key'];
                if (!isset($physicalNeeds[$k])) $physicalNeeds[$k] = [
                    'parameter'=>$r['parameter'], 'label'=>$r['label'], 'raw_need'=>0.0
                ];
                $physicalNeeds[$k]['raw_need'] += $r['qty'];
            }
        }

        // Commitments from other jobs, distinct from this order item.
        $otherOrders = ProductionOrder::query()->with([
            'productionFormulaDetails.formulaDetail.rawMaterial','filling'
        ])
            ->whereNotIn('id', $orders->pluck('id')->all())
            ->whereIn('status', ['planned','in_production','addition','produced','in_filling'])
            ->get();
        $otherConsumed = StockMovement::query()
            ->whereIn('related_recipe_id', $otherOrders->pluck('id'))
            ->whereIn('type', ['out','düşüm'])
            ->distinct()->pluck('related_recipe_id')->map(fn($v)=>(int)$v)->all();
        $otherChem=[]; $otherPhysical=[];
        foreach ($otherOrders as $order) {
            if (!in_array((int)$order->id, $otherConsumed, true)) {
                foreach ($order->productionFormulaDetails as $detail) {
                    $m=$detail->formulaDetail?->rawMaterial;
                    if (!$m || !is_numeric($detail->calculated_amount)) continue;
                    $k=$m->getMorphClass().':'.$m->getKey();
                    $otherChem[$k]=($otherChem[$k] ?? 0) + (float)$detail->calculated_amount;
                }
            }
            if ($order->filling?->status === 'completed') continue;
            foreach ($this->physicalRows($order, $warnings) as $r) {
                $otherPhysical[$r['key']]=($otherPhysical[$r['key']] ?? 0) + $r['qty'];
            }
        }

        $chemical=[];
        foreach ($chemNeeds as $key=>$v) {
            $movement=$this->movementBalance($v['type'], (int)$v['id']);
            $reserved=$otherChem[$key] ?? 0;
            $available=$movement ? max(0, $movement['balance'] - $reserved) : null;
            $chemical[] = [
                'name'=>$v['name'], 'need'=>round($v['need'],2),
                'balance'=>$movement ? round($movement['balance'],2) : null,
                'other'=>round($reserved,2), 'available'=>$available===null ? null : round($available,2),
                'shortage'=>$available===null ? null : round(max(0,$v['need']-$available),2),
            ];
        }
        usort($chemical,fn($a,$b)=>strcmp($a['name'],$b['name']));

        $mappings=config('mkwep_physical_stock.mappings',[]);
        $defaultUnit=config('mkwep_physical_stock.default_unit','adet');
        $physical=[];
        foreach ($physicalNeeds as $key=>$v) {
            $mapping=$mappings[$key] ?? null;
            $unit=(string)($mapping['unit'] ?? $defaultUnit);
            $countable = in_array($unit,['adet','koli','palet'],true);
            $need=$countable ? ceil($v['raw_need']-0.00000001) : round($v['raw_need'],4);
            $other=$otherPhysical[$key]??0;
            $otherNeed=$countable ? ceil($other-0.00000001) : round($other,4);
            $stock=null;
            if (is_array($mapping) && isset($mapping['material_type'],$mapping['material_id'])
                && is_string($mapping['material_type']) && is_numeric($mapping['material_id'])) {
                $stock=$this->movementBalance($mapping['material_type'],(int)$mapping['material_id']);
            }
            $available=$stock ? max(0,$stock['balance']-$otherNeed) : null;
            $physical[]=[
                'parameter'=>$v['parameter'], 'label'=>$v['label'], 'unit'=>$unit,
                'need'=>$need, 'balance'=>$stock ? $stock['balance'] : null,
                'other'=>$otherNeed, 'available'=>$available,
                'shortage'=>$available===null ? null : max(0,$need-$available),
                'stock_status'=>$stock ? 'Eşleştirildi (kontrol edilebilir)' : 'Stok eşleşmesi yok / doğrulanamadı',
            ];
        }
        usort($physical,fn($a,$b)=>strcmp($a['parameter'].$a['label'],$b['parameter'].$b['label']));

        return view('production_orders.material_needs', compact('item','orders','chemical','physical','warnings'));
    }
}
