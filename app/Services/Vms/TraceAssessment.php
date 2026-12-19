<?php
namespace App\Services\Vms;
final class TraceAssessment {
 public static function evaluate(array $assessment, bool $revisionChanged, array $reports, int $alarms): array {
  $issues=[];
  if($revisionChanged)$issues[]='Yeni metot revizyonu mevcut';
  foreach(['missing'=>'Eksik/güncel olmayan hesaplama','failed'=>'Karşılanmayan kriter','unknown'=>'Belirsiz kriter'] as $k=>$label)if(!empty($assessment[$k]))$issues[]=$label.' ('.count($assessment[$k]).')';
  if($alarms)$issues[]='İncelenmemiş SPC alarmı ('.$alarms.')';
  $approved=array_filter($reports,fn($r)=>$r['status']==='approved');
  $current=array_filter($approved,fn($r)=>$r['current']);
  if(!$approved)$issues[]='Erişilebilir onaylı rapor yok';
  elseif(!$current)$issues[]='Onaylı rapor kaynak verisi güncel değil';
  if(array_filter($current,fn($r)=>$r['decision']==='unsuitable'))$issues[]='Uygun olmayan teknik karar mevcut';
  if(array_filter($current,fn($r)=>$r['decision']==='conditional'))$issues[]='Koşullu teknik karar mevcut';
  if($current&&!array_filter($current,fn($r)=>$r['decision']==='suitable'&&in_array($r['kind'],['method','combined'],true)))$issues[]='Güncel uygun metot raporu yok';
  return ['issues'=>$issues,'status'=>$issues?'review':'monitor'];
 }
}
