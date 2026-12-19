<?php
namespace App\Services\Vms;
/** Chronological active measurements only. Baseline never enters the sequence. */
final class SpcTracking {
 public static function evaluate(array $baseline,iterable $points,?float $lsl,?float $usl):\Generator {
  $history=[];
  foreach($points as $point){$x=(float)$point->value;yield [$point,Spc::evaluate($baseline,$history,$x,$lsl,$usl)];$history[]=$x;if(count($history)>7)array_shift($history);}
 }
}
