<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Support\MkwepPurchaseAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PurchaseSettingsController extends Controller {
 private function admin(): void {abort_unless(MkwepPurchaseAccess::manager(),403);}
 public function index(){
  $this->admin();
  $users=User::orderBy('name')->get(['id','name','email','purchase_permissions']);
  $current=MkwepPurchaseAccess::current();
  $history=DB::table('mkwep_purchase_settings')->orderByDesc('revision')->limit(20)->get();
  return view('purchase_settings.index',compact('users','current','history'));
 }
 public function permissions(Request $request,User $user){
  $this->admin();
  $data=$request->validate(['purchase_permissions'=>'nullable|array',
   'purchase_permissions.*'=>['string',Rule::in(array_keys(MkwepPurchaseAccess::PERMISSIONS))]]);
  DB::table('users')->where('id',$user->id)->update(['purchase_permissions'=>json_encode(array_values(array_unique($data['purchase_permissions']??[])),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
  return back()->with('success',$user->name.' yetkileri güncellendi.');
 }
 public function settings(Request $request){
  $this->admin();
  $rules=['reason'=>'nullable|string|max:1000'];
  foreach(array_keys(MkwepPurchaseAccess::ASSIGNMENTS) as $key)$rules[$key]='nullable|integer|exists:users,id';
  $data=$request->validate($rules);
  $assignments=[];
  foreach(array_keys(MkwepPurchaseAccess::ASSIGNMENTS) as $role){
   $id=(int)($data[$role]??0);
   if(in_array($role,['controller','approver','buyer','receiver'],true) && !$id)
    return back()->withErrors([$role=>'Bu görevli zorunludur.']);
   if($id){
    $person=User::findOrFail($id);
    $permission=['controller'=>'review','approver'=>'lab','gm_approver'=>'gm','buyer'=>'procurement','receiver'=>'receiving'][$role];
    if(!in_array($permission,MkwepPurchaseAccess::permissions($person),true))
     return back()->withErrors([$role=>'Kullanıcıda ilgili yetki bulunmuyor: '.$person->name]);
   }
   $assignments[$role]=$id?:null;
  }
  DB::transaction(function() use($assignments,$data){
   $old=DB::table('mkwep_purchase_settings')->orderByDesc('revision')->lockForUpdate()->first();
   if($old){
    $previous=json_decode($old->assignments,true)?:[];
    unset($previous['requester']);
    if($previous===$assignments)return;
   }
   if($old && mb_strlen(trim((string)($data['reason']??'')))<5)
    throw \Illuminate\Validation\ValidationException::withMessages(['reason'=>'Yetkili değişikliği için en az 5 karakter revizyon gerekçesi girin.']);
   DB::table('mkwep_purchase_settings')->insert(['revision'=>($old->revision??0)+1,
    'assignments'=>json_encode($assignments,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
    'created_by'=>auth()->id(),'change_reason'=>$data['reason']??'İlk kurulum',
    'created_at'=>now(),'updated_at'=>now()]);
  });
  return back()->with('success','Satın alma varsayılan sorumluları kaydedildi.');
 }
}
