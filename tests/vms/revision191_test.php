<?php
require __DIR__.'/revision190_test.php';
use App\Services\Vms\{ReportData,ReportRender};
$plan=['profiles'=>[['id'=>1]],'repeats'=>7,'people'=>[['id'=>1]],'layout'=>['data'],'sizes'=>['data'=>100]];
$data=['plan_revision'=>2,'plan'=>$plan];
$layout=$plan;$layout['layout']=[];$layout['sizes']=['data'=>50];$layout['heights']=['data'=>200];
check(ReportData::observationCurrent($data,$layout,3),'Layout-only revision retains saved observation');
$layout['repeats']=8;check(!ReportData::observationCurrent($data,$layout,3),'Technical revision requires fresh observation');
check(!ReportData::observationCurrent(['plan_revision'=>2],$plan,3),'No snapshot cannot prove technical equivalence');
check(count(ReportData::KINDS)===4&&isset(ReportData::KINDS['combined']),'Fourth combined report type');
check(count(ReportData::assess(ReportData::assessScope($s,'combined'))['missing'])===0,'Combined report retains both experiment sections');
$only=$s;$only['entries']=[$s['entries'][1]];check(count(ReportData::assess(ReportData::assessScope($only,'combined'))['missing'])===1,'Combined requires uncertainty');
$extra=$s;$extra['entries'][]=['key'=>'grubbs','label'=>'Grubbs','current'=>false,'test_id'=>null,'plan'=>[],'data'=>[]];check(count(ReportData::assess($extra)['missing'])===0,'Unplanned test not counted as failed calculation');
$extra['entries'][2]['test_id']=99;check(count(ReportData::assess($extra)['missing'])===1,'Planned unsaved test counted');
$extra=$s;$extra['details']['snapshots']['equipment']=[['name'=>'Cihaz','code'=>'LAB-002','metadata'=>['serial_no'=>'1234','resolution'=>'0.01','coverage_factor'=>2]]];$extra['details']['snapshots']['members'][0]['roles']=['analyst'];
$blocks=ReportRender::blocks($extra,$d,[]);$text=json_encode($blocks,JSON_UNESCAPED_UNICODE);check(str_contains($text,'Seri numarası')&&str_contains($text,'Analist')&&!str_contains($text,'serial_no'),'Readable metadata and translated roles');
