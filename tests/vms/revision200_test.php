<?php
require_once __DIR__.'/../../app/Services/Vms/Spc.php';
use App\Services\Vms\Spc;
function ok($condition,$label){if(!$condition)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function near($a,$b){return abs($a-$b)<1e-10;}
$b=Spc::baseline([97,98,99,100,101,102,103]);$s=sqrt(28/6);
ok($b['n']===7,'n');ok(near($b['mean'],100),'mean');ok(near($b['s'],$s),'sample SD n-1');ok(near($b['rsd'],$s),'RSD');foreach([1,2,3] as $k){ok(near($b['l'.$k],100-$k*$s),'lower '.$k);ok(near($b['u'.$k],100+$k*$s),'upper '.$k);}
ok(Spc::number('12,5')===12.5,'decimal comma');
foreach([[1,2],array_fill(0,7,100),[1,2,3,4,5,6,'NaN']] as $i=>$data){$bad=false;try{Spc::baseline($data);}catch(DomainException $e){$bad=true;}ok($bad,'invalid baseline '.$i);}
$eval=fn($z,$prev=[],$l=null,$u=null)=>Spc::evaluate($b,array_map(fn($p)=>100+$p*$s,$prev),100+$z*$s,$l,$u);
ok($eval(1)['spc']==='normal','within');ok($eval(2.1)['spc']==='warning','warning upper');ok($eval(-2.1)['spc']==='warning','warning lower');ok($eval(3.1)['spc']==='ooc','action upper');ok($eval(-3.1)['spc']==='ooc','action lower');ok(in_array('2_2s',$eval(2.2,[2.1])['rules'],true),'same side 2s');ok(!in_array('2_2s',$eval(2.2,[-2.1])['rules'],true),'opposite sides not 2_2s');ok(in_array('8_side',$eval(.5,array_fill(0,7,.5))['rules'],true),'eight same side');ok(in_array('6_trend',$eval(1,[0,.2,.4,.6,.8])['rules'],true),'increasing trend');ok(in_array('6_trend',$eval(-1,[0,-.2,-.4,-.6,-.8])['rules'],true),'decreasing trend');ok(!in_array('6_trend',$eval(.8,[0,.2,.4,.6,.8])['rules'],true),'tie breaks trend');ok($eval(1,[],null,101)['spec']==='oos'&&$eval(1,[],null,101)['spc']==='normal','OOS independently of SPC');ok($eval(4,[],80,120)['spec']==='within'&&$eval(4,[],80,120)['spc']==='ooc','OOC independently of specification');ok($eval(0)['spec']==='undefined','no spec no compliance claim');ok($eval(0,[],100,100)['spec']==='within','exact spec boundary');ok(Spc::baseline([-3,-2,-1,0,1,2,3])['rsd']===null,'zero mean RSD undefined');ok(near($b['mean'],100)&&near($b['s'],$s),'baseline unchanged');
