<?php
$root=dirname(__DIR__,2);
foreach(['ExperimentPlan','NativeEngine','UncertaintyInputs','UncertaintySources'] as $f)require $root.'/app/Services/Vms/'.$f.'.php';
use App\Services\Vms\{UncertaintyInputs as I,UncertaintySources as S,NativeEngine as E};
function ok($x,$msg){if(!$x)throw new RuntimeException($msg);echo "OK $msg\n";}
$details=['snapshots'=>['parameter'=>[['metadata'=>['unit'=>'C']]],'equipment'=>[['id'=>4,'name'=>'Device','metadata'=>['unit'=>'C','resolution'=>1,'certificate'=>'CERT','uncertainty'=>.8,'coverage_factor'=>2]],['id'=>5,'name'=>'Wrong unit','metadata'=>['unit'=>'mg','resolution'=>1]]],'reference_material'=>[['id'=>6,'name'=>'CRM','metadata'=>['unit'=>'C','certificate'=>'CRM1','uncertainty'=>.6,'coverage_factor'=>2]]]]];
$s=S::definitionSources($details,'uncertainty');ok(count($s)===3,'Only compatible, documented library sources');
ok($s['definition:4:calibration']['coverage_factor']===2.0,'Certificate factor retained');
$t=I::normaliseTemplate(json_encode([['name'=>'Device','source_kind'=>'calibration','type'=>'B','distribution'=>'expanded']]));ok($t[0]['source_kind']==='calibration'&&!isset($t[0]['value']),'Reusable source kind without invented value');
$j=['algorithm'=>'uncertainty_budget','profile'=>['id'=>1],'step_index'=>0,'scope'=>'all','input'=>['k'=>2,'components'=>[['name'=>'Device','source_kind'=>'calibration','source_id'=>'definition:4:calibration','value'=>999,'distribution'=>'standard','sensitivity'=>1],['name'=>'Resolution','source_kind'=>'resolution','source_id'=>'definition:4:resolution','value'=>999,'distribution'=>'standard','sensitivity'=>1]]]];
$r=I::resolve($j,$s,[]);ok(empty($r['error'])&&$r['input']['components'][0]['value']===.8&&$r['input']['components'][0]['distribution']==='expanded','Server resolves value and distribution');
$m=(new E)->calculate('uncertainty_budget',$r['input'])['metrics'];ok(abs($m['U']-2*sqrt(.16+1/12))<1e-10,'Library GUM calculation');
$dup=$j;$dup['input']['components'][]=$dup['input']['components'][0];ok(!empty(I::resolve($dup,$s,[])['error']),'Exact duplicate source blocked');
$wrong=$j;$wrong['input']['components'][0]['source_kind']='crm';ok(!empty(I::resolve($wrong,$s,[])['error']),'Incompatible source type blocked');
$s['sd']=['id'=>'sd','metric'=>'sd','value'=>.6,'n'=>9,'df'=>8];$mean=$j;$mean['input']['components']=[['name'=>'Mean','source_kind'=>'mean','source_id'=>'sd','distribution'=>'type_a_mean','n'=>99,'sensitivity'=>1]];$r=I::resolve($mean,$s,[]);ok(empty($r['error'])&&$r['input']['components'][0]['n']===9,'Recorded repeat count used');
