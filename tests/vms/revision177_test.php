<?php
require __DIR__.'/revision176_test.php';
$j['input']['components'][0]['included']=true;
$j['input']['components'][1]['included']=true;
$j['input']['components'][0]['value']=999;
$r=I175($j,$p);
$x=$r['excluded_components'][0];
ok(empty($r['error'])&&count($r['excluded_components'])===1,'Excluded row retained');
ok(near176($x['value'],3.3475885658708426)&&near176($x['standard_uncertainty'],3.3475885658708426)&&$x['df']===18,'Excluded row uses server source, not browser value');
$m=$engine->calculate('uncertainty_budget',$r['input'])['metrics'];
ok(near176($m['U'],2*hypot($p['ip']['value'],.4)),'Excluded row does not change total');
$j['input']['components'][1]['included']=false;$r=I175($j,$p);$x=$r['excluded_components'][0];ok(near176($x['value'],$p['ip']['value']),'Manually excluded row visible');
