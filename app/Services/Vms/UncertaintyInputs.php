<?php
namespace App\Services\Vms;
final class UncertaintyInputs {
 const VERSION = "1.8.0";
 public static function normaliseTemplate(string $json):array {
  $rows=json_decode($json,true,32,JSON_THROW_ON_ERROR);if(!is_array($rows)||!array_is_list($rows)||count($rows)>100)throw new \RuntimeException('Belirsizlik bütçesi bileşen listesi hatalı (en çok 100).');
  $out=[];foreach($rows as $r){if(!is_array($r)||!is_string($r['name']??null)||trim($r['name'])===''||strlen($r['name'])>250||!in_array($r['type']??'B',['A','B'],true)||!in_array($r['distribution']??null,['standard','type_a_mean','expanded','rectangular','triangular','resolution'],true))throw new \RuntimeException('Bileşen adı, tip veya dağılım hatalı.');$row=['name'=>trim($r['name']),'type'=>$r['type']??'B','distribution'=>$r['distribution']];foreach(['value','n','coverage_factor','sensitivity','df'] as $k){if(!isset($r[$k])||$r[$k]==='')continue;$v=ExperimentPlan::number($r[$k]);if(($k==='value'&&$v<0)||(in_array($k,['coverage_factor','df'],true)&&$v<=0)||($k==='n'&&($v<2||floor($v)!==$v)))throw new \RuntimeException('Bileşen sayısal alanı geçersiz.');$row[$k]=$v;}$row['sensitivity']=$row['sensitivity']??1.;$kind=$r['source_kind']??'manual';if(!in_array($kind,['manual','ip','repeat','mean','pooled','bias','calibration','crm','resolution','tolerance','triangle','calibration_curve','weigh_cal','weigh_repeat','weigh_resolution','weigh_drift','weigh_eccentric','volume_cal','volume_tolerance','volume_repeat','volume_resolution','volume_temperature','temperature_cal','temperature_resolution','temperature_stability','time_cal','time_resolution','pressure_cal','purity','standard_concentration','molar_mass','dilution','titrant','blank','recovery','sampling','homogeneity','preparation','stability','matrix','instrument_drift','regression_coeff','pt_uncertainty','bias_correction','other_standard'],true))throw new \RuntimeException('Kaynak türü geçersiz.');$row['source_kind']=$kind;$row['included']=($r['included']??true)!==false;$out[]=$row;}return $out;
 }
 public static function resolve(array $job,array $sources,array $extras):array {
  $key=$job['algorithm'];if(!in_array($key,['uncertainty_budget','nordtest'],true))return $job;
  $id=$job['profile']['id'].'_'.$job['step_index'].'_'.$job['scope'];$e=$extras[$id]??[];
  try{
   $get=function($id)use($sources){$s=$sources[$id]??null;if(!$s)throw new \RuntimeException('Seçilen kaynak güncel değil. Kaynak çalışmayı kaydedip yeniden seçin.');if($s['criteria_failed']??false)throw new \RuntimeException('Kaynak sonuç kabul kriterini karşılamıyor.');return $s;};
   if($key==='uncertainty_budget'&&isset($job['input']['components'])){
    $seen=[];$precision=[];$active=[];$excluded=[];$hasIp=false;
    $classify=static function(array $row)use($sources):string {
     $metric=$sources[$row['source_id']??'']['metric']??null;
     $kind=$row['source_kind']??'manual';
     if($metric==='sd_intermediate'||$kind==='ip')return 'ip';
     if(in_array($metric,['sd','pooled_sd'],true)||in_array($kind,['repeat','pooled','mean'],true))return 'repeat';
     return 'other';
    };
    $enabled=static fn(array $row):bool=>!in_array($row['included']??true,[false,0,'0','false'],true);
    foreach($job['input']['components'] as $row)if($enabled($row)&&$classify($row)==='ip')$hasIp=true;
    $excludedRow=static function(array $row,string $reason)use($sources):array {
     $src=$sources[$row['source_id']??'']??null;
     $value=$src['value']??$row['value']??null;
     $dist=$src['distribution']??$row['distribution']??null;
     $c=$row['sensitivity']??1;
     $u=null;
     if(is_numeric($value)&&is_finite((float)$value)&&(float)$value>=0){
      $v=(float)$value;
      $k=$src['coverage_factor']??$row['coverage_factor']??null;
      $n=$src['n']??$row['n']??null;
      $u=match($dist){'standard'=>$v,'expanded'=>is_numeric($k)&&$k>0?$v/$k:null,'type_a_mean'=>is_numeric($n)&&$n>=2&&floor((float)$n)==(float)$n?$v/sqrt($n):null,'rectangular'=>$v/sqrt(3),'triangular'=>$v/sqrt(6),'resolution'=>$v/sqrt(12),default=>null};
     }
     return ['name'=>$row['name']??'','reason'=>$reason,'value'=>$value,'distribution'=>$dist,'standard_uncertainty'=>$u,'sensitivity'=>$c,'df'=>$src['df']??$row['df']??null,'type'=>$src['type']??$row['type']??null,'source_label'=>$src['label']??null];
    };
    foreach($job['input']['components'] as $row){
     if(!$enabled($row)){$excluded[]=$excludedRow($row,'Kullanıcı tarafından hesap dışı bırakıldı.');continue;}
     $active[]=$row;
    }
    if(!$active)throw new \RuntimeException('Hesaba dahil edilen bileşen yok.');$job['precision_overlap']=count(array_filter($active,fn($row)=>$classify($row)!=='other'))>1;$job['input']['components']=$active;$job['excluded_components']=$excluded;
    foreach($job['input']['components'] as &$row){
     if(empty($row['source_id']))continue;$s=$get($row['source_id']);$metric=$s['metric'];if(in_array($metric,['sd_intermediate','sd','pooled_sd'],true)){$precision[]=$metric;}$kind=$row['source_kind']??'manual';$expected=['calibration_curve'=>'u_calibration','ip'=>'sd_intermediate','repeat'=>'sd','mean'=>'sd','pooled'=>'pooled_sd','bias'=>'u_bias','calibration'=>'calibration','crm'=>'crm','resolution'=>'resolution','weigh_cal'=>'calibration','volume_cal'=>'calibration','temperature_cal'=>'calibration','time_cal'=>'calibration','pressure_cal'=>'calibration','weigh_resolution'=>'resolution','volume_resolution'=>'resolution','temperature_resolution'=>'resolution','time_resolution'=>'resolution','bias_correction'=>'u_bias'];
     if($kind!=='manual'&&($expected[$kind]??null)!==$metric&&!($kind==='repeat'&&$metric==='pooled_sd'&&($s['algorithm']??null)==='repeatability_pooled'))throw new \RuntimeException('Seçilen kayıt bileşen kaynağı ile uyumsuz.');
     if(isset($seen[$s['id']]))throw new \RuntimeException('Aynı kaynak sonucu bütçede iki kez kullanılmış.');$seen[$s['id']]=true;
     if($metric==='bias')throw new \RuntimeException('İşaretli bias standart belirsizlik değildir.');
     if(isset($s['distribution'])){$row['distribution']=$s['distribution'];$row['type']=$s['type'];if(isset($s['coverage_factor']))$row['coverage_factor']=$s['coverage_factor'];}
     else{if(!in_array($row['distribution']??'',['standard','type_a_mean'],true))throw new \RuntimeException('Aktarılan SD için standart veya Tip A ortalama dağılımı seçin.');if($row['distribution']==='type_a_mean'){if($metric!=='sd'||empty($s['n']))throw new \RuntimeException('Ortalama belirsizliği için tekrar SD ve n gerekli.');$row['n']=$s['n'];}if($metric==='u_bias'&&$row['distribution']!=='standard')throw new \RuntimeException('Bias tahmin belirsizliği zaten standart belirsizliktir.');}
     $row['value']=$s['value'];if(isset($s['df']))$row['df']=$s['df'];elseif(in_array($metric,['sd_intermediate','sd','pooled_sd','u_bias','u_calibration'],true)&&!isset($row['df']))$row['df']=null;$job['sources'][]=$s;unset($row['source_id']);
    }unset($row);
   }
   if($key==='nordtest'){
    foreach(['source_rw'=>'u_rw','source_bias'=>'u_bias'] as $field=>$target){if(empty($e[$field]))continue;if(isset($job['step']['constants'][$target]))throw new \RuntimeException('Sabit profil değerine kaynak atanamaz.');$s=$get($e[$field]);if($field==='source_rw'&&$s['metric']!=='sd_intermediate')throw new \RuntimeException('Nordtest u_rw için uygun ara kesinlik SD seçin.');if($field==='source_bias'&&$s['metric']!=='u_bias')throw new \RuntimeException('Bias kaynağı uygun değil.');if($field==='source_bias'){// One reference model: combine observed bias with uncertainty of its estimate. Not a full multi-CRM evaluation.
      $bias=null;foreach($sources as $candidate)if($candidate['metric']==='bias'&&$candidate['observation_id']===$s['observation_id']&&$candidate['scope']===$s['scope']&&str_replace(':u_bias','',$s['id'])===str_replace(':bias','',$candidate['id'])){$bias=$candidate;break;}if(!$bias)throw new \RuntimeException('Bias kaynağında sapma bulunamadı.');$job['input'][$target]=hypot($bias['value'],$s['value']);$job['sources'][]=$bias;
     }else $job['input'][$target]=$s['value'];$job['sources'][]=$s;}
   }
  }catch(\Throwable $e){$job['error']=$e->getMessage();}return $job;
 }
}
