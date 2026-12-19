<?php
$root=dirname(__DIR__,2);
foreach(['ExperimentPlan','NativeEngine','UncertaintyInputs','GuideChecks'] as $f)require $root.'/app/Services/Vms/'.$f.'.php';
use App\Services\Vms\{ExperimentPlan as P,NativeEngine as E,UncertaintyInputs as I};
$cat=json_decode(file_get_contents($root.'/config/vms_algorithms.json'),true);$engine=new E;
function ok($b,$name){if(!$b)throw new RuntimeException('FAIL '.$name);echo 'OK '.$name.PHP_EOL;}
function near($a,$b){return abs($a-$b)<1e-10;}
$template=I::normaliseTemplate(json_encode([['name'=>'CRM','type'=>'B','distribution'=>'expanded','value'=>0.4,'coverage_factor'=>2,'sensitivity'=>1],['name'=>'Kesinlik','type'=>'A','distribution'=>'standard','sensitivity'=>1]]));
ok(count($template)===2&&!isset($template[1]['value']),'Reusable budget with blank value');
$profile=['id'=>1,'name'=>'GUM','algorithm'=>'uncertainty_budget','details'=>['steps'=>[['algorithm'=>'uncertainty_budget','scope'=>'shared','minimum'=>2,'constants'=>['k'=>2],'budget_template'=>$template]]]];
$plan=['people'=>[['id'=>1,'name'=>'A'],['id'=>2,'name'=>'B']],'profiles'=>[$profile]];
ok(!P::needsMeasurements($plan,$cat),'Budget only does not need raw measurement grid');
$rows=$template;$rows[1]['source_id']='10:0:sd_intermediate';$rows[1]['value']=999;
$src=['10:0:sd_intermediate'=>['id'=>'10:0:sd_intermediate','value'=>0.3,'metric'=>'sd_intermediate','label'=>'IP','observation_id'=>10,'scope'=>'all','criteria_failed'=>false]];
$extras=['1_0_all'=>['components'=>json_encode($rows)]];$job=P::jobs($plan,[],$extras,$cat)[0];$job=I::resolve($job,$src,$extras);
ok(!$job['error']&&$job['input']['components'][1]['value']===0.3&&count($job['sources'])===1,'Source resolves on server, not client value');
$m=$engine->calculate('uncertainty_budget',$job['input'])['metrics'];ok(near($m['uc'],hypot(.2,.3))&&near($m['U'],2*hypot(.2,.3)),'GUM exact uc and U');
ok(count($m['components'])===2,'Budget output component details');
$bad=I::resolve(P::jobs($plan,[],$extras,$cat)[0],[],$extras);ok((bool)$bad['error'],'Stale or cross-component source rejected');
$src['10:0:sd_intermediate']['criteria_failed']=true;$bad=I::resolve(P::jobs($plan,[],$extras,$cat)[0],$src,$extras);ok((bool)$bad['error'],'Failed source criterion rejected');$src['10:0:sd_intermediate']['criteria_failed']=false;
$plan['profiles'][0]['details']['steps']=[['algorithm'=>'nordtest','scope'=>'shared','minimum'=>2,'constants'=>['k'=>2]]];
$extras=['1_0_all'=>['source_rw'=>'10:0:sd_intermediate','u_bias'=>'0,4']];$j=I::resolve(P::jobs($plan,[],$extras,$cat)[0],$src,$extras);ok(!$j['error']&&near($j['input']['u_rw'],.3),'Nordtest saved precision transfer');$m=$engine->calculate('nordtest',$j['input'])['metrics'];ok(near($m['uc'],.5)&&near($m['U'],1),'Nordtest manual bias combination');
$src['11:1:bias']=['id'=>'11:1:bias','metric'=>'bias','value'=>-.4,'scope'=>'1','observation_id'=>11,'label'=>'bias'];$src['11:1:u_bias']=['id'=>'11:1:u_bias','metric'=>'u_bias','value'=>.3,'scope'=>'1','observation_id'=>11,'label'=>'bias u'];
$extras['1_0_all']['source_bias']='11:1:u_bias';$j=I::resolve(P::jobs($plan,[],$extras,$cat)[0],$src,$extras);ok(!$j['error']&&near($j['input']['u_bias'],.5)&&count($j['sources'])===3,'Explicit single-reference bias model and trace');
$m=$engine->calculate('uncertainty_budget',['components'=>[['name'=>'A','distribution'=>'type_a_mean','value'=>.6,'n'=>9,'sensitivity'=>1],['name'=>'B','distribution'=>'rectangular','value'=>.3,'sensitivity'=>1],['name'=>'res','distribution'=>'resolution','value'=>.1,'sensitivity'=>1]],'k'=>2])['metrics'];ok(near($m['uc'],sqrt(.04+.03+.01/12))&&$m['df_effective']>8,'Tip A, B, resolution and effective df');
$plan['profiles'][]=['id'=>3,'name'=>'Grubbs','algorithm'=>'grubbs','details'=>['steps'=>[['algorithm'=>'grubbs','minimum'=>3,'alpha'=>.05]]]];ok(P::needsMeasurements($plan,$cat),'Extra statistical tests retain data grid');
ok(P::performanceKeys(['characteristics'=>['uncertainty'],'component_mode'=>'multi','components'=>[['id'=>'a'],['id'=>'b']]])===['uncertainty@a','uncertainty@b'],'Independent multi-component keys');
