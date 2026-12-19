<?php
namespace App\Services\Vms;
final class ExperimentPlan {
 /** Stable component keys; legacy single-result plans keep their original characteristic. */
 public static function componentList(array $details):array {
  return ($details['component_mode']??'single')==='multi'?($details['components']??[]):[];
 }
 public static function performanceKeys(array $details):array {
  $base=array_values($details['characteristics']??[]);$components=self::componentList($details);if(!$components)return $base;
  $keys=[];foreach($components as $c)foreach($base as $k)$keys[]=$k.'@'.$c['id'];return $keys;
 }
 public static function componentFor(array $details,string $key):?array {
  $id=explode('@',$key,2)[1]??null;if($id===null)return null;foreach(self::componentList($details) as $c)if($c['id']===$id)return $c;return null;
 }
 public static function baseKey(string $key):string {return explode('@',$key,2)[0];}
 public static function steps(array $profile):array {
  $d=$profile['details']??[];
  return $d['steps']??[['algorithm'=>$profile['algorithm'],'alpha'=>$d['input']['alpha']??.05,'minimum'=>2,'criteria'=>$d['criteria']??[],'constants'=>array_intersect_key($d['input']??[],array_flip(['expression','max_outliers','k','lod_multiplier','loq_multiplier']))]];
 }
 public static function mode(string $algorithm,array $example,array $step=[]):string {return $algorithm==='calibration_curve'?'person_manual':(in_array($algorithm,['t_ind','t_welch'],true)?'groups':(isset($example['groups'])?'groups':(isset($example['values'])||$algorithm==='t_one'?'person':(($step['scope']??'shared')==='person'?'person_manual':'manual'))));}
 public static function needsMeasurements(array $plan,array $catalog):bool {foreach($plan['profiles']??[] as $p)foreach(self::steps($p) as $step){$key=$step['algorithm'];if(in_array(self::mode($key,$catalog[$key]['example'],$step),['person','groups'],true))return true;}return false;}
 public static function number($v):float {if(!is_scalar($v)||is_bool($v)||!is_numeric(str_replace(',','.',trim((string)$v)))||!is_finite($x=(float)str_replace(',','.',trim((string)$v))))throw new \RuntimeException('Geçerli sonlu sayı girin.');return $x;}
 public static function extra($raw,$example) {
  if(is_array($example)){if(!is_string($raw))throw new \RuntimeException('Ek veri biçimi hatalı.');if(array_is_list($example)&&isset($example[0])&&is_numeric($example[0])){return array_map(self::number(...),preg_split('/[\r\n\t;]+/',trim($raw),-1,PREG_SPLIT_NO_EMPTY));} $v=json_decode($raw,true,32,JSON_THROW_ON_ERROR);if(!is_array($v))throw new \RuntimeException('Yapılandırılmış veri gerekli.');return $v;}
  return is_string($example)?(string)$raw:self::number($raw);
 }
 public static function jobs(array $plan,array $grid,array $extras,array $catalog,array $dates=[]):array {
  $jobs=[];$people=$plan['people'];$groups=[];$rowMap=[];$dayMap=[];
  foreach($people as $p){$id=(string)$p['id'];$groups[$id]=[];$rowMap[$id]=[];foreach($grid[$id]??[] as $row=>$v){if($v!==null&&trim((string)$v)!==''){$groups[$id][]=self::number($v);$rowMap[$id][]=(int)$row+1;$dayMap[$id][]=$dates[$id][$row]??null;}}}
  foreach($plan['profiles'] as $profile)foreach(self::steps($profile) as $i=>$step){$overrideKey=$profile['id'].':'.$i;if(array_key_exists($overrideKey,$plan['criteria_overrides']??[])){$step['profile_criteria']=$step['criteria']??[];$step['criteria']=$plan['criteria_overrides'][$overrideKey];}$key=$step['algorithm'];$combine=$key!=='intermediate_crossed';$ex=$catalog[$key]['example'];$mode=self::mode($key,$ex,$step);$scopes=str_starts_with($mode,'person')?array_keys($groups):['all'];$localGroups=$groups;$localRows=$rowMap;$localDays=$dayMap;foreach($scopes as $scope){$id=$profile['id'].'_'.$i.'_'.$scope;if($key==='calibration_curve'&&($extras[$id]['active']??'1')==='0')continue;$input=[];$error=null;$comparisonPeople=[];$groupValues=[];$min=max((int)($step['minimum']??2),$key==='grubbs'?3:2);try {
   if($mode==='person'){if(count($localGroups[$scope])<$min)throw new \RuntimeException('Grup: '.count($localGroups[$scope]).' ölçüm; gerekli: '.$min.'. Gruplamayı kontrol edin.');$input[$key==='t_one'?'x':'values']=$localGroups[$scope];}
   if($mode==='groups'){
     $useGroups=$groups;$localRows=$rowMap;$localDays=$dayMap;
     $groupValues=array_values($useGroups);foreach(array_keys($useGroups) as $groupId){$parts=explode('@',(string)$groupId,2);$person=array_column($people,null,'id')[$parts[0]]??[];$comparisonPeople[]=['name'=>($person['name']??$parts[0]).(isset($parts[1])?' / '.$parts[1]:'')];}
     if($key==='intermediate_crossed'){
       $matrix=[];$dayKeys=null;foreach($people as $person){$pid=(string)$person['id'];$byDay=[];foreach($groups[$pid]??[] as $idx=>$value){$day=$dayMap[$pid][$idx]??null;if(!$day)throw new \RuntimeException('Çapraz tasarım için bütün ölçümlere tarih girin.');$byDay[$day][]=$value;}ksort($byDay);if(count($byDay)<2)throw new \RuntimeException('Her personel için en az iki ortak tarih gerekir.');if($dayKeys===null)$dayKeys=array_keys($byDay);if($dayKeys!==array_keys($byDay))throw new \RuntimeException('Personeller aynı günlerde çalışmalı: dengeli çapraz tasarım gerekli.');$matrix[]=array_values($byDay);}
       $counts=[];foreach($matrix as $person)foreach($person as $cell)$counts[]=count($cell);if(count($matrix)<2||count(array_unique($counts))!==1)throw new \RuntimeException('Dengeli personel × gün tasarımı gerekir.');if(min($counts)===1){if(count($dayKeys)<$min)throw new \RuntimeException('Tek ölçüm/gün tasarımı: personel başına '.count($dayKeys).' gün; gerekli: '.$min.'.');}elseif(min($counts)<$min)throw new \RuntimeException('Her personel–gün hücresinde en az '.$min.' tekrar gerekir.');$input['groups']=$matrix;
     }
     if($key!=='intermediate_crossed'&&(count($useGroups)<2||min(array_map('count',$useGroups))<$min))throw new \RuntimeException(count($useGroups).' grup; ölçüm adetleri: '.implode(', ',array_map('count',$useGroups)).'; gerekli: grup başına '.$min.'. Personel başına ölçüm sayısını kontrol edin.');
     if(in_array($key,['f_variance','t_ind','t_welch'],true)&&count($useGroups)!==2)throw new \RuntimeException('Bu test tam olarak iki personel grubu gerektirir.');
     if(in_array($key,['t_ind','t_welch'],true)){[$input['x'],$input['y']]=array_values($useGroups);}elseif($key!=='intermediate_crossed'){$input['groups']=array_values($useGroups);}
   }
   foreach($ex as $field=>$sample){if(array_key_exists($field,$input))continue;if($field==='alpha'){$input[$field]=(float)($step['alpha']??.05);continue;}if($key==='bias'&&in_array($field,['reference','u_reference'],true)&&isset($plan['component'][$field])){$input[$field]=(float)$plan['component'][$field];continue;}if(array_key_exists($field,$step['constants']??[])){$input[$field]=$step['constants'][$field];continue;}$raw=$extras[$id][$field]??null;if($raw===null&&$key==='uncertainty_budget'&&$field==='components'&&!empty($step['budget_template']))$raw=json_encode($step['budget_template'],JSON_THROW_ON_ERROR);if($key==='nordtest'&&in_array($field,['u_rw','u_bias'],true)&&!empty($extras[$id][$field==='u_rw'?'source_rw':'source_bias']))$raw='0';if($raw===null||trim((string)$raw)==='')throw new \RuntimeException('Ek veri bekleniyor: '.$field);$input[$field]=self::extra($raw,$sample);}if($key==='calibration_curve'&&count($input['x'])<max(3,$min))throw new \RuntimeException('Kalibrasyon noktası sayısı yetersiz.');
  }catch(\Throwable $e){$error=$e->getMessage();}
  $jobs[]=['profile'=>$profile,'step'=>$step,'algorithm'=>$key,'scope'=>(string)$scope,'input'=>$input,'step_index'=>$i,'row_map'=>$mode==='person'?($localRows[$scope]??[]):($mode==='groups'?$localRows:[]),'dates'=>$mode==='person'?($localDays[$scope]??[]):($mode==='groups'?$localDays:[]),'comparison_people'=>$comparisonPeople,'group_values'=>$groupValues,'grouping'=>$combine?'person':'session','group_reason'=>$combine?'Personel bazlı hesaplama; tarihler ham veride korunur.':null,'error'=>$error];}}
  return $jobs;
 }
 public static function normaliseCriteria(array $rules,array $metrics):array {
  if(!array_is_list($rules))throw new \RuntimeException('Kriter listesi hatalı.');$out=[];
  foreach($rules as $r){if(!is_array($r)||!in_array($r['metric']??null,$metrics,true)||!in_array($r['op']??null,['<=','>=','abs_lte','between'],true)||!isset($r['limit']))throw new \RuntimeException('Kabul kriteri hatalı.');$limit=self::number($r['limit']);$upper=isset($r['upper'])&&$r['upper']!==''?self::number($r['upper']):null;if($r['op']==='between'&&($upper===null||$upper<$limit))throw new \RuntimeException('Kriter üst sınırı hatalı.');$out[]=['metric'=>$r['metric'],'op'=>$r['op'],'limit'=>$limit,'upper'=>$upper];}return $out;
 }
 public static function criteria(array $rules,array $metrics):array { $out=[];foreach($rules as $r){$v=$metrics[$r['metric']]??null;$l=(float)$r['limit'];$pass=is_numeric($v)?match($r['op']){'<='=>$v<=$l,'>='=>$v>=$l,'abs_lte'=>abs($v)<=$l,'between'=>$v>=$l&&$v<=(float)$r['upper'],default=>null}:null;$out[]=['rule'=>$r,'value'=>$v,'passed'=>$pass];}return $out; }
}
