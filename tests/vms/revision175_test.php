<?php
require __DIR__.'/revision174_test.php';
$r=I175($j,$p);ok(empty($r['error'])&&count($r['excluded_components'])===1&&$r['input']['components'][0]['value']===1.4,'Both precision rows retained, IP budget calculated');
$j['input']['components'][1]['included']=false;$r=I175($j,$p);ok(empty($r['error'])&&abs($r['input']['components'][0]['value']-3.3475885658708426)<1e-12,'Repeat budget calculated with IP excluded');
$j['input']['components'][0]['included']=false;ok(!empty(I175($j,$p)['error']),'Empty active budget rejected');
function I175($j,$p){return \App\Services\Vms\UncertaintyInputs::resolve($j,$p,[]);}
