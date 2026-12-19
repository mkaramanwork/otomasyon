<?php
require __DIR__.'/revision175_test.php';
$engine=new \App\Services\Vms\NativeEngine();
function near176($a,$b){return abs($a-$b)<1e-10;}
$p['ip']['value']=1.4364860122855576;
$j['input']['components'][0]['included']=true;$j['input']['components'][1]['included']=true;
$j['input']['k']=2;
$r=I175($j,$p);ok(empty($r['error']),'Two selected precision sources resolve');
$m=$engine->calculate('uncertainty_budget',$r['input'])['metrics'];ok(near176($m['U'],2*$p['ip']['value']),'IP expanded uncertainty');
$j['input']['components'][1]['included']='0';$r=I175($j,$p);$m=$engine->calculate('uncertainty_budget',$r['input'])['metrics'];ok(near176($m['U'],2*3.3475885658708426),'Repeat expanded uncertainty');
$j['input']['components'][1]['included']=true;$j['input']['components'][]=['name'=>'Calibration','type'=>'B','distribution'=>'expanded','value'=>0.8,'coverage_factor'=>2,'sensitivity'=>1];$r=I175($j,$p);$m=$engine->calculate('uncertainty_budget',$r['input'])['metrics'];ok(near176($m['U'],2*hypot($p['ip']['value'],0.4)),'IP plus calibration');
