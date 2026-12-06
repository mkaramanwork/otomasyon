<?php
namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\{System,Document,DocumentVersion,Asset};
use App\Support\{QdmsAccess,QdmsControl,QdmsContentIntegrity};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class ControlController extends Controller
{
    private function owns(System $system, Document $document): void
    {
        abort_unless((int)$document->system_id === (int)$system->id,404);
    }
    private function members(System $system)
    {
        $ids = DB::table('qdms_members')->where('system_id',$system->id)->pluck('user_id')->all();
        if ($system->owner_user_id) $ids[]=$system->owner_user_id;
        return DB::table('users')->whereIn('id',array_unique($ids))->orderBy('name')->get(['id','name']);
    }
    private function currentPublished(Document $document): DocumentVersion
    {
        return $document->versions()->where('status','published')->orderByDesc('id')->firstOrFail();
    }
    public function index(System $system)
    {
        QdmsAccess::check($system);
        return view('qdms.control.index',[
            'system'=>$system,
            'distributions'=>DB::table('qdms_document_distributions as d')->join('qdms_documents as doc','doc.id','=','d.document_id')
                ->leftJoin('users as u','u.id','=','d.recipient_user_id')
                ->where('d.system_id',$system->id)->orderByDesc('d.id')->limit(200)
                ->get(['d.*','doc.doc_no','doc.title','u.name as user_name']),
            'reviews'=>DB::table('qdms_document_reviews as r')->join('qdms_documents as doc','doc.id','=','r.document_id')
                ->where('r.system_id',$system->id)->whereNull('doc.deleted_at')->orderBy('r.due_date')
                ->get(['r.*','doc.doc_no','doc.title']),
            'externals'=>DB::table('qdms_external_documents')->where('system_id',$system->id)->whereNull('deleted_at')->orderBy('reference_no')->get(),
            'externalVersions'=>DB::table('qdms_external_document_versions as v')
                ->join('qdms_external_documents as d','d.id','=','v.external_document_id')
                ->where('d.system_id',$system->id)->whereNull('d.deleted_at')
                ->select('v.*')->orderByDesc('v.version_no')->get()->groupBy('external_document_id'),
            'policies'=>DB::table('qdms_retention_policies')->where('system_id',$system->id)->orderBy('record_class')->get(),
            'documents'=>Document::where('system_id',$system->id)->whereHas('versions', fn($q) => $q->where('status','published'))->orderBy('doc_no')->get(['id','doc_no','title']),
            'masterList'=>Document::where('system_id',$system->id)->with('latestVersion')->orderBy('doc_no')->get(),
            'members'=>$this->members($system),
            'manager'=>$this->isManager($system),
        ]);
    }
    private function isManager(System $system): bool
    {
        if ((int)$system->owner_user_id===(int)auth()->id()) return true;
        return in_array(DB::table('qdms_members')->where('system_id',$system->id)->where('user_id',auth()->id())->value('role'),['owner','manager'],true);
    }
    public function document(System $system, Document $document)
    {
        QdmsAccess::check($system); $this->owns($system,$document);
        return view('qdms.control.document',[
            'system'=>$system,'document'=>$document,
            'versions'=>$document->versions()->orderByDesc('id')->get(),
            'distributions'=>DB::table('qdms_document_distributions')->where('document_id',$document->id)->latest('id')->get(),
            'reviews'=>DB::table('qdms_document_reviews')->where('document_id',$document->id)->latest('id')->get(),
            'members'=>$this->members($system), 'manager'=>$this->isManager($system),
            'currentPublished'=>$document->versions()->where('status','published')->orderByDesc('id')->first(),
        ]);
    }
    public function distribute(Request $request,System $system,Document $document)
    {
        QdmsControl::manager($system);$this->owns($system,$document);
        $v=$request->validate([
            'recipient_user_id'=>'nullable|integer|min:1',
            'recipient_label'=>'nullable|string|max:180',
            'point_of_use'=>'required|string|max:180',
            'channel'=>['required',Rule::in(['digital','printed'])],
            'notes'=>'nullable|string|max:2000',
        ]);
        if (empty($v['recipient_user_id']) && empty($v['recipient_label'])) {
            throw ValidationException::withMessages(['recipient_label'=>'Kullanıcı veya alıcı adı gerekli.']);
        }
        if (!empty($v['recipient_user_id'])) {
            $memberIds=$this->members($system)->pluck('id')->map(fn($x)=>(int)$x)->all();
            abort_unless(in_array((int)$v['recipient_user_id'],$memberIds,true),422,'Alıcı bu KYS üyesi değil.');
        }
        $version=$this->currentPublished($document);
        // An already published revision remains valid while the next revision is a draft.
        abort_unless(is_array($version->content) && QdmsContentIntegrity::matches($version->content,$version->content_sha256),409);
        $id=DB::transaction(function()use($system,$document,$version,$v){
            $id=DB::table('qdms_document_distributions')->insertGetId([
                'system_id'=>$system->id,'document_id'=>$document->id,'version_id'=>$version->id,
                'recipient_user_id'=>$v['recipient_user_id']??null,'recipient_label'=>$v['recipient_label']??null,
                'point_of_use'=>$v['point_of_use'],'channel'=>$v['channel'],'status'=>'active',
                'delivered_at'=>now(),'delivered_by'=>auth()->id(),'notes'=>$v['notes']??null,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            QdmsControl::audit($system,'distribution',$id,'distribution_created',array_merge($v,['version_id'=>$version->id]));
            return $id;
        });
        return back()->with('success','Güncel sürüm dağıtım listesine eklendi (#'.$id.').');
    }
    public function acknowledge(System $system,Document $document,int $distribution)
    {
        QdmsAccess::check($system);$this->owns($system,$document);
        DB::transaction(function()use($system,$document,$distribution){
            $d=DB::table('qdms_document_distributions')->where('id',$distribution)->where('system_id',$system->id)
                ->where('document_id',$document->id)->lockForUpdate()->first();
            abort_unless($d,404);
            abort_unless($d->status==='active' && $d->recipient_user_id && (int)$d->recipient_user_id === (int)auth()->id(),403);
            abort_unless(!$d->acknowledged_at,409,'Teslim teyidi daha önce yapılmış.');
            DB::table('qdms_document_distributions')->where('id',$distribution)->update(['acknowledged_at'=>now(),'updated_at'=>now()]);
            QdmsControl::audit($system,'distribution',$distribution,'distribution_acknowledged',['recipient_user_id'=>auth()->id()]);
        });
        return back()->with('success','Teslim teyidi kaydedildi.');
    }
    public function withdraw(Request $request,System $system,Document $document,int $distribution)
    {
        QdmsControl::manager($system);$this->owns($system,$document);
        $v=$request->validate(['reason'=>'required|string|min:5|max:1000']);
        DB::transaction(function()use($system,$document,$distribution,$v){
            $d=DB::table('qdms_document_distributions')->where('id',$distribution)->where('system_id',$system->id)
                ->where('document_id',$document->id)->lockForUpdate()->first();
            abort_unless($d,404);abort_unless($d->status==='active',409);
            DB::table('qdms_document_distributions')->where('id',$distribution)->update([
                'status'=>'withdrawn','withdrawn_at'=>now(),'withdrawn_by'=>auth()->id(),'updated_at'=>now(),
            ]);
            QdmsControl::audit($system,'distribution',$distribution,'distribution_withdrawn',['reason'=>$v['reason']]);
        });
        return back()->with('success','Dağıtım geri çekildi.');
    }
    public function reviewSchedule(Request $request,System $system,Document $document)
    {
        QdmsControl::manager($system);$this->owns($system,$document);
        $v=$request->validate(['due_date'=>'required|date','assigned_user_id'=>'nullable|integer|min:1']);
        if (!empty($v['assigned_user_id'])) abort_unless($this->members($system)->pluck('id')->contains((int)$v['assigned_user_id']),422);
        $version=$this->currentPublished($document);
        $id=DB::transaction(function()use($system,$document,$version,$v){
            DB::table('qdms_document_reviews')->where('document_id',$document->id)->where('status','pending')
                ->update(['status'=>'rescheduled','updated_at'=>now()]);
            $id=DB::table('qdms_document_reviews')->insertGetId([
                'system_id'=>$system->id,'document_id'=>$document->id,'version_id'=>$version->id,
                'due_date'=>$v['due_date'],'assigned_user_id'=>$v['assigned_user_id']??null,
                'status'=>'pending','created_at'=>now(),'updated_at'=>now(),
            ]);
            QdmsControl::audit($system,'review',$id,'review_scheduled',['version_id'=>$version->id,'due_date'=>$v['due_date']]);
            return $id;
        });
        return back()->with('success','Gözden geçirme planlandı.');
    }
    public function reviewComplete(Request $request,System $system,Document $document,int $review)
    {
        QdmsAccess::check($system);$this->owns($system,$document);
        $v=$request->validate([
            'decision'=>['required',Rule::in(['no_change','revision_required','withdraw_required'])],
            'notes'=>'required|string|min:5|max:3000',
        ]);
        DB::transaction(function()use($system,$document,$review,$v){
            $r=DB::table('qdms_document_reviews')->where('id',$review)->where('system_id',$system->id)
                ->where('document_id',$document->id)->lockForUpdate()->first();
            abort_unless($r,404); abort_unless($r->status==='pending',409);
            abort_unless($this->isManager($system) || ($r->assigned_user_id && (int)$r->assigned_user_id===(int)auth()->id()),403);
            DB::table('qdms_document_reviews')->where('id',$review)->update([
                'status'=>'completed','decision'=>$v['decision'],'notes'=>$v['notes'],
                'completed_by'=>auth()->id(),'completed_at'=>now(),'updated_at'=>now(),
            ]);
            QdmsControl::audit($system,'review',$review,'review_completed',$v);
        });
        return back()->with('success','Gözden geçirme sonucu kaydedildi.');
    }
    public function externalStore(Request $request,System $system)
    {
        QdmsControl::manager($system);
        $v=$request->validate([
            'reference_no'=>['required','string','max:100',Rule::unique('qdms_external_documents','reference_no')->where('system_id',$system->id)],
            'title'=>'required|string|max:255','issuer'=>'nullable|string|max:180','edition'=>'nullable|string|max:100',
            'source_url'=>'nullable|url|max:2048','effective_date'=>'nullable|date','review_due_date'=>'nullable|date',
            'notes'=>'nullable|string|max:3000',
            'file'=>'nullable|file|mimes:pdf|max:10240',
        ]);
        if (!$request->hasFile('file') && empty($v['source_url'])) {
            throw ValidationException::withMessages(['file'=>'Kontrollü PDF dosyası veya kaynak bağlantısı gerekli.']);
        }
        $id=DB::transaction(function ()use($system,$v,$request){
            $assetId=null;
            if ($request->hasFile('file')) {
                $file=$request->file('file');
                $bytes=file_get_contents($file->getRealPath());
                $path='qdms/external/'.$system->id.'/'.Str::uuid().'.pdf';
                Storage::disk('local')->put($path,$bytes);
                $assetId=DB::table('qdms_assets')->insertGetId([
                    'system_id'=>$system->id,'kind'=>'external_document','disk'=>'local',
                    'path'=>$path,'original_name'=>$file->getClientOriginalName(),
                    'mime_type'=>'application/pdf','size_bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),
                    'visibility'=>'private','uploaded_by'=>auth()->id(),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
            $id=DB::table('qdms_external_documents')->insertGetId([
                'system_id'=>$system->id,'reference_no'=>$v['reference_no'],'title'=>$v['title'],
                'issuer'=>$v['issuer']??null,'edition'=>$v['edition']??null,'source_url'=>$v['source_url']??null,
                'effective_date'=>$v['effective_date']??null,'review_due_date'=>$v['review_due_date']??null,
                'owner_user_id'=>auth()->id(),'asset_id'=>$assetId,'status'=>'pending','notes'=>$v['notes']??null,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('qdms_external_document_versions')->insert([
                'external_document_id'=>$id,'version_no'=>1,'edition'=>$v['edition']??null,
                'source_url'=>$v['source_url']??null,'asset_id'=>$assetId,
                'status'=>'pending','registered_by'=>auth()->id(),'created_at'=>now(),'updated_at'=>now(),
            ]);
            QdmsControl::audit($system,'external_document',$id,'external_document_registered', ['reference_no'=>$v['reference_no'],'asset_id'=>$assetId]);
            return $id;
        });
        return back()->with('success','Dış kaynaklı doküman kaydedildi; sürüm doğrulaması bekleniyor (#'.$id.').');
    }
    public function externalRevision(Request $request,System $system,int $external)
    {
        QdmsControl::manager($system);
        $v=$request->validate([
            'edition'=>'required|string|max:100',
            'source_url'=>'nullable|url|max:2048',
            'file'=>'nullable|file|mimes:pdf|max:10240',
        ]);
        if (!$request->hasFile('file') && empty($v['source_url'])) {
            throw ValidationException::withMessages(['file'=>'Yeni sürüm için PDF veya kaynak bağlantısı gerekli.']);
        }
        DB::transaction(function()use($system,$external,$request,$v){
            $row=DB::table('qdms_external_documents')->where('id',$external)->where('system_id',$system->id)
                ->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($row,404);
            $pending=DB::table('qdms_external_document_versions')->where('external_document_id',$external)->where('status','pending')->exists();
            abort_unless(!$pending,409,'Önce bekleyen sürümü doğrulayın veya reddedin.');
            $assetId=null;
            if ($request->hasFile('file')) {
                $file=$request->file('file');$bytes=file_get_contents($file->getRealPath());
                $path='qdms/external/'.$system->id.'/'.Str::uuid().'.pdf';
                Storage::disk('local')->put($path,$bytes);
                $assetId=DB::table('qdms_assets')->insertGetId([
                    'system_id'=>$system->id,'kind'=>'external_document','disk'=>'local','path'=>$path,
                    'original_name'=>$file->getClientOriginalName(),'mime_type'=>'application/pdf',
                    'size_bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),
                    'visibility'=>'private','uploaded_by'=>auth()->id(),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
            $number=(int)DB::table('qdms_external_document_versions')->where('external_document_id',$external)->max('version_no')+1;
            DB::table('qdms_external_document_versions')->insert([
                'external_document_id'=>$external,'version_no'=>$number,'edition'=>$v['edition'],
                'asset_id'=>$assetId,'source_url'=>$v['source_url']??null,'status'=>'pending',
                'registered_by'=>auth()->id(),'created_at'=>now(),'updated_at'=>now(),
            ]);
            QdmsControl::audit($system,'external_document',$external,'external_revision_registered',['new_version_no'=>$number,'edition'=>$v['edition']]);
        });
        return back()->with('success','Dış doküman yeni baskısı kontrol için kaydedildi. Eski onaylı baskı kullanımda kalır.');
    }
    public function externalVerify(Request $request,System $system,int $external)
    {
        QdmsControl::manager($system);
        $v=$request->validate([
            'action'=>['required',Rule::in(['activate','obsolete','reject'])],
            'reason'=>'required|string|min:5|max:1000',
        ]);
        DB::transaction(function()use($system,$external,$v){
            $doc=DB::table('qdms_external_documents')->where('system_id',$system->id)
                ->whereNull('deleted_at')->where('id',$external)->lockForUpdate()->first();
            abort_unless($doc,404);
            $versions=DB::table('qdms_external_document_versions')->where('external_document_id',$external);
            if (in_array($v['action'],['activate','reject'],true)) {
                $pending=(clone $versions)->where('status','pending')->orderByDesc('version_no')->first();
                abort_unless($pending,409,'Kontrol bekleyen yeni sürüm bulunmuyor.');
                $newStatus=$v['action']==='activate'?'active':'rejected';
                if ($newStatus==='active') {
                    (clone $versions)->where('status','active')->update(['status'=>'obsolete','updated_at'=>now()]);
                    DB::table('qdms_external_documents')->where('id',$external)->update([
                        'status'=>'active','edition'=>$pending->edition,'asset_id'=>$pending->asset_id,
                        'source_url'=>$pending->source_url,'verified_by'=>auth()->id(),
                        'verified_at'=>now(),'updated_at'=>now(),
                    ]);
                } elseif ($doc->status==='pending') {
                    DB::table('qdms_external_documents')->where('id',$external)->update(['status'=>'rejected','updated_at'=>now()]);
                }
                DB::table('qdms_external_document_versions')->where('id',$pending->id)->update([
                    'status'=>$newStatus,'verified_by'=>auth()->id(),'verified_at'=>now(),
                    'verification_note'=>$v['reason'],'updated_at'=>now(),
                ]);
            } else {
                (clone $versions)->where('status','active')->update(['status'=>'obsolete','updated_at'=>now()]);
                DB::table('qdms_external_documents')->where('id',$external)->update([
                    'status'=>'obsolete','verified_by'=>auth()->id(),'verified_at'=>now(),'updated_at'=>now(),
                ]);
            }
            QdmsControl::audit($system,'external_document',$external,'external_document_'.$v['action'],['reason'=>$v['reason']]);
        });
        return back()->with('success','Dış kaynaklı doküman sürümü kontrol edildi.');
    }
    public function externalFile(System $system,int $external,int $version=0)
    {
        QdmsAccess::check($system);
        $record=DB::table('qdms_external_documents')->where('system_id',$system->id)
            ->whereNull('deleted_at')->where('id',$external)->first();
        abort_unless($record,404);
        $v=($version ? DB::table('qdms_external_document_versions')->where('id',$version)
                ->where('external_document_id',$external)->first()
            : DB::table('qdms_external_document_versions')->where('external_document_id',$external)
                ->where('status','active')->orderByDesc('version_no')->first());
        abort_unless($v && $v->asset_id,404);
        abort_unless($v->status==='active' || $this->isManager($system),403);
        $asset=Asset::where('system_id',$system->id)->findOrFail($v->asset_id);
        abort_unless($asset->kind==='external_document' && Storage::disk($asset->disk)->exists($asset->path),404);
        $bytes=Storage::disk($asset->disk)->get($asset->path);
        abort_unless(hash_equals((string)$asset->sha256,hash('sha256',$bytes)),409,'Dosya bütünlüğü uyuşmuyor.');
        return response($bytes,200,[
            'Content-Type'=>'application/pdf',
            'Content-Disposition'=>'attachment; filename="'.($v->status==='active'?'KONTROLLU_':'ARSIV_').'qdms-external-v'.$v->version_no.'.pdf"',
            'Cache-Control'=>'private, no-store, max-age=0',
            'X-QDMS-Revision-Status'=>$v->status,
            'X-Content-Type-Options'=>'nosniff',
        ]);
    }
    public function externalArchive(Request $request,System $system,int $external)
    {
        QdmsControl::manager($system);
        $v=$request->validate(['reason'=>'required|string|min:5|max:1000']);
        $row=DB::table('qdms_external_documents')->where('id',$external)->where('system_id',$system->id)->whereNull('deleted_at')->first();
        abort_unless($row,404);
        DB::table('qdms_external_documents')->where('id',$external)->update([
            'status'=>'obsolete','deleted_at'=>now(),'updated_at'=>now(),
        ]);
        QdmsControl::audit($system,'external_document',$external,'external_document_archived',['reason'=>$v['reason']]);
        return back()->with('success','Dış doküman arşivlendi. Dosya saklandı.');
    }

    public function matrix(System $system)
    {
        QdmsAccess::check($system);
        $stats=[
            'documents'=>DB::table('qdms_documents')->where('system_id',$system->id)->whereNull('deleted_at')->count(),
            'published'=>DB::table('qdms_documents')->where('system_id',$system->id)->whereNull('deleted_at')->where('status','published')->count(),
            'workflow'=>DB::table('qdms_workflows')->where('system_id',$system->id)->where('is_active',1)->count(),
            'distributions'=>DB::table('qdms_document_distributions')->where('system_id',$system->id)->where('status','active')->count(),
            'overdue'=>DB::table('qdms_document_reviews')->where('system_id',$system->id)->where('status','pending')->where('due_date','<',now()->toDateString())->count(),
            'reviews'=>DB::table('qdms_document_reviews')->where('system_id',$system->id)->count(),
            'external'=>DB::table('qdms_external_documents')->where('system_id',$system->id)->whereNull('deleted_at')->where('status','active')->count(),
            'retention'=>DB::table('qdms_retention_policies')->where('system_id',$system->id)->where('active',1)->count(),
            'audit'=>DB::table('qdms_audit_logs')->where('system_id',$system->id)->count(),
            'members'=>DB::table('qdms_members')->where('system_id',$system->id)->count(),
        ];
        return view('qdms.control.matrix',compact('system','stats'));
    }

    public function retentionStore(Request $request,System $system)
    {
        QdmsControl::manager($system);
        $v=$request->validate([
            'record_class'=>'required|string|max:120','retention_months'=>'nullable|integer|min:1|max:1200',
            'basis'=>'required|string|max:1000','storage_location'=>'required|string|max:220',
            'access_class'=>['required',Rule::in(['restricted','internal','confidential'])],
            'backup_control'=>'required|string|max:1000','protection_control'=>'required|string|max:1000',
            'disposal_method'=>'required|string|max:1000',
        ]);
        $v['retention_months']=$v['retention_months']??null;
        DB::transaction(function()use($system,$v){
            $old=DB::table('qdms_retention_policies')->where('system_id',$system->id)->where('record_class',$v['record_class'])->first();
            DB::table('qdms_retention_policies')->updateOrInsert(
                ['system_id'=>$system->id,'record_class'=>$v['record_class']],
                array_merge($v,['active'=>true,'updated_at'=>now()]+($old?[]:['created_at'=>now()]))
            );
            QdmsControl::audit($system,'retention_policy',$old?->id,'retention_policy_saved',$v);
        });
        return back()->with('success','Saklama politikası kaydedildi.');
    }
}
