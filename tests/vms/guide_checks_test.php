<?php
require dirname(__DIR__,2).'/app/Services/Vms/GuideChecks.php';
use App\Services\Vms\GuideChecks;
function expectCode($job,$out,$error,$code){$codes=array_column(GuideChecks::inspect($job,$out,$error),'code');if(!in_array($code,$codes,true))throw new RuntimeException('Missing '.$code);echo 'OK '.$code.PHP_EOL;}
$j=['algorithm'=>'grubbs','profile'=>['details'=>[]],'step'=>[],'input'=>['alpha'=>.05]];
expectCode($j,['metrics'=>['suspected'=>true]],null,'outlier');
if(GuideChecks::inspect($j,null,'zero variance')!==[])throw new RuntimeException('Duplicate error warning');echo 'OK no duplicate error'.PHP_EOL;
if(GuideChecks::inspect($j,['metrics'=>['suspected'=>false]],null)!==[])throw new RuntimeException('Generic reminders leaked');echo 'OK no generic reminders'.PHP_EOL;
expectCode($j,['criteria'=>[['passed'=>false,'rule'=>['metric'=>'sd']]]],null,'limit_failed');
expectCode($j,['criteria'=>[['passed'=>null,'rule'=>['metric'=>'sd']]]],null,'limit_unknown');
$j['algorithm']='shapiro';expectCode($j,['metrics'=>['p_value'=>.01]],null,'normality');
$j['algorithm']='linearity';expectCode($j,['metrics'=>['lack_of_fit_p'=>.01]],null,'lack_of_fit');
$j['algorithm']='repeatability';expectCode($j,['metrics'=>['sd'=>0]],null,'zero_sd');
$j['algorithm']='f_variance';expectCode($j,['metrics'=>['reject_h0'=>true]],null,'hypothesis');
