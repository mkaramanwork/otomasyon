<?php
require __DIR__.'/revision171_test.php';
use App\Services\Vms\{UncertaintyInputs as I,NativeEngine as E};
$s=['ip'=>['id'=>'ip','metric'=>'sd_intermediate','value'=>1.4364860122855576],'rep'=>['id'=>'rep','metric'=>'sd','value'=>1.618347187425374,'n'=>7,'df'=>6]];
$j=['algorithm'=>'uncertainty_budget','profile'=>['id'=>1],'step_index'=>0,'scope'=>'all','input'=>['k'=>2,'components'=>[['name'=>'IP','source_kind'=>'ip','source_id'=>'ip','type'=>'A','distribution'=>'standard','sensitivity'=>1],['name'=>'Repeat','source_kind'=>'repeat','source_id'=>'rep','type'=>'A','distribution'=>'standard','sensitivity'=>1]]]];
ok(empty(I::resolve($j,$s,[])['error'])&&count(I::resolve($j,$s,[])['input']['components'])===1,'Overlapping precision excluded');
array_pop($j['input']['components']);$r=I::resolve($j,$s,[]);ok(empty($r['error'])&&$r['input']['components'][0]['value']===$s['ip']['value'],'Single precision source resolved');
$m=(new E)->calculate('uncertainty_budget',$r['input'])['metrics'];ok(abs($m['U']-2*$s['ip']['value'])<1e-12,'Single precision expanded uncertainty');
$t=I::normaliseTemplate(json_encode([['name'=>'Curve','source_kind'=>'calibration_curve','type'=>'A','distribution'=>'standard','value'=>.15,'df'=>8]]));ok($t[0]['source_kind']==='calibration_curve'&&$t[0]['df']===8.0,'Instrumental curve manual standard uncertainty template');
