<?php
namespace App\Http\Controllers;

use App\Models\{PurchaseRequest,Inventory,Supplier};
use App\Models\Qdms\{Document,DocumentVersion,System};
use App\Support\{QdmsAccess,QdmsContentIntegrity,MkwepPurchaseAccess};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Mail};
use Illuminate\Validation\ValidationException;
use App\Mail\PurchaseRequestMail;

class PurchaseRequestController extends Controller {
 private const NEXT = [
  'pending_control'=>['review','reject'], 'pending_lab'=>['lab','reject'], 'pending_gm'=>['gm','reject'],
  'approved'=>['procurement'], 'procurement'=>['order'],
  'ordered'=>['control'], 'inspection'=>['acceptance','reject'],
  'draft'=>['submit'], 'accepted'=>[], 'rejected'=>[],
 ];
 private function canMaintain(PurchaseRequest $pr): bool {
  return in_array($pr->status,['draft','pending_control'],true) &&
   ((int)$pr->requested_by===(int)auth()->id() || MkwepPurchaseAccess::manager());
 }
 private function selectedFormVersion(): ?array {
  $setting=DB::table('mkwep_purchase_form_templates')->latest('id')->first();
  if(!$setting) return null;
  $doc=Document::find($setting->qdms_document_id);
  $v=DocumentVersion::find($setting->qdms_document_version_id);
  if(!$doc || !$v || (int)$doc->id!==(int)$v->document_id || !in_array($v->status,['published','superseded'],true)
   || !is_array($v->content) || !QdmsContentIntegrity::matches($v->content,$v->content_sha256))return null;
  return ['document_id'=>$doc->id,'version_id'=>$v->id,'label'=>$doc->doc_no.' / R'.str_pad((string)$v->revision_no,2,'0',STR_PAD_LEFT).' – '.$doc->title];
 }
 private function allowed(PurchaseRequest $pr,string $kind): bool {
  [$role,$permission]=match($kind){
   'review'=>['controller','review'],'lab'=>['approver','lab'],'gm'=>['gm_approver','gm'],
   'procurement','order'=>['buyer','procurement'],
   'control','acceptance'=>['receiver','receiving'],default=>[null,null]};
  return $role && MkwepPurchaseAccess::mayAct($pr,$role,$permission);
 }
 private function event(PurchaseRequest $pr,string $action,?string $before,?string $after,?string $note=null): void {
  DB::table('mkwep_purchase_events')->insert(['purchase_request_id'=>$pr->id,'actor_user_id'=>auth()->id(),'action'=>$action,'from_status'=>$before,'to_status'=>$after,'note'=>$note,'occurred_at'=>now()]);
 }
 private function validateItems(Request $r): array {
  return $r->validate([
    'gm_approval_required'=>'nullable|boolean',
    'offer_reference'=>'nullable|string|max:120',
    'items'=>'required|array|min:1|max:50',
    'items.*.inventory_id'=>'required|integer|exists:inventories,id',
    'items.*.quantity'=>'required|numeric|gt:0|max:999999999',
    'items.*.unit'=>'required|string|in:kg,lt,adet',
    'items.*.description'=>'nullable|string|max:2000',
    'items.*.supplier_id'=>'nullable|integer|exists:suppliers,id',
  ]);
 }
 private function pinSpecification(Inventory $inventory): array {
  $id=(int)($inventory->qdms_document_id??0); if(!$id)return [];
  $doc=Document::query()->find($id);
  if(!$doc || (int)$doc->system_id !== (int)$inventory->qdms_system_id)
   throw ValidationException::withMessages(['items'=>'Envanterdeki QDMS şartname bağlantısı geçersiz: '.$inventory->product_name]);
  $sys=System::query()->findOrFail($doc->system_id);
  QdmsAccess::check($sys); // User must be authorized to access the QDMS system.
  $v=DocumentVersion::query()->where('document_id',$doc->id)->where('status','published')->orderByDesc('id')->first();
  if(!$v || !is_array($v->content) || !QdmsContentIntegrity::matches($v->content,$v->content_sha256))
   throw ValidationException::withMessages(['items'=>'Geçerli ve bütünlüğü doğrulanmış QDMS şartnamesi yok: '.$inventory->product_name]);
  return ['qdms_document_id'=>$doc->id,'qdms_document_version_id'=>$v->id,
   'qdms_spec_label'=>$doc->doc_no.' / R'.str_pad((string)$v->revision_no,2,'0',STR_PAD_LEFT).' - '.$doc->title,
   'qdms_content_hash'=>$v->content_sha256];
 }
 // Ayni envanter birden fazla tedarikci/teklif satirinda bulunabilir; satirlar birlestirilmez.
 private function saveItems(PurchaseRequest $pr,array $items): void {
  foreach($items as $item){
   $inventory=Inventory::findOrFail($item['inventory_id']);
   $pinned=$this->pinSpecification($inventory);
   $pr->items()->create(array_merge([
    'inventory_id'=>$inventory->id,'quantity'=>$item['quantity'],'unit'=>$item['unit'],
    'description'=>$item['description']??null,'supplier_id'=>$item['supplier_id']??null,
   ],$pinned));
  }
 }
 public function index(){
  $filter=request('filter','all');
  $userId=(int)auth()->id();
  $query=PurchaseRequest::query()->withCount('items');
  if($filter==='mine') $query->where('requested_by',$userId);
  elseif($filter==='pending') $query->where(function($q)use($userId){
   foreach(['pending_control'=>'controller','pending_lab'=>'approver','pending_gm'=>'gm_approver',
      'approved'=>'buyer','procurement'=>'buyer','ordered'=>'receiver','inspection'=>'receiver'] as $state=>$role){
    $q->orWhere(fn($sub)=>$sub->where('status',$state)->where('assigned_users->'.$role,$userId));
   }
  });
  elseif($filter!=='all') abort(404);
  $requests=$query->latest('id')->paginate(30)->withQueryString();
  $pendingCount=PurchaseRequest::query()->where(function($q)use($userId){
   foreach(['pending_control'=>'controller','pending_lab'=>'approver','pending_gm'=>'gm_approver',
      'approved'=>'buyer','procurement'=>'buyer','ordered'=>'receiver','inspection'=>'receiver'] as $state=>$role){
    $q->orWhere(fn($sub)=>$sub->where('status',$state)->where('assigned_users->'.$role,$userId));
   }
  })->count();
  return view('purchase_requests.index',compact('requests','filter','pendingCount'));
 }
 public function create(){
  $inventories=Inventory::orderBy('product_name')->get();$suppliers=Supplier::orderBy('name')->get();
  abort_unless(MkwepPurchaseAccess::can('request'),403);
  if(!MkwepPurchaseAccess::current()) return redirect()->route('purchase-requests.index')->with('error','Satın alma sorumluları henüz tanımlanmadı. Yönetici, Satın Alma Yetki Ayarları ekranından gerekli kişileri atamalıdır.');
  return view('purchase_requests.create',compact('inventories','suppliers'));
 }
 public function store(Request $req){
  $data=$this->validateItems($req);
  $settings=MkwepPurchaseAccess::current();
  if(!$settings) throw ValidationException::withMessages(['settings'=>'Satın alma sorumlu ayarları eksik. Yönetici /purchase-settings ekranından Kontrol Eden, Onaylayan, Satın Alma ve Mal Kabul sorumlularını tanımlamalı.']);
  abort_unless(MkwepPurchaseAccess::can('request'),403,'Talep oluşturma yetkiniz yok.');
  $assignees=json_decode($settings->assignments,true) ?: [];
  // Talep eden: birden fazla yetkili olabilir. Kayit sahibini oturumdan al.
  unset($assignees['requester']);
  $assignees['requester']=(int)auth()->id();
  foreach(['controller'=>'Kontrol Eden','approver'=>'Onaylayan (Laboratuvar Müdürü)','buyer'=>'Satın Alma Yetkilisi','receiver'=>'Mal Kabul Yetkilisi'] as $role=>$label) {
   if(empty($assignees[$role])) throw ValidationException::withMessages(['settings'=>$label.' alanı boş. Yönetici, Satın Alma Yetki Ayarları ekranından bu alanı doldurmalıdır.']);
  }
  if(!empty($data['gm_approval_required']) && empty($assignees['gm_approver'])) throw ValidationException::withMessages(['gm_approval_required'=>'GM onayına gönder seçili, ancak Genel Müdür sorumlusu tanımlı değil. Yönetici /purchase-settings ekranından Genel Müdür alanını doldurmalı veya bu seçimi kaldırmalısınız.']);
  $pr=DB::transaction(function()use($data,$settings,$assignees){
   // Request numbering serialized by the purchase_requests table lock.
   $last=PurchaseRequest::query()->orderByDesc('id')->lockForUpdate()->first();
   $max=(int)($last && preg_match('/^SP-(\d+)$/',$last->request_code,$m)?$m[1]:0);
   $number=max($max,(int)PurchaseRequest::query()->where('request_code','like','SP-%')->selectRaw('MAX(CAST(SUBSTRING(request_code,4) AS UNSIGNED)) as n')->value('n'))+1;
   $pr=PurchaseRequest::create(['request_code'=>'SP-'.str_pad((string)$number,4,'0',STR_PAD_LEFT),
    'status'=>'pending_control','gm_approval_required'=>(bool)($data['gm_approval_required']??false),
    'requested_by'=>auth()->id(),'submitted_at'=>now(),
    'assigned_users'=>$assignees,'purchase_settings_revision'=>$settings->revision,
    'offer_reference'=>$data['offer_reference']??null]);
   $this->saveItems($pr,$data['items']);$this->event($pr,'submit',null,'pending_control','Otomatik kontrol aşamasına gönderildi');
   return $pr;
  });
  return redirect()->route('purchase-requests.show',$pr->id)->with('success','Talep oluşturuldu ve kontrol aşamasına gönderildi.');
 }
 public function show(PurchaseRequest $request){
  $request->load('items.inventory','items.supplier');
  $events=DB::table('mkwep_purchase_events as e')->leftJoin('users as u','u.id','=','e.actor_user_id')
   ->where('e.purchase_request_id',$request->id)->orderBy('e.id')->get(['e.*','u.name as actor_name']);
  $ids=array_values(array_filter(array_map('intval',array_values($request->assigned_users??[]))));
  $names=DB::table('users')->whereIn('id',$ids)->pluck('name','id');
  $assignedNames=[];foreach(($request->assigned_users??[]) as $key=>$id)$assignedNames[$key]=$names->get((int)$id)??'Atanmadı';
  $purchaseUsers=\App\Models\User::orderBy('name')->get(['id','name','purchase_permissions']);
  $purchaseUserPermissions=[];
  foreach($purchaseUsers as $user) $purchaseUserPermissions[$user->id]=MkwepPurchaseAccess::permissions($user);
  $specLinks=[];
  foreach($request->items as $item){
   $docId=(int)($item->qdms_document_id??0);$versionId=(int)($item->qdms_document_version_id??0);
   if(!$docId || !$versionId) continue;
   $doc=Document::find($docId);
   if(!$doc || !$doc->system_id)continue;
   $sys=System::find($doc->system_id);
   if(!$sys || !QdmsAccess::can($sys))continue;
   $version=DocumentVersion::where('document_id',$doc->id)->find($versionId);
   if(!$version || !in_array($version->status,['published','superseded'],true) || !is_array($version->content))continue;
   if(!QdmsContentIntegrity::matches($version->content,$version->content_sha256))continue;
   if($item->qdms_content_hash && $item->qdms_content_hash !== $version->content_sha256)continue;
   $specLinks[$item->id]=route('qdms.documents.export.pdf',[$sys->id,$doc->id,$version->id]).'?inline=1';
  }
  $waitingRole=match($request->status){'pending_control'=>'controller','pending_lab'=>'approver','pending_gm'=>'gm_approver','approved','procurement'=>'buyer','ordered','inspection'=>'receiver',default=>null};
  $waitingLabel=match($request->status){'pending_control'=>'Kontrol Eden','pending_lab'=>'Onaylayan (Laboratuvar Müdürü)','pending_gm'=>'Genel Müdür','approved','procurement'=>'Satın Alma Yetkilisi','ordered','inspection'=>'Mal Kabul Yetkilisi','draft'=>'Talep Eden',default=>null};
  $waitingName=$waitingRole?($assignedNames[$waitingRole]??'Atanmamış'):($request->status==='draft'?($assignedNames['requester']??'Talep Eden'):null);
  $formDocumentLabel=null;
  if($request->qdms_form_version_id){
   $doc=Document::find($request->qdms_form_document_id);$ver=DocumentVersion::find($request->qdms_form_version_id);
   if($doc && $ver)$formDocumentLabel=$doc->doc_no.' / R'.str_pad((string)$ver->revision_no,2,'0',STR_PAD_LEFT).' - '.$doc->title;
  }
  return view('purchase_requests.show',compact('request','events','assignedNames','purchaseUsers','purchaseUserPermissions','specLinks','waitingLabel','waitingName','formDocumentLabel'));
 }
 public function edit(PurchaseRequest $request){
  abort_unless($this->canMaintain($request),403,'Yalnızca kontrol tamamlanmadan önce düzenleme yapılabilir.');
  $request->load('items');$inventories=Inventory::orderBy('product_name')->get();$suppliers=Supplier::orderBy('name')->get();
  return view('purchase_requests.edit',compact('request','inventories','suppliers'));
 }
 public function update(Request $req,PurchaseRequest $request){
  $data=$this->validateItems($req);
  DB::transaction(function()use($request,$data){
   $pr=PurchaseRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
   abort_unless($this->canMaintain($pr),403,'Kontrol tamamlandığı için kayıt değiştirilemez.');
   if(!empty($data['gm_approval_required']) && empty(($pr->assigned_users??[])['gm_approver'])) throw ValidationException::withMessages(['gm_approval_required'=>'Genel Müdür onayı isteniyorsa önce GM sorumlusu tanımlanmalıdır.']);
   $pr->items()->delete();$this->saveItems($pr,$data['items']);
   $pr->update(['gm_approval_required'=>(bool)($data['gm_approval_required']??false),'offer_reference'=>$data['offer_reference']??null]);
   $this->event($pr,'edit',$pr->status,$pr->status,'Talep kalemleri güncellendi; onay geçmişi korunuyor.');
  });
  return redirect()->route('purchase-requests.show',$request->id)->with('success','Talep güncellendi.');
 }
 public function destroy(Request $req, PurchaseRequest $request){
  $req->validate(['reason'=>'required|string|min:5|max:1000'],['reason.required'=>'Silme gerekçesi zorunludur.','reason.min'=>'Silme gerekçesi en az 5 karakter olmalıdır.']);
  DB::transaction(function()use($request,$req){
   $pr=PurchaseRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
   abort_unless($this->canMaintain($pr),403,'Kontrol edilen/onaylanan talep silinemez; iptal süreci kullanılmalıdır.');
   $this->event($pr,'soft_delete',$pr->status,'deleted',$req->input('reason'));
   $pr->delete(); // SoftDeletes; kalemler, QDMS referansları ve denetim kayıtları tutulur.
  });
  return redirect()->route('purchase-requests.index')->with('success','Talep arşivlendi; denetim kayıtları korundu.');
 }
 public function approve(Request $req,PurchaseRequest $request,string $step){
  $req->validate(['note'=>'nullable|string|max:1000']);
  abort_unless(in_array($step,['review','lab','gm','procurement','order','control','acceptance','submit','reject'],true),404);
  DB::transaction(function()use($req,$request,$step){
   $pr=PurchaseRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
   abort_unless(in_array($step,self::NEXT[$pr->status]??[],true),409,'Bu aşamada bu işlem yapılamaz.');
   if($step==='submit') abort_unless((int)$pr->requested_by===(int)auth()->id(),403);
   elseif($step==='reject'){
    $role=match($pr->status){'pending_control'=>'review','pending_lab'=>'lab','pending_gm'=>'gm',default=>'acceptance'};
    abort_unless($this->allowed($pr,$role),403);
    $req->validate(['note'=>'required|string|min:5|max:1000']);
   } else abort_unless($this->allowed($pr,$step),403,'Bu işlem için kullanıcı yetkisi tanımlı değil.');
   $before=$pr->status;
   $after=match($step){
    'review'=>'pending_lab','lab'=>$pr->gm_approval_required?'pending_gm':'approved',
    'gm'=>'approved','procurement'=>'procurement','order'=>'ordered','control'=>'inspection',
    'acceptance'=>'accepted','submit'=>empty(($pr->assigned_users??[])['controller'])?'pending_lab':'pending_control','reject'=>$before==='inspection'?'rejected':'draft',
   };
   $changes=['status'=>$after];
   if($step==='review'){$changes['reviewer_name']=auth()->user()->name;$changes['reviewed_at']=now();}
   if($step==='lab'){$changes['lab_manager_name']=auth()->user()->name;$changes['lab_approved_at']=now();if($after==='approved')$changes['approved_at']=now();}
   if($step==='gm'){$changes['general_manager_name']=auth()->user()->name;$changes['gm_approved_at']=now();$changes['approved_at']=now();}
   if($step==='procurement')$changes['procurement_name']=auth()->user()->name;
   if($step==='order'){$changes['order_name']=auth()->user()->name;$changes['ordered_at']=now();}
   if($step==='control')$changes['control_name']=auth()->user()->name;
   if($step==='acceptance'){$changes['acceptance_name']=auth()->user()->name;$changes['accepted_at']=now();}
   if($step==='reject')$changes['rejection_reason']=$req->input('note');
   if($step==='submit'){
    // Verify pin points are present and still bound to a valid, historical published/superseded version.
    foreach($pr->items as $item){if($item->qdms_document_version_id){
      $v=DocumentVersion::find($item->qdms_document_version_id);
      if(!$v || !in_array($v->status,['published','superseded'],true) || !QdmsContentIntegrity::matches($v->content??[], $item->qdms_content_hash))
       throw ValidationException::withMessages(['items'=>'Şartname sürümü doğrulanamadı; taslağı güncelleyin.']);
    }}
    $changes['submitted_at']=now();$changes['rejection_reason']=null;
   }
   if($after==='approved'){
    $form=$this->selectedFormVersion();
    if($form){$changes['qdms_form_document_id']=$form['document_id'];$changes['qdms_form_version_id']=$form['version_id'];}
   }
   $pr->update($changes);$this->event($pr,$step,$before,$after,$req->input('note'));
  });
  return back()->with('success','İşlem kaydedildi.');
 }
 public function form(PurchaseRequest $request){
  abort_unless($request->approved_at,403,'Form ancak gerekli onaylar tamamlanınca oluşturulur.');
  abort_unless(MkwepPurchaseAccess::manager() || (int)$request->requested_by===(int)auth()->id() ||
   in_array((int)auth()->id(),array_map('intval',array_values($request->assigned_users??[])),true),403);
  if(!$request->qdms_form_document_id || !$request->qdms_form_version_id)
   return redirect()->route('purchase-requests.show',$request->id)->with('error','QDMS satın alma formu tanımlı değil. Yönetici /purchase-form-settings ekranından yayımlanmış FR formunu seçmeli.');
  $doc=Document::find($request->qdms_form_document_id);
  $ver=DocumentVersion::find($request->qdms_form_version_id);
  if(!$doc || !$ver || (int)$ver->document_id!==(int)$doc->id || !in_array($ver->status,['published','superseded'],true)
      || !is_array($ver->content) || !QdmsContentIntegrity::matches($ver->content,$ver->content_sha256))
   return redirect()->route('purchase-requests.show',$request->id)->with('error','Bağlı QDMS form sürümü doğrulanamadı. Yöneticiye başvurun.');
  $sys=System::find($doc->system_id);
  if(!$sys || !QdmsAccess::can($sys))
   return redirect()->route('purchase-requests.show',$request->id)->with('error','QDMS formuna erişim yetkiniz yok.');
  $qdmsFormLabel=$doc->doc_no.' / R'.str_pad((string)$ver->revision_no,2,'0',STR_PAD_LEFT).' – '.$doc->title;
  $qdmsFormUrl=route('qdms.documents.export.pdf',[$sys->id,$doc->id,$ver->id]).'?inline=1';
  $request->load('items.inventory','items.supplier');
  $events=DB::table('mkwep_purchase_events as e')->leftJoin('users as u','u.id','=','e.actor_user_id')
   ->where('e.purchase_request_id',$request->id)->orderBy('e.id')->get(['e.*','u.name as actor_name']);
  return view('purchase_requests.form_print',compact('request','events','qdmsFormLabel','qdmsFormUrl'));
 }
 public function reassign(Request $req,PurchaseRequest $request){
  abort_unless(MkwepPurchaseAccess::manager(),403);
  $labels=['controller'=>'Kontrol Eden','approver'=>'Onaylayan (Laboratuvar Müdürü)',
   'gm_approver'=>'Genel Müdür','buyer'=>'Satın Alma','receiver'=>'Mal Kabul'];
  $data=$req->validate([
   'role'=>'required|in:controller,approver,gm_approver,buyer,receiver',
   'user_id'=>'required|integer|exists:users,id','reason'=>'required|string|min:5|max:1000',
  ],[
   'user_id.required'=>'Lütfen yeni görevliyi seçin.',
   'reason.required'=>'Görev değişikliği gerekçesi zorunludur.',
   'reason.min'=>'Değişiklik gerekçesi en az 5 karakter olmalıdır.',
  ]);
  $permissions=['controller'=>'review','approver'=>'lab','gm_approver'=>'gm',
   'buyer'=>'procurement','receiver'=>'receiving'];
  $role=$data['role'];
  $user=\App\Models\User::findOrFail($data['user_id']);
  if(!in_array($permissions[$role],MkwepPurchaseAccess::permissions($user),true)){
   throw ValidationException::withMessages(['user_id'=>$user->name.' kullanıcısında "'.$labels[$role].'" için gerekli satın alma yetkisi bulunmuyor. Önce /purchase-settings ekranından ilgili yetkiyi verin.']);
  }
  DB::transaction(function()use($request,$data,$role,$user,$labels){
   $pr=PurchaseRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
   if(in_array($pr->status,['accepted','rejected'],true))
    throw ValidationException::withMessages(['role'=>'Kapanmış talepte görev değiştirilemez.']);
   $pending=match($role){
    'controller'=>['pending_control','draft'],
    'approver'=>['pending_control','pending_lab','draft'],
    'gm_approver'=>['pending_control','pending_lab','pending_gm','draft'],
    'buyer'=>['pending_lab','pending_gm','approved','procurement','draft'],
    'receiver'=>['pending_lab','pending_gm','approved','procurement','ordered','inspection','draft']
   };
   if(!in_array($pr->status,$pending,true))
    throw ValidationException::withMessages(['role'=>$labels[$role].' görevi artık değiştirilemez; ilgili aşama tamamlanmış.']);
   if($role==='gm_approver' && !$pr->gm_approval_required)
    throw ValidationException::withMessages(['role'=>'Bu talepte Genel Müdür onayı istenmedi; GM görev değişikliği gerekli değil.']);
   $assigned=$pr->assigned_users??[];
   $old=(int)($assigned[$role]??0);
   if($old===(int)$user->id)
    throw ValidationException::withMessages(['user_id'=>'Seçilen kişi zaten bu göreve atanmış. Farklı bir kullanıcı seçin.']);
   $assigned[$role]=(int)$user->id;
   $pr->update(['assigned_users'=>$assigned,'assignment_revision'=>(int)$pr->assignment_revision+1]);
   $this->event($pr,'reassign:'.$role,$pr->status,$pr->status,
    $labels[$role].': eski kullanıcı #'.($old?:'-').' → '.$user->name.' (#'.$user->id.'); gerekçe: '.$data['reason']);
  });
  return back()->with('success','Görev değişikliği kaydedildi, atama revizyonu artırıldı.');
 }
 public function formSettings(){
  abort_unless(MkwepPurchaseAccess::manager(),403);
  $options=[];
  // Form secimi QDMS dokuman turu / koduna sabitlenmez.
  // Sadece erisilebilir sistemlerdeki yayinlanmis ve butunlugu dogru belgeler sunulur.
  $docs=Document::with('type')->orderBy('doc_no')->get();
  foreach($docs as $doc){
   $sys=System::find($doc->system_id);
   if(!$sys || !QdmsAccess::can($sys))continue;
   $v=DocumentVersion::where('document_id',$doc->id)->where('status','published')->orderByDesc('id')->first();
   if(!$v || !is_array($v->content) || !QdmsContentIntegrity::matches($v->content,$v->content_sha256))continue;
   $options[]=[
    'id'=>$v->id,
    'title'=>$doc->doc_no.' / R'.str_pad((string)$v->revision_no,2,'0',STR_PAD_LEFT).' - '.$doc->title,
    'type'=>$doc->type?->name ?: ($doc->type?->code ?: 'Tur belirtilmemis'),
    'system'=>$sys->name ?? ('QDMS #'.$sys->id),
   ];
  }
  $current=DB::table('mkwep_purchase_form_templates')->latest('id')->first();
  $currentLabel=null;
  if($current){
   $selectedDoc=Document::find($current->qdms_document_id);
   $selectedVersion=DocumentVersion::find($current->qdms_document_version_id);
   if($selectedDoc && $selectedVersion && (int)$selectedVersion->document_id===(int)$selectedDoc->id){
    $currentLabel=$selectedDoc->doc_no.' / R'.str_pad((string)$selectedVersion->revision_no,2,'0',STR_PAD_LEFT).' - '.$selectedDoc->title;
   }
  }
  return view('purchase_requests.form_settings',compact('options','current','currentLabel'));
 }
 public function formSettingsSave(Request $req){
  abort_unless(MkwepPurchaseAccess::manager(),403);
  $data=$req->validate([
   'version_id'=>'required|integer|exists:qdms_document_versions,id',
   'reason'=>'required|string|min:5|max:1000',
  ],[
   'version_id.required'=>'QDMS dokuman listesinden bir form secmelisiniz.',
   'reason.required'=>'Form secim veya degisiklik gerekcesi zorunludur.',
   'reason.min'=>'Gerekce en az 5 karakter olmali.',
  ]);
  $ver=DocumentVersion::findOrFail($data['version_id']);
  $doc=Document::findOrFail($ver->document_id);
  $sys=System::findOrFail($doc->system_id);
  QdmsAccess::check($sys);
  if($ver->status!=='published' || !is_array($ver->content) || !QdmsContentIntegrity::matches($ver->content,$ver->content_sha256))
   throw ValidationException::withMessages(['version_id'=>'Secilen QDMS dokumaninin yayinlanmis ve dogrulanabilir surumu bulunmuyor.']);
  $existing=DB::table('mkwep_purchase_form_templates')->latest('id')->first();
  if($existing && (int)$existing->qdms_document_version_id===(int)$ver->id)
   return back()->with('success','Bu QDMS dokumani zaten secili. Yeni revizyon olusturulmadi.');
  DB::table('mkwep_purchase_form_templates')->insert([
   'qdms_document_id'=>$doc->id,'qdms_document_version_id'=>$ver->id,
   'created_by'=>auth()->id(),'change_reason'=>$data['reason'],'created_at'=>now(),
  ]);
  return back()->with('success','QDMS dokumani satin alma formu olarak baglandi. Sonraki onaylanan taleplerde bu surum sabitlenecek.');
 }
 public function sendMail(PurchaseRequest $request){
  abort_unless($request->approved_at,409,'Onay bitmeden e-posta gönderilemez.');
  abort_unless($this->allowed($request,'procurement'),403);
  $emails=DB::table('users')->where('id',MkwepPurchaseAccess::assigned($request,'buyer'))->pluck('email')->all();
  $recipients=array_values(array_filter($emails,fn($v)=>filter_var($v,FILTER_VALIDATE_EMAIL)));
  if(!$recipients)return back()->with('error','E-posta alıcısı tanımlanmamış.');
  $request->load('items.inventory','items.supplier');
  Mail::to($recipients)->send(new PurchaseRequestMail($request));
  return back()->with('success','E-posta gönderildi.');
 }
}
