<?php
namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\{Document,DocumentType,Template,System};
use App\Support\{QdmsAccess,QdmsContentIntegrity,QdmsControl,QdmsDocumentReferences};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Manual clause outline editor: user owns clause numbers, titles and text. Sources are pinned. */
class ManualOutlineController extends Controller
{
    private function sources(System $system)
    {
        return Document::query()->where('system_id',$system->id)->whereNull('deleted_at')
            ->whereHas('versions',fn($q)=>$q->where('status','published'))
            ->orderBy('doc_no')->get(['id','doc_no','title','status']);
    }
    public function create(System $system)
    {
        QdmsAccess::check($system,'edit');
        return view('qdms.manuals.outline',[
            'system'=>$system,'manual'=>null,'sources'=>$this->sources($system),
            'cfg'=>['name'=>'','doc_no'=>'','manual_type'=>'laboratory','intro'=>'','outline'=>[]],
        ]);
    }
    public function edit(System $system,int $manual)
    {
        QdmsAccess::check($system,'edit');
        $row=DB::table('qdms_manuals')->where('system_id',$system->id)->where('id',$manual)->first();
        abort_unless($row,404,'El kitabı bulunamadı.');
        $cfg=json_decode((string)$row->build_schema,true)?:[];
        abort_unless(is_array($cfg['outline']??null),404,'Bu eski el kitabı tanımı madde editörüyle oluşturulmadı.');
        $cfg['name']=$row->name;$cfg['manual_type']=$row->manual_type;
        $doc=$row->document_id?Document::where('system_id',$system->id)->find($row->document_id):null;
        $cfg['doc_no']=$doc?->doc_no??($cfg['doc_no']??'');
        return view('qdms.manuals.outline',[
            'system'=>$system,'manual'=>$row,'sources'=>$this->sources($system),'cfg'=>$cfg,
        ]);
    }
    public function source(System $system,Document $document)
    {
        QdmsAccess::check($system);
        abort_unless((int)$document->system_id===(int)$system->id,404);
        $v=$document->versions()->where('status','published')->orderByDesc('id')->firstOrFail();
        abort_unless(is_array($v->content) && QdmsContentIntegrity::matches($v->content,$v->content_sha256),409,'Kaynak belge bütünlüğü doğrulanamadı.');
        $content=$v->content;$text=[];
        if(($content['format']??'')==='blocks_v1') {
            foreach($content['blocks']??[] as $b) {
                $kind=$b['type']??'';
                $value=$content['values'][$b['id']??'']??'';
                if($kind==='heading')$text[]=trim((string)($b['number_override']??'').' '.(string)($b['text']??''));
                elseif(in_array($kind,['paragraph','bullet_list','ordered_list','table','field'],true))
                    $text[]=is_scalar($value)?(string)$value:'';
            }
        } else $text[]=(string)($content['text']??'');
        return response()->json([
            'id'=>$document->id,'doc_no'=>$document->doc_no,'title'=>$document->title,
            'revision'=>$v->revision_no,'version_id'=>$v->id,'text'=>(function_exists('mb_substr')?mb_substr(implode("\n\n",$text),0,100000,'UTF-8'):substr(implode("\n\n",$text),0,100000)),
        ])->header('Cache-Control','private, no-store');
    }
    public function save(Request $request,System $system,?int $manual=null)
    {
        QdmsAccess::check($system,'edit');
        $v=$request->validate([
            'manual_type'=>['required',Rule::in(['quality','laboratory','environment','ohs'])],
            'name'=>'required|string|max:255','doc_no'=>'required|string|max:100',
            'intro'=>'nullable|string|max:4000','outline_json'=>'required|string|max:220000',
        ]);
        $outline=json_decode($v['outline_json'],true);
        if(!is_array($outline)||!count($outline)||count($outline)>120)
            throw ValidationException::withMessages(['outline_json'=>'El kitabı en az 1, en fazla 120 maddeden oluşmalı.']);
        $seen=[];$normalized=[];
        foreach($outline as $row) {
            if(!is_array($row))throw ValidationException::withMessages(['outline_json'=>'Madde tanımı geçersiz.']);
            $code=trim((string)($row['code']??''));$title=trim((string)($row['title']??''));
            if(!preg_match('/^\d+(?:\.\d+){0,5}$/D',$code)||isset($seen[$code])||$title===''||strlen($title)>255)
                throw ValidationException::withMessages(['outline_json'=>'Benzersiz madde kodu (ör. 8.3.2) ve başlık zorunludur: '.$code]);
            $seen[$code]=true;
            $body=(string)($row['body']??'');if(strlen($body)>6000)throw ValidationException::withMessages(['outline_json'=>'Madde içeriği 6000 karakteri aşıyor.']);
            $sourceId=(int)($row['source_id']??0);
            $normalized[]=['code'=>$code,'title'=>$title,'body'=>$body,'source_id'=>$sourceId?:null];
        }
        $result=DB::transaction(function()use($system,$v,$normalized,$manual){
            $existing=$manual?DB::table('qdms_manuals')->where('system_id',$system->id)->where('id',$manual)->lockForUpdate()->first():null;
            if($manual&&!$existing)abort(404);
            if($existing && $existing->status==='archived')
                throw ValidationException::withMessages(['outline_json'=>'Arşivdeki el kitabı düzenlenemez.']);
            $doc=$existing?->document_id?Document::where('system_id',$system->id)->lockForUpdate()->findOrFail($existing->document_id):null;
            if($doc && $doc->status!=='draft')
                throw ValidationException::withMessages(['outline_json'=>'El kitabı yayınlı veya onay aşamasında. Dokümanda Yeni Revizyon Başlat işlemini yapın.']);
            if($doc && $doc->doc_no!==$v['doc_no'])
                throw ValidationException::withMessages(['doc_no'=>'Mevcut el kitabının doküman numarası bu editörde değiştirilemez.']);
            if (!$doc && DB::table('qdms_documents')->where('system_id',$system->id)->where('doc_no',$v['doc_no'])->exists())
                throw ValidationException::withMessages(['doc_no'=>'Doküman numarası bu KYS içinde kullanılıyor.']);
            $manualCode=$v['manual_type']==='laboratory'?'LEK':($v['manual_type']==='quality'?'KEK':null);
            if(!$doc){
                $type=$manualCode?DocumentType::where('system_id',$system->id)->where('code',$manualCode)->first():null;
                $template=$type?Template::where('system_id',$system->id)->where('type_id',$type->id)->first():null;
                $doc=Document::create(['system_id'=>$system->id,'type_id'=>$type?->id,'template_id'=>$template?->id,
                    'doc_no'=>$v['doc_no'],'title'=>$v['name'],'status'=>'draft','current_revision'=>0,'created_by'=>auth()->id()]);
            }
            $blocks=[];$values=[];$pins=[];
            $add=function(array $b,?string $value=null)use(&$blocks,&$values){$id=(string)Str::uuid();$blocks[]=array_merge(['id'=>$id,'origin'=>'user'],$b);if($value!==null)$values[$id]=$value;};
            // Manual title is in the controlled document header; no phantom 1. clause.
            if(trim((string)($v['intro']??''))!=='')$add(['type'=>'paragraph'],(string)$v['intro']);
            foreach($normalized as $item){
                $add(['type'=>'heading','text'=>$item['title'],'number_override'=>$item['code'],'level'=>min(4,count(explode('.',$item['code'])))]);
                if(trim($item['body'])!=='')$add(['type'=>'paragraph'],$item['body']);
                if($item['source_id']){
                    $source=Document::where('system_id',$system->id)->whereNull('deleted_at')->findOrFail($item['source_id']);
                    if((int)$source->id===(int)$doc->id)throw ValidationException::withMessages(['outline_json'=>'El kitabı kendisine referans veremez.']);
                    $src=$source->versions()->where('status','published')->orderByDesc('id')->first();
                    if(!$src||!is_array($src->content)||!QdmsContentIntegrity::matches($src->content,$src->content_sha256))
                        throw ValidationException::withMessages(['outline_json'=>'Kaynak yayında değil veya bütünlüğü doğrulanmadı: '.$source->doc_no]);
                    $pins[$source->id]=['version_id'=>$src->id,'revision'=>$src->revision_no,
                        'sha256'=>$src->content_sha256,'doc_no'=>$source->doc_no,'clause'=>$item['code']];
                    $add(['type'=>'paragraph'],'İlgili prosedür: @{'.$source->id.'}');
                }
            }
            $content=['format'=>'blocks_v1','blocks'=>$blocks,'values'=>$values,'manual_outline'=>$normalized,'manual_sources'=>$pins,
                'document_meta'=>['doc_no_snapshot'=>$doc->doc_no,'title_snapshot'=>$v['name'],'revision_mode'=>'auto']];
            $references=QdmsDocumentReferences::resolve($system,$content,$doc->id);
            $last=$doc->versions()->orderByDesc('id')->first();
            $revision=$last?(int)$last->revision_no:0;
            $version=$doc->versions()->create(['template_version_id'=>null,'revision_no'=>$revision,
                'draft_iteration'=>$last?((int)$last->draft_iteration+1):1,'status'=>'draft',
                'content'=>$content,'created_by'=>auth()->id(),'change_reason'=>'Kullanıcı madde ağacından el kitabı taslağı',
                'content_sha256'=>QdmsContentIntegrity::hash($content)]);
            QdmsDocumentReferences::store($version,$references);
            // Pin all linked source versions, not a moving latest pointer.
            foreach($pins as $sourceId=>$pin){DB::table('qdms_document_references')->where('source_version_id',$version->id)
                ->where('target_document_id',$sourceId)->update(['reference_mode'=>'pinned','target_version_id'=>$pin['version_id']]);}
            $schema=['doc_no'=>$doc->doc_no,'intro'=>$v['intro']??'','outline'=>$normalized];
            if($existing) {
                DB::table('qdms_manuals')->where('id',$existing->id)->update(['manual_type'=>$v['manual_type'],'name'=>$v['name'],
                    'build_schema'=>json_encode($schema,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                    'source_version_map'=>json_encode($pins,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                    'updated_at'=>now()]); $manualId=$existing->id;
            } else {
                $manualId=DB::table('qdms_manuals')->insertGetId(['system_id'=>$system->id,'document_id'=>$doc->id,
                    'manual_type'=>$v['manual_type'],'name'=>$v['name'],'status'=>'draft',
                    'build_schema'=>json_encode($schema,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                    'source_version_map'=>json_encode($pins,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                    'created_at'=>now(),'updated_at'=>now()]);
            }
            $doc->update(['title'=>$v['name']]);
            QdmsControl::audit($system,'manual',$manualId,'manual_compiled',[
                'version_id'=>$version->id,'outline_count'=>count($normalized),'pinned_source_count'=>count($pins)]);
            return $doc;
        });
        return redirect()->route('qdms.documents.show',[$system,$result])->with('success','El kitabı madde ağacı taslağa kaydedildi. Yayınlamak için normal onay akışı gerekir.');
    }
}
