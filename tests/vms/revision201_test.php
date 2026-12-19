<?php
require __DIR__.'/revision200_test.php';
foreach(['SpcTracking','SpcChart','SpcReport','ReportData','ReportQdmsLayout'] as $class)require_once __DIR__.'/../../app/Services/Vms/'.$class.'.php';
use App\Services\Vms\{SpcTracking,SpcChart,SpcReport,ReportQdmsLayout};
$point=fn($id,$z)=>(object)['id'=>$id,'value'=>100+$z*$s,'person'=>'Pilot','measured_at'=>'2026-12-13 09:00:00','evaluation'=>json_encode($eval($z)),'review'=>null];
$seq=[$point(1,2.1),$point(2,2.2)];$results=iterator_to_array(SpcTracking::evaluate($b,$seq,null,null));
ok($results[0][1]['spc']==='warning','first routine measurement independent of baseline');ok($results[1][1]['spc']==='ooc','second routine point triggers 2_2s');
$results=iterator_to_array(SpcTracking::evaluate($b,[$seq[1]],null,null));ok($results[0][1]['spc']==='warning','excluding first point clears sequential alarm');
$results=iterator_to_array(SpcTracking::evaluate($b,[$point(1,0),$seq[1]],null,null));ok($results[1][1]['spc']==='warning','corrected result recalculates subsequent alarm');
ok(near($b['mean'],100)&&near($b['s'],$s),'tracking does not change limits');
$empty=SpcChart::render($b,[],[],null,null,'C');ok(substr_count($empty,'<circle')===0,'empty chart has no baseline points');
$one=SpcChart::render($b,[],[['value'=>105,'evaluation'=>$eval(2.2)]],null,null,'C');ok(substr_count($one,'<circle')===1,'one new result produces one point');ok(str_contains($one,'Takip 1')&&!str_contains($one,'Başlangıç 1'),'routine-only graph labels');
$c=(object)['id'=>1,'title'=>'Pilot','method'=>'D92','sample'=>'Lot X','unit'=>'C','lsl'=>null,'usl'=>null];$fields=SpcReport::fields($c,$b,$seq);ok($fields['count']===2&&$fields['sample']==='Lot X'&&$fields['mean']===100.0,'SPC report uses card metadata and active measurements');
$blocks=SpcReport::blocks($c,$b,$seq);ok(count($blocks[3]['rows'])===2&&$blocks[2]['kind']==='spc_chart','report data and chart');
$source=['title'=>'FR-01','version_id'=>1,'content'=>['blocks'=>[['id'=>'a','type'=>'heading','text'=>'FORM'],['id'=>'b','type'=>'field','key'=>'numune','label'=>'Numune']]]];$before=$source;$d=['output_mode'=>'qdms','qdms_native'=>true,'mapping'=>['numune'=>'sample'],'qdms_extras'=>[['kind'=>'all','after'=>250,'section'=>'']]];$out=ReportQdmsLayout::compose($source,$d,$fields,$blocks);ok($out[0]['title']==='FORM'&&$out[1]['text']==='Lot X','QDMS mapping and source heading');ok(count($out)===6&&$out[4]['kind']==='spc_chart','SPC inserted into QDMS body');ok($before===$source,'QDMS source unchanged');
