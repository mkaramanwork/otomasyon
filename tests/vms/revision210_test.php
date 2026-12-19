<?php
require __DIR__.'/../../app/Services/Vms/TraceAssessment.php';
use App\Services\Vms\TraceAssessment;
$a=['missing'=>[],'failed'=>[],'unknown'=>[]];$good=['status'=>'approved','current'=>true,'decision'=>'suitable','kind'=>'method'];
$test=function($pass,$name){if(!$pass)throw new RuntimeException($name);echo "PASS $name\n";};
$test(TraceAssessment::evaluate($a,false,[$good],0)['status']==='monitor','current suitable method report');
$test(TraceAssessment::evaluate($a,true,[$good],0)['status']==='review','method revision changed');
$test(TraceAssessment::evaluate($a,false,[$good],1)['status']==='review','open SPC alarm');
foreach(['missing','failed','unknown'] as $k)$test(TraceAssessment::evaluate(array_replace($a,[$k=>['x']]),false,[$good],0)['status']==='review',$k.' flags review');
$test(TraceAssessment::evaluate($a,false,[],0)['status']==='review','missing report');
foreach(['status'=>'draft','current'=>false,'decision'=>'unsuitable','kind'=>'uncertainty'] as $k=>$v)$test(TraceAssessment::evaluate($a,false,[array_replace($good,[$k=>$v])],0)['status']==='review',$k.' cannot establish current suitable method');
$test(TraceAssessment::evaluate($a,false,[$good,array_replace($good,['decision'=>'conditional'])],0)['status']==='review','conflicting conditional decision');
