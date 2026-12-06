<?php
namespace App\Services;

use App\Models\Filling;
use App\Models\ProductionLine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MkwepFillingCapacity
{
    public static function days(string $start, string $end): array
    {
        $a = Carbon::parse($start)->startOfDay();
        $b = Carbon::parse($end)->startOfDay();
        if ($b->lessThan($a) || $a->diffInDays($b) > 30) {
            throw ValidationException::withMessages(['filling_end_at' => 'Dolum tarihi 1-31 gunluk bir aralik olmali.']);
        }
        $days=[];
        while ($a->lessThanOrEqualTo($b)) { $days[]=$a->toDateString();$a->addDay(); }
        return $days;
    }

    public static function report(int $lineId, string $start, string $end, ?int $excludeOrderId = null): array
    {
        $line=ProductionLine::where('type','dolum')->findOrFail($lineId);
        $dates=self::days($start,$end);
        $capacity=(float)($line->capacity_litre ?? 0);
        $usage=array_fill_keys($dates,0.0);
        $orders=[];
        $fillings=Filling::with(['productionOrder.orderItem.order','productionOrder.stockCard'])
            ->where('filling_line_id',$lineId)
            ->whereIn('status',['pending','in_progress','completed'])
            ->whereNotNull('planned_start_at')->whereNotNull('planned_end_at')
            ->whereDate('planned_start_at','<=',end($dates))
            ->whereDate('planned_end_at','>=',$dates[0])->get();
        foreach($fillings as $f){
            if($excludeOrderId && (int)$f->production_order_id === $excludeOrderId)continue;
            if($f->productionOrder?->status === 'cancelled')continue;
            $all=self::days((string)$f->planned_start_at,(string)$f->planned_end_at);
            $litres=(float)$f->filled_quantity*(float)$f->volume;
            $perDay=$litres/count($all);
            foreach($all as $day){if(array_key_exists($day,$usage))$usage[$day]+=$perDay;}
            $orders[]=['batch'=>$f->productionOrder?->batch_number ?? '#'.$f->production_order_id,
                'order'=>$f->productionOrder?->orderItem?->order?->tracking_code ?? '-',
                'start'=>Carbon::parse($f->planned_start_at)->format('d.m.Y'),
                'end'=>Carbon::parse($f->planned_end_at)->format('d.m.Y'),
                'litres'=>round($litres,2),'kg'=>round($litres*(float)$f->density,2),
                'status'=>$f->productionOrder?->status ?? '-'];
        }
        $rows=[];
        foreach($dates as $day){$used=round($usage[$day],2);$rows[]=['date'=>$day,'capacity'=>$capacity,'used_litres'=>$used,'remaining_litres'=>$capacity>0?round($capacity-$used,2):null,'utilization'=>$capacity>0?round(100*$used/$capacity,1):null];}
        return ['line'=>$line->name,'daily_capacity'=>$capacity,'days'=>$rows,'orders'=>$orders];
    }

    public static function assertFits(int $lineId,string $start,string $end,int $qty,float $volume,?int $excludeOrderId=null): array
    {
        $r=self::report($lineId,$start,$end,$excludeOrderId);
        if($r['daily_capacity']<=0){
            throw ValidationException::withMessages(['filling_line_id'=>'Bu dolum hattinin kapasitesi tanimlanmamis. Uretim Hatlari ekraninda Kapasite (Litre) giriniz.']);
        }
        $perDay=$qty*$volume/count($r['days']);
        foreach($r['days'] as $day){
            if($day['used_litres']+$perDay>$r['daily_capacity']+0.001){
                throw ValidationException::withMessages(['filling_start_at'=>$day['date'].' gununde dolum hatti kapasitesi doluyor. Kalan: '.max(0,round($day['remaining_litres'],2)).' L, talep: '.round($perDay,2).' L/gun. Tarihi veya hatti degistirin.']);
            }
        }
        return $r;
    }
}
