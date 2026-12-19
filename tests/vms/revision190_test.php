<?php
require_once __DIR__.'/../../app/Services/Vms/ExperimentPlan.php';
require_once __DIR__.'/../../app/Services/Vms/ReportData.php';
require_once __DIR__.'/../../app/Services/Vms/ReportQdms.php';
require_once __DIR__.'/../../app/Services/Vms/ReportRender.php';
require_once __DIR__.'/../../app/Services/Vms/ReportExport.php';
use App\Services\Vms\{ReportData,ReportQdms,ReportRender,ReportExport};
function config($key,$default=null){return $default;}
function check($value,$label){if(!$value)throw new RuntimeException($label);echo "PASS $label\n";}
$s=['study_id'=>7,'title'=>'ASTM D92 — Deneme','type_label'=>'Verifikasyon','method'=>['code'=>'D92','name'=>'Parlama noktası','revision'=>2],'details'=>['matrix'=>'Madeni yağ','snapshots'=>['members'=>[['name'=>'Analist 1']]]],'entries'=>[['key'=>'uncertainty','label'=>'Ölçüm belirsizliği','component'=>null,'current'=>true,'plan_revision'=>1,'observation_revision'=>2,'plan'=>['people'=>[['id'=>1,'name'=>'Analist 1']]],'data'=>['grid'=>[1=>[210,212]],'dates'=>[1=>['2026-12-13','2026-12-13']],'results'=>[['profile'=>'GUM','profile_revision'=>2,'scope'=>'all','algorithm'=>'uncertainty_budget','output'=>['metrics'=>['uc'=>3.642779333,'U'=>7.285558666,'k'=>2,'components'=>[['name'=>'Ara kesinlik','standard_uncertainty'=>1.436486012,'sensitivity'=>1,'df'=>null],['name'=>'Tekrarlanabilirlik','standard_uncertainty'=>3.347588566,'sensitivity'=>1,'df'=>18]]],'measurement_result'=>['value'=>219.8095238],'criteria'=>[['rule'=>['metric'=>'U','op'=>'<=','limit'=>8],'value'=>7.285558666,'passed'=>true]]]]]]],['key'=>'calibration_curve','label'=>'Kalibrasyon','current'=>true,'plan_revision'=>1,'observation_revision'=>1,'plan'=>['people'=>[['id'=>1,'name'=>'Analist 1']]],'data'=>['results'=>[['profile'=>'OLS','algorithm'=>'calibration_curve','scope'=>'1','output'=>['metrics'=>['calibration_x'=>[0,1,2],'calibration_y'=>[1,3.1,5],'fitted'=>[1.03,3.03,5.03],'residuals'=>[-.03,.07,-.03],'r_squared'=>.999,'slope'=>2,'intercept'=>1.03],'criteria'=>[]]]]]]],'evidence'=>[]];
$d=['code'=>'ANKA-7','revision'=>1,'organization'=>'ALKİM','sections'=>array_keys(ReportData::SECTIONS),'decision'=>'suitable','conclusion'=>'Yalnızca sentetik test','qdms'=>['doc_no'=>'F-01','revision'=>2],'template_text'=>'Metot: {{method}} / Sonuç: ${result.uncertainty.0.U}','mapping'=>['method'=>'method.code']];
check(ReportData::tokens($d['template_text'])===['method','result.uncertainty.0.U'],'QDMS placeholder parsing');
check(str_contains(ReportData::fill($d['template_text'],$d['mapping'],ReportData::fields($s,$d)),'D92 / Sonuç: 7.285558666'),'QDMS field mapping');
check(ReportData::hash(['b'=>2,'a'=>1])===ReportData::hash(['a'=>1,'b'=>2]),'Canonical snapshot hash');
check(ReportData::hash($s)!==ReportData::hash(array_replace($s,['title'=>'Changed'])),'Changed snapshot hash');
check(count(ReportData::assess($s)['missing'])===0,'Complete saved results');
check(count(ReportData::assess($s)['unknown'])===1,'No criterion distinguished from pass');
$bad=$s;$bad['entries'][0]['data']['results'][0]['output']['criteria'][0]['passed']=false;check(count(ReportData::assess($bad)['failed'])===1,'Failed acceptance retained');
$bad['entries'][1]['current']=false;check(count(ReportData::assess($bad)['missing'])===1,'Stale observation detected');
check(count(ReportData::sections(['raw']))===4,'Mandatory report sections retained');
check(str_contains(ReportQdms::text(['content'=>['body'=>[['text'=>'Metot {{method}}']]]]),'{{method}}'),'Read-only QDMS text extraction');
$b=ReportRender::blocks($s,$d,[]);check(count(array_filter($b,fn($x)=>$x['kind']==='chart'))===2,'Automatic budget and calibration charts');
$sh=ReportRender::sheets($s,$b);check(count($sh['Ham veri'])===3&&count($sh['Kalibrasyon'])===4,'Raw and calibration data exported');
$dir=$argv[1]??sys_get_temp_dir();file_put_contents($dir.'/anka-report-test.xlsx',ReportExport::xlsx($sh));file_put_contents($dir.'/anka-report-test.docx',ReportExport::docx($b,$d,'Taslak'));check(substr(ReportExport::chart(['chart'=>'bar','x'=>[1,2],'y'=>[20,80],'percent'=>true]),0,8)==="\x89PNG\r\n\x1a\n",'PNG chart without GD');
