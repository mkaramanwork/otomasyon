<?php
namespace App\Services\Vms;
use Illuminate\Support\Facades\DB;
final class UncertaintySources {
 public static function forStudy(int $studyId,string $key):array {
  $suffix=explode('@',$key,2)[1]??null;$out=[];
  foreach(DB::table('vms_tests')->where('study_id',$studyId)->get() as $test){
   if((explode('@',$test->characteristic,2)[1]??null)!==$suffix||!in_array(ExperimentPlan::baseKey($test->characteristic),['repeatability','intermediate_precision','bias','calibration_curve'],true))continue;
   $obs=DB::table('vms_observations')->where('test_id',$test->id)->latest('revision')->first();if(!$obs)continue;
   $d=json_decode($obs->data,true,64,JSON_THROW_ON_ERROR);if(!ReportData::observationCurrent($d,json_decode($test->plan,true,64,JSON_THROW_ON_ERROR),(int)$test->revision))continue;
   foreach($d['results']??[] as $i=>$r){if(!empty($r['error'])||!is_array($r['output']['metrics']??null))continue;
    $m=$r['output']['metrics'];$alg=$r['algorithm']??'';$characteristic=ExperimentPlan::baseKey($test->characteristic);if($alg==='repeatability'&&$characteristic!=='repeatability')continue;if(in_array($alg,['intermediate_precision','intermediate_crossed'],true)&&($characteristic!=='intermediate_precision'||($r['scope']??'all')!=='all'))continue;$scope=(string)($r['scope']??'all');$personId=explode('@',$scope,2)[0];$personName=$scope==='all'?'Ortak sonuç':$scope;foreach($d['plan']['people']??[] as $person)if((string)$person['id']===$personId)$personName=$person['name']??$scope;$values=[];if(in_array($alg,['intermediate_precision','intermediate_crossed'],true)){foreach($d['plan']['people']??[] as $p){$pid=(string)$p['id'];foreach($d['grid'][$pid]??[] as $mi=>$v){if($v!==null&&trim((string)$v)!=='')try{$values[]=['value'=>ExperimentPlan::number($v),'date'=>$d['dates'][$pid][$mi]??null,'person'=>$p['name']??$pid];}catch(\RuntimeException $e){}}}}if($alg==='repeatability'){foreach($d['grid'][$personId]??[] as $measurementIndex=>$v){$date=$d['dates'][$personId][$measurementIndex]??null;if(str_contains($scope,'@')&&$date!==explode('@',$scope,2)[1])continue;if($v!==null&&trim((string)$v)!=='')try{$values[]=['value'=>ExperimentPlan::number($v),'date'=>$date];}catch(\RuntimeException $e){}}}
    $fields=match($alg){'calibration_curve'=>($characteristic==='calibration_curve'&&!($m['outside_range']??true)?['u_calibration'=>'Kalibrasyon eğrisi standart belirsizliği']:[]),'intermediate_precision','intermediate_crossed'=>['sd_intermediate'=>'Ortak ara kesinlik SD'],'repeatability'=>['sd'=>'Tekrar SD'],'pooled_sd'=>['pooled_sd'=>'Spool'],'bias'=>['u_bias'=>'Bias tahmininin standart belirsizliği','bias'=>'Bias (işaretli sapma)'],default=>[]};
    foreach($fields as $metric=>$label){if(!is_numeric($m[$metric]??null)||!is_finite((float)$m[$metric]))continue;
     $id=$obs->id.':'.$i.':'.$metric;$out[$id]=['id'=>$id,'label'=>$label.' · '.($r['profile']??$alg).' · '.$personName.' · Veri Rev. '.$obs->revision,'value'=>(float)$m[$metric],'metric'=>$metric,'algorithm'=>$alg,'profile_id'=>$r['profile_id']??null,'step_index'=>$r['step_index']??null,'expected_people'=>array_map(fn($p)=>(string)$p['id'],$d['plan']['people']??[]),'observation_id'=>$obs->id,'test_id'=>$test->id,'revision'=>$obs->revision,'scope'=>$r['scope']??'all','person_name'=>$personName,'measurements'=>$values,'mean'=>$m['mean']??$m['sample_value']??null,'n'=>$m['n']??null,'df'=>$metric==='u_calibration'?($m['df_calibration']??null):(in_array($metric,['sd','pooled_sd'],true)?($m['df']??null):null),'criteria_failed'=>count(array_filter($r['output']['criteria']??[],fn($c)=>($c['passed']??null)===false))>0];
    }
   }
  }
  $out+=self::pooledRepeatSources($out);
  $study=DB::table('vms_studies')->where('id',$studyId)->first();if(!$study)return $out;
  $details=json_decode($study->details,true,64,JSON_THROW_ON_ERROR);return $out+self::definitionSources($details,$key);
 }
 public static function pooledRepeatSources(array $sources):array {
  $sets=[];$out=[];
  foreach($sources as $s){if(($s['algorithm']??null)!=='repeatability'||($s['metric']??null)!=='sd'||!isset($s['profile_id'],$s['step_index'],$s['observation_id']))continue;$sets[$s['observation_id'].':'.$s['profile_id'].':'.$s['step_index']][]=$s;}
  foreach($sets as $key=>$groups){$people=[];$df=0;$ss=0.;$n=0;$measurements=[];$valid=true;$first=$groups[0];$expected=$first['expected_people']??[];if(!$expected)continue;
   foreach($groups as $g){$scope=(string)$g['scope'];$count=$g['n']??null;$d=$g['df']??null;$sd=$g['value']??null;if($scope==='all'||isset($people[$scope])||!in_array($scope,$expected,true)||($g['criteria_failed']??false)||!is_numeric($count)||$count<2||floor($count)!=(float)$count||!is_numeric($d)||(float)$d!=(float)$count-1||!is_numeric($sd)||!is_finite((float)$sd)||$sd<0){$valid=false;break;}$people[$scope]=true;$df+=$d;$n+=$count;$ss+=$d*$sd*$sd;foreach($g['measurements']??[] as $m)$measurements[]=$m+['person'=>$g['person_name']??$scope];}
   if(!$valid||count($people)!==count(array_unique($expected))||$df<=0||!is_finite($ss))continue;
   $id='repeat-pool:'.$key;$out[$id]=['id'=>$id,'label'=>'Ortak tekrarlanabilirlik (Spool) · '.count($people).' personel · Veri Rev. '.$first['revision'],'value'=>sqrt($ss/$df),'metric'=>'pooled_sd','algorithm'=>'repeatability_pooled','observation_id'=>$first['observation_id'],'test_id'=>$first['test_id'],'revision'=>$first['revision'],'scope'=>'all','person_name'=>'Ortak sonuç','measurements'=>$measurements,'mean'=>count($measurements)===$n?array_sum(array_column($measurements,'value'))/$n:null,'n'=>$n,'df'=>$df,'criteria_failed'=>false,'group_details'=>array_map(fn($g)=>['name'=>$g['person_name'],'n'=>$g['n'],'df'=>$g['df'],'sd'=>$g['value']],$groups)];
  }return $out;
 }
 public static function measurementResult(array $sources):?array {foreach(['sd_intermediate','pooled_sd','sd','u_calibration'] as $metric){$matches=array_values(array_filter($sources,fn($s)=>($s['metric']??null)===$metric&&is_numeric($s['mean']??null)));if(count($matches)===1)return ['value'=>$matches[0]['mean'],'label'=>$matches[0]['label'],'source_id'=>$matches[0]['id']];if(count($matches)>1)return null;}return null;}
 public static function definitionSources(array $details,string $key):array {
  $component=ExperimentPlan::componentFor($details,$key);$params=$details['snapshots']['parameter']??[];$unit=$component['unit']??(count($params)===1?($params[0]['metadata']['unit']??null):null);$out=[];if(!is_string($unit)||trim($unit)==='')return $out;
  foreach(['equipment','reference_material'] as $type)foreach($details['snapshots'][$type]??[] as $d){$m=$d['metadata']??[];if(($m['unit']??null)!==$unit)continue;
   if($type==='reference_material'&&$component&&strcasecmp(trim((string)($m['analyte']??'')),trim((string)($component['name']??'')))!==0)continue;
   $base=['type'=>'B','definition_id'=>$d['id'],'definition_snapshot'=>$d,'criteria_failed'=>false,'unit'=>$unit];
   if($type==='equipment'&&is_numeric($m['resolution']??null)&&(float)$m['resolution']>0){$id='definition:'.$d['id'].':resolution';$out[$id]=$base+['id'=>$id,'metric'=>'resolution','distribution'=>'resolution','value'=>(float)$m['resolution'],'label'=>$d['name'].' · Çözünürlük ('.$unit.')'];}
   if(!empty($m['certificate'])&&is_numeric($m['uncertainty']??null)&&(float)$m['uncertainty']>=0&&is_numeric($m['coverage_factor']??null)&&(float)$m['coverage_factor']>0){$metric=$type==='equipment'?'calibration':'crm';$id='definition:'.$d['id'].':'.$metric;$out[$id]=$base+['id'=>$id,'metric'=>$metric,'distribution'=>'expanded','coverage_factor'=>(float)$m['coverage_factor'],'value'=>(float)$m['uncertainty'],'label'=>$d['name'].' · '.$m['certificate'].(isset($m['calibration_point'])?' · Nokta '.$m['calibration_point'].' '.$unit:'').' · U ('.$unit.'), k='.$m['coverage_factor']];}
  }return $out;
 }
}
