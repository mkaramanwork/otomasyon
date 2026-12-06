<?php
namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\{Document,System};
use App\Support\{QdmsAccess,QdmsContentIntegrity,QdmsControl};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** FR forms are immutable published definitions; each fill becomes a separate qdms_records row. */
class FormRecordController extends Controller
{
    private function form(System $system,Document $document,bool $dynamic=false): array
    {
        QdmsAccess::check($system);
        abort_unless((int)$document->system_id===(int)$system->id,404);
        abort_unless(strtoupper((string)$document->type?->code)==='FR',404,'Bu doküman bir form değildir.');
        $version=$document->versions()->where('status','published')->orderByDesc('id')->first();
        if (!$version || !is_array($version->content)
            || !QdmsContentIntegrity::matches($version->content,$version->content_sha256)) {
            throw ValidationException::withMessages(['form'=>'Formun yayınlı ve bütünlüğü doğrulanmış sürümü bulunamadı.']);
        }
        $blocks=array_values(array_filter($version->content['blocks']??[],fn($b)=>is_array($b)&&($b['type']??'')==='field'));
        if (!$blocks && !($dynamic && \App\Support\QdmsStudioForm::bindings($version->content))) throw ValidationException::withMessages(['form'=>'Bu formda doldurulabilir alan yok.']);
        return [$version,$blocks];
    }
    public function index(System $system,Document $document)
    {
        [$version,$blocks]=$this->form($system,$document,true);
        $versionIds=$document->versions()->pluck('id');
        $query=DB::table('qdms_records')->where('system_id',$system->id)->where('record_type','form_response')
            ->whereNull('deleted_at')->whereIn('document_version_id',$versionIds);
        if(request()->query('export')==='zip'){
            $permissionModule=\App\Support\MkwepAccess::moduleForRoute('qdms.documents.export.pdf');
            if($permissionModule!==null)abort_unless(\App\Support\MkwepAccess::allowed(auth()->user(),$permissionModule,'export'),403);
            $input=request()->validate(['scope'=>'required|in:selected,all','record_ids'=>'nullable|array|max:40','record_ids.*'=>'integer|min:1|distinct']);
            if($input['scope']==='selected'){
                $ids=$input['record_ids']??[];abort_unless(count($ids)>0,422,'Kayıt seçin.');$query->whereIn('id',$ids);
            }
            $rows=$query->orderBy('id')->limit(41)->get();
            abort_unless($rows->count()>0&&$rows->count()<=40,422,'Bir seferde en çok 40 form PDF olarak indirilebilir. Daha az kayıt seçin.');
            if(isset($ids))abort_unless($rows->count()===count($ids),404);
            abort_unless(class_exists(\ZipArchive::class),503,'ZIP uzantısı bulunamadı.');
            $path=tempnam(sys_get_temp_dir(),'qdms_forms_');abort_unless($path,500);
            $zip=new \ZipArchive();if($zip->open($path,\ZipArchive::OVERWRITE)!==true){@unlink($path);abort(500,'ZIP açılamadı.');}
            try{
                foreach($rows as $row){
                    $ver=$document->versions()->where('id',$row->document_version_id)->first();abort_unless($ver,404);
                    $result=app(DocumentExportController::class)->pdf($system,$document,$ver,(int)$row->id);
                    abort_unless($result->getStatusCode()===200&&$result->headers->get('Content-Type')==='application/pdf',422,'PDF oluşturulamadı.');
                    abort_unless($zip->addFromString('FRK-'.(int)$row->id.'.pdf',$result->getContent()),500,'PDF ZIP dosyasına eklenemedi.');
                }
                abort_unless($zip->close(),500,'ZIP yazılamadı.');
            }catch(\Throwable $e){@$zip->close();@unlink($path);throw $e;}
            return response()->download($path,'QDMS_Form_Kayitlari.zip',['Cache-Control'=>'private, no-store'])->deleteFileAfterSend(true);
        }
        $records=$query->orderByDesc('id')->paginate(40);
        return view('qdms.forms.index',compact('system','document','version','records'));
    }
    private function context(array $content): array
    {
        return $content['layout']['page']['form_context']??[];
    }
    private function candidates(System $system,array $ctx): array
    {
        if (!$ctx) return [];
        if(str_starts_with($ctx['source'],'context:') && ($ctx['key']!==\App\Support\QdmsDynamicSourceCatalog::editorContextKey($system,$ctx['source']) || !str_starts_with($ctx['label'],'t0.')||(!empty($ctx['label2'])&&!str_starts_with($ctx['label2'],'t0.'))))throw ValidationException::withMessages(['form'=>'Context icin ana kayit anahtari ve ana kayda ait gorunen alan secin.']);
        $fields=array_values(array_unique(array_filter([$ctx['key'],$ctx['label'],$ctx['label2']??''])));
        $rows=\App\Support\QdmsStudioRead::all($system,$ctx['source'],$fields);
        $out=[];
        foreach($rows as $row){$id=(string)($row[0]??'');if($id===''||strlen($id)>120||isset($out[$id]))throw ValidationException::withMessages(['form'=>'Ana kaynak kimligi bos veya tekrarlaniyor. Benzersiz ana kaynak secin.']);$out[$id]=['id'=>$id,'label'=>(string)($row[array_search($ctx['label'],$fields,true)]??$id),'label2'=>!empty($ctx['label2'])?(string)($row[array_search($ctx['label2'],$fields,true)]??''):''];}
        return array_values($out);
    }
    public function create(System $system,Document $document)
    {
        $dynamic=request()->boolean('qdms_dynamic');
        [$version,$blocks]=$this->form($system,$document,true);
        $dynamic=$dynamic || (bool)\App\Support\QdmsStudioForm::bindings($version->content);
        if (!$dynamic) return view('qdms.forms.fill',compact('system','document','version','blocks'));
        QdmsAccess::check($system,'edit');
        if (\App\Support\QdmsStudioForm::needsAdmin($version->content)) \App\Support\QdmsDynamicSourceCatalog::authorize($system);
        $record=(string)(request()->validate(['qdms_record_id'=>'nullable|string|max:120'])['qdms_record_id']??'');
        $needsRecord=\App\Support\QdmsStudioForm::requiresRecord($version->content);
        $ctx=$this->context($version->content);$choices=$ctx?$this->candidates($system,$ctx):[];
        $requestedModule=request()->query('qdms_module');
        if($requestedModule!==null && (!is_string($requestedModule)||$requestedModule!==($ctx['module']??'')))abort(404,'Form modul atamasi eslesmiyor.');
        $instance=$needsRecord&&$record===''?null:\App\Support\QdmsStudioForm::resolve($system,$version->content,$record);
        return view('qdms.forms.fill',compact('system','document','version','blocks','instance','record','needsRecord','dynamic','ctx','choices'));
    }
    public function store(Request $request,System $system,Document $document)
    {
        QdmsAccess::check($system,'edit');
        $dynamic=$request->boolean('qdms_dynamic');
        [$version,$blocks]=$this->form($system,$document,true);
        $dynamic=$dynamic || (bool)\App\Support\QdmsStudioForm::bindings($version->content);
        $v=$request->validate(['expected_version_id'=>'required|integer','values'=>'nullable|array','qdms_record_id'=>'nullable|string|max:120']);
        if((int)$v['expected_version_id']!==(int)$version->id)
            throw ValidationException::withMessages(['form'=>'Form sürümü değişmiş. Yeniden açıp doldurun.']);
        $ctx=$this->context($version->content);
        if($dynamic&&\App\Support\QdmsStudioForm::needsAdmin($version->content))\App\Support\QdmsDynamicSourceCatalog::authorize($system);
        $batch=$request->validate(['batch_mode'=>'nullable|in:selected,all','batch_ids'=>'nullable|array|max:200','batch_ids.*'=>'string|max:120|distinct']);
        if(!empty($batch['batch_mode'])){
            if(!$dynamic||!$ctx)throw ValidationException::withMessages(['form'=>'Toplu uretim icin ana kaynak tanimlayin.']);
            $ids=array_column($this->candidates($system,$ctx),'id');
            $chosen=$batch['batch_mode']==='all'?$ids:($batch['batch_ids']??[]);
            if(!$chosen||count($chosen)>200||count($chosen)!==count(array_unique($chosen))||array_diff($chosen,$ids))throw ValidationException::withMessages(['form'=>'Gecerli ve benzersiz kayitlar secin.']);
            foreach($blocks as $b)if(!empty($b['required'])&&!in_array($b['source_binding']['record_mode']??null,['active','manual'],true))throw ValidationException::withMessages(['form'=>'Zorunlu manuel alan bulunan formlar tek tek doldurulmalidir.']);
            DB::transaction(function()use($chosen,$system,$document,$version,$blocks){
                foreach($chosen as $id){
                    [$current]=$this->form($system,$document,true);
                    if((int)$current->id!==(int)$version->id)throw ValidationException::withMessages(['form'=>'Form surumu degisti. Toplu kayit iptal edildi.']);
                    $this->saveOne($system,$document,$version,$blocks,true,['qdms_record_id'=>$id]);
                }
            });
            return redirect()->route('qdms.form_records.index',[$system,$document])->with('success',count($chosen).' form kaydi olusturuldu.');
        }
        $id=$this->saveOne($system,$document,$version,$blocks,$dynamic,$v);
        return redirect()->route('qdms.form_records.show',[$system,$id])->with('success','Doldurulan form ayrı bir kayıt olarak saklandı.');
    }
    private function saveOne(System $system,Document $document,$version,array $blocks,bool $dynamic,array $v): int
    {
        $instance=$dynamic?\App\Support\QdmsStudioForm::resolve($system,$version->content,(string)($v['qdms_record_id']??'')):null;
        $answers=[];
        foreach($blocks as $b) {
            $id=(string)$b['id']; $key='values.'.$id;
            $raw=($v['values']??[])[$id]??null;
            if ($instance!==null && array_key_exists($id,$instance['fields'])) {
                $raw=$instance['fields'][$id];
            }
            $required=(bool)($b['required']??false);$kind=$b['field_type']??'text';
            if ($kind==='checkbox') {
                $answers[$id]=in_array($raw,['1',1,true,'on'],true);
                if($required&&!$answers[$id]) throw ValidationException::withMessages([$key=>($b['label']??'Onay kutusu').' zorunludur.']);
            } else {
                if(!is_string($raw)&&$raw!==null) throw ValidationException::withMessages([$key=>'Geçersiz alan.']);
                $value=trim((string)$raw);
                if (strlen($value)>10000) throw ValidationException::withMessages([$key=>'Alan çok uzun.']);
                if($required&&$value==='') throw ValidationException::withMessages([$key=>($b['label']??'Alan').' zorunludur.']);
                if($kind==='number'&&$value!==''&&!is_numeric($value)) throw ValidationException::withMessages([$key=>'Sayı bekleniyor.']);
                if($kind==='date'&&$value!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$value)||!strtotime($value))) throw ValidationException::withMessages([$key=>'Tarih geçersiz.']);
                if($kind==='select'&&$value!==''&&!in_array($value,$b['options']??[],true)) throw ValidationException::withMessages([$key=>'Tanımsız seçim.']);
                $answers[$id]=$value;
            }
        }
        $dynamicSnapshot=null;
        if($instance!==null){
            $filled=$instance['content'];
            foreach($answers as $key=>$value)$filled['values'][$key]=$value;
            $dynamicSnapshot=['record_id'=>$instance['record'],'results'=>$instance['results'],'content'=>$filled,
                'requires_admin'=>\App\Support\QdmsStudioForm::needsAdmin($version->content),
                'sha256'=>QdmsContentIntegrity::hash($filled),'captured_at'=>now()->toIso8601String()];
        }
        $id=DB::transaction(function()use($system,$document,$version,$blocks,$answers,$dynamicSnapshot){
            $id=DB::table('qdms_records')->insertGetId([
                'system_id'=>$system->id,'record_type'=>'form_response','title'=>$document->title,
                'status'=>'completed','owner_user_id'=>auth()->id(),
                'document_version_id'=>$version->id,
                'payload'=>json_encode(['answers'=>$answers],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                'data_snapshot'=>json_encode([
                    'form_document_id'=>$document->id,'doc_no'=>$document->doc_no,'title'=>$document->title,
                    'revision'=>$version->revision_no,'version_id'=>$version->id,
                    'content_sha256'=>$version->content_sha256,
                    'fields'=>array_values(array_map(fn($b)=>array_intersect_key($b,array_flip(['id','label','field_type','options','required'])),$blocks)),
                ]+($dynamicSnapshot===null?[]:['dynamic_form'=>$dynamicSnapshot]),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('qdms_records')->where('id',$id)->update(['record_no'=>'FRK-'.str_pad((string)$id,6,'0',STR_PAD_LEFT)]);
            QdmsControl::audit($system,'form_record',$id,'form_record_created',[
                'form_document_id'=>$document->id,'version_id'=>$version->id]);
            return $id;
        });
        return (int)$id;
    }
    public function show(System $system,int $record)
    {
        QdmsAccess::check($system);
        $row=DB::table('qdms_records')->where('system_id',$system->id)->where('record_type','form_response')
            ->whereNull('deleted_at')->where('id',$record)->first();
        abort_unless($row,404);
        $snapshot=json_decode((string)$row->data_snapshot,true)?:[];
        $payload=json_decode((string)$row->payload,true)?:[];
        if (!empty($snapshot['dynamic_form']['requires_admin']) || (!empty($snapshot['dynamic_form']['content']) && \App\Support\QdmsStudioForm::needsAdmin($snapshot['dynamic_form']['content']))) \App\Support\QdmsDynamicSourceCatalog::authorize($system);
        if (!empty($snapshot['dynamic_form'])) abort_unless(\App\Support\QdmsContentIntegrity::matches($snapshot['dynamic_form']['content']??[],$snapshot['dynamic_form']['sha256']??null),422,'Form kaydı bütünlüğü doğrulanamadı.');
        $document=Document::query()->where('system_id',$system->id)->find($snapshot['form_document_id']??0);
        return view('qdms.forms.show',compact('system','row','snapshot','payload','document'));
    }
}
