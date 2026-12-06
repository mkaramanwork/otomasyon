<?php

namespace App\Http\Controllers;

use App\Models\Filling;
use App\Models\ProductionLog;
use App\Models\ProductionOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FillingController extends Controller
{
    private const VARIANCE = 'Dolum Sapma Bildirimi';
    private const RESTART = 'Dolum Kalan Yeniden Sevk';
    private const CONDITIONAL = 'Dolum Sartli Kapatildi';

    private function manager(): bool
    {
        $u = Auth::user();
        return $u !== null && ($u->hasRole('admin') || $u->can('production-orders.start'));
    }

    private function varianceLogs(int $orderId)
    {
        return ProductionLog::where('production_order_id', $orderId)
            ->where('event', self::VARIANCE)->orderBy('id')->get();
    }

    private function lastDecision(int $orderId)
    {
        return ProductionLog::where('production_order_id', $orderId)
            ->whereIn('event', [self::VARIANCE, self::RESTART, self::CONDITIONAL])
            ->orderByDesc('id')->first();
    }

    private function reportedTotal(int $orderId): int
    {
        $sum = 0;
        foreach ($this->varianceLogs($orderId) as $log) {
            $data = json_decode((string) $log->description, true);
            if (is_array($data)) $sum += (int)($data['actual'] ?? 0);
        }
        return $sum;
    }

    public function index()
    {
        $fillings = Filling::with(['productionOrder.product', 'productionOrder.line',
            'productionOrder.orderItem.order', 'physicalFormula', 'fillingLine'])
            ->whereIn('status', ['pending', 'in_progress'])
            ->whereHas('productionOrder', fn ($q) => $q->where('status', 'in_filling'))
            ->orderBy('id')->get()->filter(function ($filling) {
                $last = $this->lastDecision((int)$filling->production_order_id);
                return !$last || $last->event !== self::VARIANCE;
            });
        return view('production_orders.filling', compact('fillings'));
    }

    public function complete(Request $request, Filling $filling)
    {
        $data = $request->validate([
            'filled_quantity'=>'required|integer|min:0',
            'difference_reason'=>'nullable|string|max:1500',
        ]);
        return DB::transaction(function () use ($filling, $data) {
            $order = ProductionOrder::whereKey($filling->production_order_id)->lockForUpdate()->firstOrFail();
            $current = Filling::whereKey($filling->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'in_filling' || !in_array($current->status, ['pending','in_progress'], true)) {
                return back()->with('error', 'Bu dolum islemi tamamlanmis veya isleme uygun degil.');
            }
            $last = $this->lastDecision($order->id);
            if ($last && $last->event === self::VARIANCE) {
                return back()->with('error', 'Dolum farki yonetici karari bekliyor.');
            }
            $planned=(int)$current->filled_quantity;
            $actual=(int)$data['filled_quantity'];
            $reason=trim((string)($data['difference_reason']??''));
            $previous=$this->reportedTotal($order->id);
            $total=$previous+$actual;
            $kg=$total*(float)$current->volume*(float)$current->density;
            if ($planned < 1 || (float)$current->volume <= 0 || (float)$current->density <= 0) {
                return back()->with('error', 'Dolum planinda miktar, hacim veya yogunluk eksik.');
            }
            if ($actual !== $planned) {
                if ($reason === '') throw ValidationException::withMessages(['difference_reason'=>'Eksik veya fazla dolum icin gerekce girilmelidir.']);
                ProductionLog::create([
                    'production_order_id'=>$order->id, 'event'=>self::VARIANCE,
                    'description'=>json_encode(['filling_id'=>$current->id, 'planned'=>$planned,
                        'actual'=>$actual,'difference'=>$actual-$planned,'reason'=>$reason,
                        'previous_actual'=>$previous,'cumulative_actual'=>$total], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'user_id'=>Auth::id(),'logged_at'=>now(),
                ]);
                $current->update(['status'=>'in_progress']);
                return redirect()->route('production_orders.index',['status_group'=>'conditional'])
                    ->with('success','Fark ve gerekce kaydedildi. Yonetici kalan dolumu sevk edebilir veya sartli kapatabilir.');
            }
            if ($kg > (float)$order->quantity_kg+0.01) {
                return back()->with('error','Toplam gerceklesen dolum harmanlanan miktari asiyor.');
            }
            $current->update(['filled_quantity'=>$total,'status'=>'completed']);
            $order->update(['status'=>'filled']);
            ProductionLog::create([
                'production_order_id'=>$order->id, 'event'=>'Dolum Tamamlandi',
                'description'=>'Onceki turlar '.$previous.' adet; son tur '.$actual.' adet; toplam '.$total.' adet; toplam '.round($kg,2).' kg.',
                'user_id'=>Auth::id(),'logged_at'=>now(),
            ]);
            return redirect()->route('production_orders.index',['status_group'=>'filled'])
                ->with('success','Tum dolum turlariyla is emri tamamlandi.');
        });
    }

    private function pendingVariance(ProductionOrder $order, Filling $filling): array
    {
        $last=$this->lastDecision($order->id);
        $report=$last && $last->event===self::VARIANCE ? json_decode((string)$last->description,true):null;
        if (!is_array($report) || (int)($report['filling_id']??0)!==(int)$filling->id
            || !array_key_exists('planned',$report) || !array_key_exists('actual',$report)
            || trim((string)($report['reason']??''))===''
            || $filling->status!=='in_progress') {
            throw ValidationException::withMessages(['filling'=>'Yonetici karari bekleyen gecerli dolum farki bulunamadi.']);
        }
        return $report;
    }

    public function dispatchRemaining(ProductionOrder $productionOrder)
    {
        abort_unless($this->manager(),403,'Bu islem uretim yoneticisine aittir.');
        return DB::transaction(function () use ($productionOrder) {
            $order=ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->status!=='in_filling') return back()->with('error','Is emri dolumda degil.');
            $filling=Filling::where('production_order_id',$order->id)->lockForUpdate()->first();
            if (!$filling) return back()->with('error','Dolum plani bulunamadi.');
            $report=$this->pendingVariance($order,$filling);
            $remaining=(int)$report['planned']-(int)$report['actual'];
            if ($remaining<=0) return back()->with('error','Bu turda kalan adet bulunmuyor; farki sartli degerlendirin.');
            $previous=$this->reportedTotal($order->id);
            $totalPotential=($previous+$remaining)*(float)$filling->volume*(float)$filling->density;
            if ($totalPotential>(float)$order->quantity_kg+0.01) return back()->with('error','Kalan sevk toplam kg sinirini asiyor.');
            // Aynı fiziksel reçete ve hat üzerinde kalan tur; daha once onaylanmis plan esas alinir.
            $filling->update(['filled_quantity'=>$remaining,'status'=>'pending']);
            ProductionLog::create([
                'production_order_id'=>$order->id,'event'=>self::RESTART,
                'description'=>'Yonetici kalan '.$remaining.' adedi mevcut dolum hattina yeniden sevk etti. Onceki turlarda bildirilen toplam: '.$previous.' adet. Kaynak sapma gerekcesi: '.$report['reason'],
                'user_id'=>Auth::id(),'logged_at'=>now(),
            ]);
            return redirect()->route('production_orders.filling')
                ->with('success','Kalan '.$remaining.' adet yeniden aktif doluma gonderildi.');
        });
    }

    public function conditionalClose(ProductionOrder $productionOrder)
    {
        abort_unless($this->manager(),403,'Bu islem uretim yoneticisine aittir.');
        return DB::transaction(function () use ($productionOrder) {
            $order=ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->status!=='in_filling') return back()->with('error','Is emri dolumda degil.');
            $filling=Filling::where('production_order_id',$order->id)->lockForUpdate()->first();
            if (!$filling) return back()->with('error','Dolum plani bulunamadi.');
            $report=$this->pendingVariance($order,$filling);
            $total=$this->reportedTotal($order->id);
            $kg=$total*(float)$filling->volume*(float)$filling->density;
            if ($kg>(float)$order->quantity_kg+0.01) return back()->with('error','Toplam dolum harmanlama kg miktarini asiyor.');
            $original=(int)($order->planned_quantity ?: 0);
            $filling->update(['filled_quantity'=>$total,'status'=>'completed']);
            $order->update(['status'=>'filled']);
            ProductionLog::create([
                'production_order_id'=>$order->id,'event'=>self::CONDITIONAL,
                'description'=>'Uretim yoneticisi sartli kapatti. Toplam gerceklesen '.$total.' adet; siparis plani '.($original?:'-').' adet. Son fark gerekcesi: '.$report['reason'],
                'user_id'=>Auth::id(),'logged_at'=>now(),
            ]);
            return redirect()->route('production_orders.index',['status_group'=>'filled'])
                ->with('success','Gerekceli sartli kapatma tamamlandi; toplam '.$total.' adet kaydedildi.');
        });
    }
}
