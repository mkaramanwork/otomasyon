<?php
namespace App\Services\Vms;
/** Method prerequisites and configured limits, not an accreditation verdict. */
final class GuideChecks {
 public static function inspect(array $job, ?array $out, ?string $error): array {
  $w=[]; $add=function(string $code,string $message,string $level='warning')use(&$w){$w[]=['code'=>$code,'level'=>$level,'message'=>$message];};
  $key=$job['algorithm']; $m=$out['metrics']??[]; $input=$job['input']??[];
  $rules=$job['step']['criteria']??[];
  foreach($out['criteria']??[] as $c){if(($c['passed']??null)===false)$add('limit_failed','Tanımlı kabul kriteri sağlanmadı: '.($c['rule']['metric']??'sonuç').'.');elseif(($c['passed']??null)===null)$add('limit_unknown','Tanımlı kabul kriteri değerlendirilemedi: '.($c['rule']['metric']??'sonuç').'.');}
  if(($m['suspected']??false)||($m['suspected_count']??0)>0){$msg=match($key){'cochran'=>'Cochran: en yüksek grup varyansı kritik sınırı aştı.','grubbs'=>'Grubbs: şüpheli ölçüm'.(isset($m['original_repeat'])?' (tekrar '.$m['original_repeat'].')':'').(isset($m['suspect_value'])?': '.$m['suspect_value']:'').'.','generalized_esd'=>'ESD: '.($m['suspected_count']??''). ' şüpheli ölçüm.',default=>'İstatistiksel test şüpheli sonuç belirledi.'};$add('outlier',$msg);}
  if(in_array($key,['f_variance','t_ind','t_welch','t_one','t_paired','anova'],true)&&($m['reject_h0']??false))$add('hypothesis','Sıfır hipotezi reddedildi. Etki ve metot kriterleri ayrıca değerlendirilmelidir.');
  if(in_array($key,['shapiro','dagostino','jarque_bera'],true)&&is_numeric($m['p_value']??null)&&$m['p_value']<($input['alpha']??.05))$add('normality','Normal dağılım hipotezi reddedildi. Bu verileri kullanan parametrik testlerin uygunluğunu inceleyin.');
  if(in_array($key,['linearity','calibration_curve'],true)&&is_numeric($m['lack_of_fit_p']??null)&&$m['lack_of_fit_p']<($input['alpha']??.05))$add('lack_of_fit','Doğrusal modele uyumsuzluk testi anlamlı; modelin uygunluğunu inceleyin.');
  if($key==='repeatability'&&isset($m['sd'])&&(float)$m['sd']===0.0)$add('zero_sd','Standart sapma sıfır. Ölçüm çözünürlüğünü, tekrar koşullarını ve veri girişini kontrol edin.');
  if($key==='intermediate_crossed'&&!empty($m['negative_components']))$add('variance_truncated','Negatif tahmini varyans bileşenleri sıfıra sınırlandırıldı: '.implode(', ',$m['negative_components']).'.');
  if(!empty($m['unreplicated']))$add('unreplicated','Günlük tek ölçüm: etkileşim ve saf tekrar hatası ayrı tahmin edilemez. F testleri etkileşimin ihmal edilebilir olduğu varsayımına bağlıdır. Ara kesinlik tahmini rastgele personel/gün modeli içindir.');
  $days=[];$dateValues=$job['dates']??[];array_walk_recursive($dateValues,function($v)use(&$days){if($v)$days[]=$v;});
  if(count(array_unique($days))>1&&($job['grouping']??null)==='person'&&in_array($key,['repeatability','pooled_sd','grubbs','cochran','f_variance','t_ind','t_welch','anova','intermediate_precision'],true))$add('combined_days','Personel bazlı gruplama gün etkisini içerebilir; sonuç saf tekrarlanabilirlik değildir. Bağımsızlık ve karşılaştırılabilirlik varsayımlarını kontrol edin.');
  if($key==='calibration_curve'&&($m['outside_range']??false))$add('outside_range','Numune tahmini kalibrasyon aralığı dışında.');
  if($job['precision_overlap']??false)$add('precision_overlap','Seçilen kesinlik katkıları birlikte hesaplandı; bağımsızlık ve mükerrer etki teknik onaydan önce değerlendirilmelidir.');
  return $w;
 }
}
