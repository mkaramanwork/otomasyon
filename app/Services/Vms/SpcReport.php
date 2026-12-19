<?php
namespace App\Services\Vms;
final class SpcReport {
 public static function fields(object $c,array $b,array $points):array{return ['card'=>'SPC-'.$c->id,'title'=>$c->title,'method'=>$c->method,'sample'=>$c->sample,'unit'=>$c->unit,'count'=>count($points),'person'=>implode(', ',array_unique(array_column($points,'person'))),'date'=>count($points)?end($points)->measured_at:'','lsl'=>$c->lsl,'usl'=>$c->usl]+$b;}
 public static function blocks(object $c,array $b,array $points):array{
  $limits=[];foreach(['n'=>'Başlangıç n','mean'=>'CL','s'=>'s','rsd'=>'RSD %','l1'=>'−1s','u1'=>'+1s','l2'=>'−2s','u2'=>'+2s','l3'=>'−3s','u3'=>'+3s'] as $k=>$label)$limits[]=[$label,$b[$k]];
  $rows=[];foreach($points as $p){$e=json_decode($p->evaluation,true,64,JSON_THROW_ON_ERROR);$rows[]=[$p->measured_at,$p->person,$p->value,$e['z'],$e['spc'],$e['spec'],implode(', ',$e['rules']),$p->review??''];}
  return [['kind'=>'text','title'=>'SPC kontrol kartı','text'=>'SPC-'.$c->id.' · '.$c->method.' · '.$c->sample.' · '.$c->unit.' · Pilot / geçici limitler','section'=>'spc'],['kind'=>'table','title'=>'Grafikte Kullanılan Limitler','headers'=>['Parametre','Değer'],'rows'=>$limits,'section'=>'spc'],['kind'=>'spc_chart','title'=>'Kontrol grafiği','section'=>'spc'],['kind'=>'table','title'=>'Takip ölçümleri','headers'=>['Tarih','Personel','Sonuç','Z','SPC','Spesifikasyon','Kurallar','İnceleme'],'rows'=>$rows,'section'=>'spc']];
 }
}
