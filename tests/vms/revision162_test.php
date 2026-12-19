<?php
require __DIR__.'/revision160_test.php';
use App\Services\Vms\{ExperimentPlan as P,GuideChecks};
$e=new \App\Services\Vms\NativeEngine;
$days=array_map(fn($i)=>sprintf('2026-12-%02d',$i),range(12,18));
$g=[11=>[228,230,232,230,228,232,230],22=>[230,232,234,232,230,234,232]];$dt=[11=>$days,22=>$days];
$p=['people'=>$people,'profiles'=>[profile160('intermediate_crossed',1,7),profile160('pooled_sd',2,2),profile160('grubbs',3,3),profile160('f_variance',4,2)],'grouping'=>'session'];
$j=P::jobs($p,$g,[],$catalog,$dt);check160(!$j[0]['error'],'Daily single measurement crossed input accepted');check160($j[1]['error']!==null,'No fabricated within-session pooled SD');
$m=$e->calculate('intermediate_crossed',$j[0]['input'])['metrics'];check160($m['unreplicated']&&$m['sd_repeatability']===null&&$m['df_within']===0,'No fake pure repeatability');check160(close160($m['variance_person'],2)&&close160($m['variance_day'],8/3)&&close160($m['sd_intermediate'],sqrt(14/3)),'Unreplicated additive known variance reference');
$p['algorithm_grouping']=['grubbs'=>'person','f_variance'=>'person','pooled_sd'=>'person'];$p['group_reason']='Pilot comparison: between-day spread retained';$j=P::jobs($p,$g,[],$catalog,$dt);check160(count($j)===5&&count(array_filter($j,fn($x)=>$x['error']))===0,'Independent algorithm grouping');check160(close160($e->calculate('pooled_sd',$j[1]['input'])['metrics']['pooled_sd'],sqrt(8/3)),'Person grouped pooled SD includes day effect');check160(count(GuideChecks::inspect($j[1],null,null))>0,'Merged day warning');
unset($p['group_reason']);$j=P::jobs($p,$g,[],$catalog,$dt);check160($j[1]['error']!==null,'No implicit person merge');
$bad=$dt;$bad[22][6]='2026-12-19';check160(P::jobs($p,$g,[],$catalog,$bad)[0]['error']!==null,'Unbalanced daily design rejected');
$nonadd=['groups'=>[[[1],[2],[3]],[[2],[4],[4]]]];$m2=$e->calculate('intermediate_crossed',$nonadd)['metrics'];check160(close160($m2['variance_residual_combined'],1/6)&&close160($m2['variance_person'],5/6)&&close160($m2['variance_day'],1)&&close160($m2['sd_intermediate'],sqrt(2)),'Nonadditive residual reference');
echo "V1.6.2 checks complete\n";
$single=[11=>array_fill(0,7,'2026-12-12'),22=>array_fill(0,7,'2026-12-12')];$p=['people'=>$people,'profiles'=>[profile160('repeatability',1,7),profile160('pooled_sd',2,7),profile160('f_variance',3,7),profile160('intermediate_precision',4,7)]];$j=P::jobs($p,$g,[],$catalog,$single);check160(count($j)===5&&count(array_filter($j,fn($x)=>$x['error']))===0,'Legacy single-day mapping');check160(close160($e->calculate('repeatability',$j[0]['input'])['metrics']['sd'],sqrt(8/3))&&close160($e->calculate('f_variance',$j[3]['input'])['metrics']['statistic'],1),'Legacy single-day numerical outputs');
