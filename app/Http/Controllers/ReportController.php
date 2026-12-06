<?php
namespace App\Http\Controllers;

use App\Models\Filling;
use App\Models\PhysicalParameter;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\RawMaterial;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReportController extends Controller
{
    private function dates(Request $request): array
    {
        return $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);
    }

    public function fillings(Request $request)
    {
        $filters = $request->validate([
            'start_date' => 'nullable|date', 'end_date' => 'nullable|date|after_or_equal:start_date',
            'batch' => 'nullable|string|max:120', 'product' => 'nullable|string|max:120',
            'status' => 'nullable|string|max:60', 'line' => 'nullable|string|max:120',
        ]);
        $query = Filling::query()
            ->when(!empty($filters['start_date']), fn($q) => $q->whereDate('created_at', '>=', $filters['start_date']))
            ->when(!empty($filters['end_date']), fn($q) => $q->whereDate('created_at', '<=', $filters['end_date']))
            ->when(!empty($filters['status']), fn($q) => $q->where('status', $filters['status']))
            ->when(!empty($filters['batch']), fn($q) => $q->whereHas('productionOrder', fn($s) => $s->where('batch_number','like','%'.$filters['batch'].'%')))
            ->when(!empty($filters['product']), fn($q) => $q->whereHas('productionOrder.product', fn($s) => $s->where('name','like','%'.$filters['product'].'%')))
            ->when(!empty($filters['line']), fn($q) => $q->whereHas('fillingLine', fn($s) => $s->where('name','like','%'.$filters['line'].'%')));
        $recordCount = (clone $query)->count(); // fillings tablosunda total_kg kolonu yok; kayit sayisini say.
        $fillings = $query->with([
            'productionOrder.product', 'fillingLine', 'physicalFormula.details.parameter',
            'productionOrder.formula.details.rawMaterial', 'productionOrder.logs.user',
        ])->orderByDesc('id')->paginate(25)->withQueryString();
        return view('reports.fillings', compact('fillings','recordCount'));
    }

    public function stochReport(Request $request)
    {
        $filters = $request->validate([
            'start_date' => 'nullable|date','end_date' => 'nullable|date|after_or_equal:start_date',
            'material' => 'nullable|string|max:120','type' => 'nullable|in:in,out,düşüm,adjustment',
            'batch' => 'nullable|string|max:120',
        ]);
        $rawType = (new RawMaterial)->getMorphClass();
        $query = StockMovement::query()->where('material_type', $rawType)
            ->when(!empty($filters['start_date']),fn($q)=>$q->whereDate('created_at','>=',$filters['start_date']))
            ->when(!empty($filters['end_date']),fn($q)=>$q->whereDate('created_at','<=',$filters['end_date']))
            ->when(!empty($filters['type']),fn($q)=>$q->where('type',$filters['type']))
            ->when(!empty($filters['material']),function($q) use($filters){
                $term=$filters['material'];
                $q->whereIn('material_id',RawMaterial::select('id')->where(function($s) use($term){
                    $s->where('name','like','%'.$term.'%')->orWhere('stock_code','like','%'.$term.'%');
                }));
            })
            ->when(!empty($filters['batch']),fn($q)=>$q->whereHas('productionOrder',fn($s)=>$s->where('batch_number','like','%'.$filters['batch'].'%')));
        $totals = (clone $query)->selectRaw('type, SUM(amount) as quantity')->groupBy('type')->pluck('quantity','type');
        $movements = $query->with(['material','triggeredBy','productionOrder.product'])
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(25)->withQueryString();
        return view('reports.stoch',compact('movements','totals'));
    }

    public function physicalStockMovements(Request $request)
    {
        $filters=$request->validate([
            'start_date'=>'nullable|date','end_date'=>'nullable|date|after_or_equal:start_date',
            'material'=>'nullable|string|max:120','type'=>'nullable|in:in,out,düşüm,adjustment',
            'batch'=>'nullable|string|max:120', 'unit'=>'nullable|string|max:10',
        ]);
        $physicalType=(new PhysicalParameter)->getMorphClass();
        $query=StockMovement::query()->where('stock_movements.material_type',$physicalType)
            ->when(!empty($filters['start_date']),fn($q)=>$q->whereDate('stock_movements.created_at','>=',$filters['start_date']))
            ->when(!empty($filters['end_date']),fn($q)=>$q->whereDate('stock_movements.created_at','<=',$filters['end_date']))
            ->when(!empty($filters['type']),fn($q)=>$q->where('stock_movements.type',$filters['type']))
            ->when(!empty($filters['batch']),fn($q)=>$q->whereHas('productionOrder',fn($s)=>$s->where('batch_number','like','%'.$filters['batch'].'%')))
            ->when(!empty($filters['material'])||!empty($filters['unit']),function($q)use($filters){
                $q->whereIn('stock_movements.material_id',PhysicalParameter::select('id')
                    ->when(!empty($filters['unit']),fn($s)=>$s->where('unit',$filters['unit']))
                    ->when(!empty($filters['material']),function($s)use($filters){
                        $term=$filters['material'];
                        $s->where(fn($p)=>$p->where('name','like','%'.$term.'%')->orWhere('stock_code','like','%'.$term.'%'));
                    }));
            });
        $totals=(clone $query)->join('physical_parameters as pp','pp.id','=','stock_movements.material_id')
            ->selectRaw('pp.unit as unit, stock_movements.type as movement_type, SUM(stock_movements.amount) as quantity')
            ->groupBy('pp.unit','stock_movements.type')->get();
        $movements=$query->with(['material','triggeredBy','productionOrder.product'])
            ->orderByDesc('stock_movements.created_at')->orderByDesc('stock_movements.id')
            ->paginate(25)->withQueryString();
        return view('reports.physical_stoch',compact('movements','totals'));
    }

    public function stockCard(Request $request,$productId)
    {
        $filters=$request->validate([
            'start_date'=>'nullable|date','end_date'=>'nullable|date|after_or_equal:start_date',
            'type'=>'nullable|in:in,out,düşüm,adjustment',
        ]);
        $product=Product::findOrFail($productId);
        $base=StockMovement::where('material_id',$productId)->where('material_type',(new Product)->getMorphClass());
        // Sayim (adjustment) mutlak stok degeridir; kronolojik sirayla uygulanir.
        $lastAdjustment=(clone $base)->where('type','adjustment')->orderByDesc('created_at')->orderByDesc('id')->first();
        $stock=(float)($lastAdjustment?->amount ?? 0);
        $deltas=(clone $base)->when($lastAdjustment,function($q)use($lastAdjustment){
            $q->where(fn($x)=>$x->where('created_at','>',$lastAdjustment->created_at)
                ->orWhere(fn($y)=>$y->where('created_at','=',$lastAdjustment->created_at)->where('id','>',$lastAdjustment->id)));
        })->selectRaw("COALESCE(SUM(CASE WHEN type='in' THEN amount WHEN type IN ('out','düşüm') THEN -amount ELSE 0 END),0) as delta")->value('delta');
        $stock+=(float)$deltas;
        $movements=(clone $base)
            ->when(!empty($filters['start_date']),fn($q)=>$q->whereDate('created_at','>=',$filters['start_date']))
            ->when(!empty($filters['end_date']),fn($q)=>$q->whereDate('created_at','<=',$filters['end_date']))
            ->when(!empty($filters['type']),fn($q)=>$q->where('type',$filters['type']))
            ->with('triggeredBy')->orderByDesc('created_at')->orderByDesc('id')->paginate(25)->withQueryString();
        return view('reports.card',compact('product','movements','stock'));
    }

    public function stockAdjustment(Request $request,$productId)
    {
        $data=$request->validate(['counted_qty'=>'required|numeric|min:0|max:9999999']);
        Product::findOrFail($productId);
        StockMovement::create([
            'type'=>'adjustment','material_id'=>$productId,'material_type'=>(new Product)->getMorphClass(),
            'amount'=>$data['counted_qty'],'triggered_by'=>Auth::id(),
        ]);
        return redirect()->route('reports.card',$productId)->with('success','Sayım sonucu kaydedildi.');
    }

    // Bu metot, mevcut reports.product rotasi burada tanimliysa baglanabilir.
    public function productReport(Request $request)
    {
        $filters=$request->validate([
            'start_date'=>'nullable|date','end_date'=>'nullable|date|after_or_equal:start_date',
            'batch'=>'nullable|string|max:120','product'=>'nullable|string|max:120',
            'status'=>'nullable|string|max:60',
        ]);
        $orders=ProductionOrder::query()
            ->when(!empty($filters['start_date']),fn($q)=>$q->whereDate('planned_at','>=',$filters['start_date']))
            ->when(!empty($filters['end_date']),fn($q)=>$q->whereDate('planned_at','<=',$filters['end_date']))
            ->when(!empty($filters['batch']),fn($q)=>$q->where('batch_number','like','%'.$filters['batch'].'%'))
            ->when(!empty($filters['status']),fn($q)=>$q->where('status',$filters['status']))
            ->when(!empty($filters['product']),function($q)use($filters){
                $term=$filters['product'];
                $q->whereHas('product',fn($s)=>$s->where('name','like','%'.$term.'%'));
            })
            ->with(['product','creator','formula','productionFormulaDetails','filling.physicalFormula'])
            ->orderByDesc('id')->paginate(25)->withQueryString();
        return view('reports.product',compact('orders'));
    }
}
