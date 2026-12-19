<?php
require __DIR__.'/revision191_test.php';
use App\Services\Vms\{ReportDesign,ReportData,ReportRender,ReportExport};
$layout=ReportDesign::clean(['title'=>'Yeni rapor','orientation'=>'landscape','margin'=>15,'decimals'=>4,'sections'=>['uncertainty'=>['title'=>'Belirsizlik özeti','width'=>80,'color'=>'#123456','size'=>20,'note'=>'Teknik açıklama','page_break'=>1]]]);
check($layout['sections']['uncertainty']['width']===80 && $layout['orientation']==='landscape','Custom section and page settings');
check(ReportDesign::clean(['sections'=>['raw'=>['color'=>'red;display:none','width'=>400]]])['sections']['raw']['color']==='#24364b','Untrusted CSS rejected');
$custom=$d;$custom['layout']=$layout;$custom['sections']=['uncertainty','raw','calibration'];$b=ReportRender::blocks($s,$custom,[]);
check(count(array_filter($b,fn($x)=>$x['kind']==='heading'&&$x['title']==='Belirsizlik özeti'))===1,'Custom heading in generated blocks');
check(count(array_filter($b,fn($x)=>($x['text']??'')==='Teknik açıklama'))===1,'Custom section note');
check(ReportDesign::display(1.436486012,4)==='1,4365','Display rounding without source mutation');
$raw=$s;$raw['entries'][0]['data']['grid'][1][]='';$raw['entries'][0]['data']['grid'][1][]=null;check(count(ReportRender::raw($raw))===2,'Blank measurements omitted');
$raw['entries'][0]['current']=false;$raw['entries'][0]['observation_id']=5;check(str_contains(ReportRender::raw($raw)[0][0],'önceki kayıt'),'Historical raw data explicitly identified');
check(count(ReportRender::flatten('[{"name":"CRM","value":0.4}]'))===2,'JSON extras decoded to fields');
$chart=['kind'=>'chart','title'=>'SD','chart'=>'bar','x'=>[1,2],'y'=>[2,3],'section'=>'repeatability'];$dedup=ReportDesign::apply([$chart,$chart],[]);check(count(array_filter($dedup,fn($b)=>$b['kind']==='chart'))===1,'Repeated charts omitted');
check(str_contains(ReportExport::docx($b,$custom,'Taslak'),'Belirsizlik özeti'),'Custom heading exported to Word');
$pair=$s;$pair['entries'][1]['plan']['people']=[['id'=>1],['id'=>2],['id'=>3]];$pair['entries'][1]['data']['results'][]=['algorithm'=>'f_variance','error'=>'Bu test tam olarak iki personel grubu gerektirir.'];$a=ReportData::assess($pair);check(count($a['missing'])===0&&str_contains(implode(' ',$a['unknown']),'uygulanabilir değil'),'Two-group mismatch requires applicability review');
$pair['entries'][1]['data']['results'][1]['error']='Unexpected calculation error';check(count(ReportData::assess($pair)['missing'])===1,'Real calculation errors retained');
file_put_contents(sys_get_temp_dir().'/anka192-custom.docx',ReportExport::docx($b,$custom,'Taslak'));
