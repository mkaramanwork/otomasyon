<?php
require __DIR__.'/revision173_test.php';
require_once __DIR__.'/../../app/Services/Vms/UncertaintySources.php';
use App\Services\Vms\{UncertaintySources as S,UncertaintyInputs as I};
$groups=[];foreach([5.385164807134504,1.4142135623730951,1.618347187425374] as $i=>$sd){$id=(string)($i+1);$groups[]=['algorithm'=>'repeatability','metric'=>'sd','profile_id'=>1,'step_index'=>0,'observation_id'=>2,'test_id'=>3,'revision'=>2,'expected_people'=>['1','2','3'],'scope'=>$id,'person_name'=>$id,'n'=>7,'df'=>6,'value'=>$sd];}
$p=S::pooledRepeatSources($groups);$s=reset($p);ok(count($p)===1&&abs($s['value']-3.3475885658708426)<1e-12&&$s['df']===18&&$s['n']===21,'Pooled all three groups');
$g=$groups;$g[0]['n']=4;$g[0]['df']=3;$p2=S::pooledRepeatSources($g);$s2=reset($p2);ok(abs($s2['value']-sqrt((3*$groups[0]['value']**2+6*$groups[1]['value']**2+6*$groups[2]['value']**2)/15))<1e-12,'Unequal group sizes');
$g=$groups;array_pop($g);ok(S::pooledRepeatSources($g)===[],'Incomplete groups excluded');$g=$groups;$g[0]['criteria_failed']=true;ok(S::pooledRepeatSources($g)===[],'Failed criterion excluded');
$j=['algorithm'=>'uncertainty_budget','profile'=>['id'=>1],'step_index'=>0,'scope'=>'all','input'=>['components'=>[['name'=>'Repeat','source_kind'=>'repeat','source_id'=>$s['id'],'type'=>'A','distribution'=>'standard','sensitivity'=>1]]]];$r=I::resolve($j,$p,[]);ok(empty($r['error'])&&$r['input']['components'][0]['df']===18,'Pooled source resolves');
$p['ip']=['id'=>'ip','metric'=>'sd_intermediate','value'=>1.4];$j['input']['components'][]=['name'=>'IP','source_kind'=>'ip','source_id'=>'ip','type'=>'A','distribution'=>'standard','sensitivity'=>1];ok(empty(I::resolve($j,$p,[])['error'])&&count(I::resolve($j,$p,[])['input']['components'])===1,'Overlapping precision excluded');
