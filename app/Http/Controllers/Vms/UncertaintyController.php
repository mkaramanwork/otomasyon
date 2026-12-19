<?php
namespace App\Http\Controllers\Vms;
use App\Http\Controllers\Controller;
use App\Models\{VmsStudy,VmsMember};
use App\Services\Vms\ExperimentPlan;
use Illuminate\Http\Request;
class UncertaintyController extends Controller {
 public function index(Request $r){
  $actor=(int)$r->user()->getAuthIdentifier();
  $roles=VmsMember::where('user_id',$actor)->where('is_active',true)->first()?->roles??[];
  $manage=(bool)$r->attributes->get('vms_admin')||count(array_intersect(['quality','method'],$roles))>0;
  $studies=VmsStudy::where('status','!=','archived')->latest('id')->get()->filter(fn($s)=>$manage||in_array($actor,array_map('intval',array_column($s->details['snapshots']['members']??[],'user_id')),true));
  $rows=[];foreach($studies as $s)foreach(ExperimentPlan::performanceKeys($s->details) as $key)if(ExperimentPlan::baseKey($key)==='uncertainty')$rows[]=['study'=>$s,'key'=>$key,'component'=>ExperimentPlan::componentFor($s->details,$key)];
  return view('vms.uncertainty.index',compact('rows','manage'));
 }
}
