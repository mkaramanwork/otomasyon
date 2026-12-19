<?php
namespace App\Http\Controllers\Vms;
use App\Http\Controllers\Controller;
use App\Models\{VmsMethod,VmsStudy,VmsDefinition,VmsMember};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class WorkspaceController extends Controller {
 private function canManage(Request $r): bool {
  $member=VmsMember::where('user_id',$r->user()->getAuthIdentifier())->where('is_active',true)->first();
  return $r->attributes->get('vms_admin') || count(array_intersect(['quality','method'],$member?->roles ?? []))>0;
 }
 private function manage(Request $r): void { abort_unless($this->canManage($r),403); }
 private function audit(Request $r,string $event,string $subject,$before,$after): void {
  DB::table('vms_audit_logs')->insert(['actor_id'=>$r->user()->getAuthIdentifier(),'event'=>$event,'subject'=>$subject,'before'=>json_encode($before,JSON_THROW_ON_ERROR),'after'=>json_encode($after,JSON_THROW_ON_ERROR),'created_at'=>now()]);
 }
 private function options(): array {
  return ['definitions'=>VmsDefinition::where('is_active',true)->orderBy('name')->get()->groupBy('type'), 'members'=>VmsMember::with('user:id,name')->where('is_active',true)->get()->filter(fn($m)=>$m->user!==null)];
 }
 private function details(Request $r): array {
  $rules=['matrix'=>'required|string|max:255','range'=>'nullable|string|max:255','notes'=>'nullable|string|max:10000','characteristics'=>'nullable|array','characteristics.*'=>['distinct',Rule::in(array_keys(config('vms_workspace.characteristics')))],'member_ids'=>'nullable|array','member_ids.*'=>['integer','distinct',Rule::exists('vms_members','id')->where('is_active',true)]];
  foreach(['parameter','equipment','reference_material','reference'] as $type){$rules[$type.'_ids']='nullable|array';$rules[$type.'_ids.*']=['integer','distinct',Rule::exists('vms_definitions','id')->where('type',$type)->where('is_active',true)];}
  $d=$r->validate($rules);
  foreach(['parameter','equipment','reference_material','reference'] as $type){$ids=$d[$type.'_ids']??[];$d[$type.'_ids']=$ids;$d['snapshots'][$type]=VmsDefinition::where('type',$type)->where('is_active',true)->whereIn('id',$ids)->get(['id','code','name','metadata','source_key','source_snapshot'])->toArray();abort_unless(count($d['snapshots'][$type])===count($ids),422,'Tanımlama artık aktif değil.');}
  $ids=$d['member_ids']??[];$d['member_ids']=$ids;$d['snapshots']['members']=VmsMember::with('user:id,name')->where('is_active',true)->whereIn('id',$ids)->get()->map(fn($m)=>['id'=>$m->id,'user_id'=>$m->user_id,'name'=>$m->user?->name,'roles'=>$m->roles])->toArray();abort_unless(count($d['snapshots']['members'])===count($ids),422);return $d;
 }
 public function methods(Request $r){return view('vms.workspace.methods',['methods'=>VmsMethod::orderBy('code')->orderByDesc('revision')->paginate(25),'manage'=>$this->canManage($r)]);}
 public function methodForm(Request $r,?VmsMethod $method=null){$this->manage($r);if($method?->exists)abort_unless($method->status==='draft',409);return view('vms.workspace.method-form',array_merge($this->options(),['method'=>$method?->exists?$method:null]));}
 public function saveMethod(Request $r,?VmsMethod $method=null){$this->manage($r);$data=$r->validate(['code'=>'required|string|max:80','name'=>'required|string|max:255','kind'=>['required',Rule::in(config('vms_workspace.kinds'))]]);$details=$this->details($r);$details['kind']=$data['kind'];
  $id=DB::transaction(function()use($r,$method,$data,$details){if($method?->exists){$row=VmsMethod::lockForUpdate()->findOrFail($method->id);abort_unless($row->status==='draft',409);abort_unless($row->code===$data['code'],422,'Metot kodu değiştirilemez.');$before=$row->toArray();$row->update(['name'=>$data['name'],'details'=>$details]);}else{abort_if(VmsMethod::where('code',$data['code'])->exists(),422,'Bu kod mevcut. Revizyon oluşturun.');$before=null;$row=VmsMethod::create(['code'=>$data['code'],'name'=>$data['name'],'revision'=>1,'status'=>'draft','details'=>$details,'created_by'=>$r->user()->getAuthIdentifier()]);}$this->audit($r,'method.save','method:'.$row->id,$before,$row->toArray());return $row->id;});return redirect()->route('vms.methods.show',$id)->with('success','Metot kaydedildi.');}
 public function methodShow(Request $r,VmsMethod $method){return view('vms.workspace.method-show',['method'=>$method,'manage'=>$this->canManage($r),'canRelease'=>$r->attributes->get('vms_admin') || in_array('approver',VmsMember::where('user_id',$r->user()->getAuthIdentifier())->where('is_active',true)->first()?->roles??[],true)]);}
 public function publish(Request $r,VmsMethod $method){abort_unless($r->attributes->get('vms_admin') || in_array('approver',VmsMember::where('user_id',$r->user()->getAuthIdentifier())->where('is_active',true)->first()?->roles??[],true),403);DB::transaction(function()use($r,$method){$row=VmsMethod::lockForUpdate()->findOrFail($method->id);abort_unless($row->status==='draft',409);$before=$row->toArray();$row->update(['status'=>'released']);$this->audit($r,'method.release','method:'.$row->id,$before,$row->toArray());});return back()->with('success','Metot revizyonu yayına alındı.');}
 public function revise(Request $r,VmsMethod $method){$this->manage($r);$id=DB::transaction(function()use($r,$method){$row=VmsMethod::lockForUpdate()->findOrFail($method->id);abort_unless($row->status==='released',409);$latest=VmsMethod::where('code',$row->code)->orderByDesc('revision')->lockForUpdate()->firstOrFail();abort_unless($latest->id===$row->id,409,'Yalnızca son revizyon kopyalanabilir.');$new=VmsMethod::create(['code'=>$row->code,'name'=>$row->name,'revision'=>$row->revision+1,'status'=>'draft','details'=>$row->details,'created_by'=>$r->user()->getAuthIdentifier()]);$this->audit($r,'method.revise','method:'.$new->id,null,$new->toArray());return $new->id;});return redirect()->route('vms.methods.edit',$id);}
 public function studies(Request $r){$archived=$r->boolean('archived');$manage=$this->canManage($r);$q=VmsStudy::query();if($archived){$this->manage($r);$q->where('status','archived');}else{$q->where('status','!=','archived');}return view('vms.workspace.studies',['studies'=>$q->latest('id')->paginate(25)->withQueryString(),'manage'=>$manage,'archived'=>$archived]);}
 public function archiveStudy(Request $r,VmsStudy $study){$this->manage($r);DB::transaction(function()use($r,$study){$row=VmsStudy::lockForUpdate()->findOrFail($study->id);abort_unless(in_array($row->status,['draft','released'],true),409);$before=$row->toArray();$details=$row->details;$details['_archive_previous_status']=$row->status;$row->update(['status'=>'archived','details'=>$details]);$this->audit($r,'study.archive','study:'.$row->id,$before,$row->toArray());});return redirect()->route('vms.studies.index')->with('success','Çalışma arşive alındı. Veriler korundu.');}
 public function restoreStudy(Request $r,VmsStudy $study){$this->manage($r);DB::transaction(function()use($r,$study){$row=VmsStudy::lockForUpdate()->findOrFail($study->id);abort_unless($row->status==='archived',409);$before=$row->toArray();$details=$row->details;$status=$details['_archive_previous_status']??null;abort_unless(in_array($status,['draft','released'],true),409,'Önceki durum doğrulanamadı.');unset($details['_archive_previous_status']);$row->update(['status'=>$status,'details'=>$details]);$this->audit($r,'study.restore','study:'.$row->id,$before,$row->toArray());});return redirect()->route('vms.studies.index')->with('success','Çalışma geri yüklendi.');}
 public function studyForm(Request $r,?VmsStudy $study=null){$this->manage($r);if($study?->exists && $study->status!=='draft')return redirect()->route('vms.studies.show',$study)->withErrors(['study'=>'Yalnızca taslak çalışmalar düzenlenebilir.']);$methods=VmsMethod::where('status','released')->orderBy('code')->orderByDesc('revision')->get();$selected=$study?->exists?VmsMethod::findOrFail($study->method_id):$methods->firstWhere('id',(int)$r->query('method_id'));return view('vms.workspace.study-form',array_merge($this->options(),compact('methods','selected')+['study'=>$study?->exists?$study:null]));}
 public function saveStudy(Request $r,?VmsStudy $study=null){$this->manage($r);$data=$r->validate(['method_id'=>['required','integer',Rule::exists('vms_methods','id')->where('status','released')],'title'=>'required|string|max:255','type'=>['required',Rule::in(array_keys(config('vms_workspace.study_types')) )]]);$details=$this->details($r);$id=DB::transaction(function()use($r,$study,$data,$details){if($study?->exists){$row=VmsStudy::lockForUpdate()->findOrFail($study->id);if($row->status!=='draft')throw ValidationException::withMessages(['study'=>'Yalnızca taslak çalışmalar düzenlenebilir.']);
   if((int)$data['method_id']!==(int)$row->method_id)throw ValidationException::withMessages(['study'=>'Çalışmanın metot revizyonu değiştirilemez.']);
   $plans=DB::table('vms_tests')->where('study_id',$row->id)->orderBy('id')->lockForUpdate()->get();
   $oldDetails=$row->details;$details['component_mode']=$oldDetails['component_mode']??'single';$details['components']=$oldDetails['components']??[];
   $technicalChanged=false;
   foreach(['parameter','equipment','reference_material','reference','members'] as $kind){if(($oldDetails['snapshots'][$kind]??[])!=($details['snapshots'][$kind]??[]))$technicalChanged=true;}
   foreach(['matrix','range'] as $field){if(($oldDetails[$field]??null)!=($details[$field]??null))$technicalChanged=true;}
   if($row->type!==$data['type'])$technicalChanged=true;
   foreach($plans as $plan){
    // Inactive performance plans remain in history and may be restored in draft.
    $people=$details['snapshots']['members']??[];
    if(count($people)<1||count($people)>config('vms_science.max_people_per_plan',100))throw ValidationException::withMessages(['member_ids'=>'Deney planı için tanımlı personel kapasitesinde seçim yapın.']);
    $oldPlan=json_decode($plan->plan,true,64,JSON_THROW_ON_ERROR);
    $nextPlan=$oldPlan;$nextPlan['people']=$people;$nextPlan['study_details']=$details;if($technicalChanged)$nextPlan['scope_epoch']=($oldPlan['scope_epoch']??0)+1;
    if($nextPlan!==$oldPlan){DB::table('vms_tests')->where('id',$plan->id)->update(['plan'=>json_encode($nextPlan,JSON_THROW_ON_ERROR),'revision'=>$plan->revision+1,'updated_at'=>now()]);$this->audit($r,'experiment.scope_update','test:'.$plan->id,$oldPlan,$nextPlan);}
   }
   $before=$row->toArray();$row->update(['title'=>$data['title'],'type'=>$data['type'],'details'=>$details]);}else{$method=VmsMethod::where('status','released')->findOrFail($data['method_id']);$before=null;$row=VmsStudy::create($data+['status'=>'draft','method_snapshot'=>$method->toArray(),'details'=>$details,'created_by'=>$r->user()->getAuthIdentifier()]);}$this->audit($r,'study.save','study:'.$row->id,$before,$row->toArray());return $row->id;});return redirect()->route('vms.studies.show',$id)->with('success','Çalışma kaydedildi.');}
 public function studyShow(Request $r,VmsStudy $study){return redirect()->route('vms.experiments.plan',$study);}
}
