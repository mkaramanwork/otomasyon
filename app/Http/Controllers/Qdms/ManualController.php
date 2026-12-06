<?php
namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\{System, Document};
use App\Support\{QdmsAccess,QdmsControl,QdmsContentIntegrity};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManualController extends Controller
{
    public function index(System $system)
    {
        QdmsAccess::check($system);
        $manuals=DB::table('qdms_manuals')->where('system_id',$system->id)->orderBy('manual_type')->get();
        $sources=Document::where('system_id',$system->id)->whereHas('versions', fn($q) => $q->where('status','published'))->orderBy('doc_no')->get()
            ->filter(fn($d) => $d->versions()->where('status','published')->exists());
        $published=[];
        foreach ($sources as $doc) {
            $version=$doc->versions()->where('status','published')->latest('id')->first();
            $published[$doc->id]=$version?->id;
        }
        return view('qdms.manuals.index',[
            'system'=>$system,'manuals'=>$manuals,'sources'=>$sources,'published'=>$published,
            'canEdit'=>QdmsAccess::can($system,'edit'),
        ]);
    }
    public function store(Request $request,System $system)
    {
        QdmsAccess::check($system,'edit');
        $v=$request->validate([
            'manual_type'=>['required',Rule::in(['quality','laboratory','environment','ohs'])],
            'name'=>'required|string|max:255',
            'doc_no'=>['required','string','max:100',Rule::unique('qdms_documents','doc_no')->where('system_id',$system->id)],
            'sources'=>'required|array|min:1|max:40','sources.*'=>'required|integer|min:1',
            'intro'=>'nullable|string|max:4000',
            'clauses'=>'nullable|array','clauses.*'=>'nullable|string|max:40',
        ]);
        $manualId=DB::transaction(function()use($system,$v){
            $id=DB::table('qdms_manuals')->insertGetId([
                'system_id'=>$system->id,'manual_type'=>$v['manual_type'],'name'=>$v['name'],
                'status'=>'draft','build_schema'=>json_encode([
                    'doc_no'=>$v['doc_no'],'source_document_ids'=>array_values(array_unique(array_map('intval',$v['sources']))),
                    'intro'=>$v['intro']??'',
                    'clause_map'=>$v['clauses']??[],
                ],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            QdmsControl::audit($system,'manual',$id,'manual_created',['manual_type'=>$v['manual_type']]);
            return $id;
        });
        return $this->buildManual($system,$manualId);
    }
    public function rebuild(System $system,int $manual)
    {
        QdmsAccess::check($system,'edit');
        return $this->buildManual($system,$manual);
    }
    private function buildManual(System $system,int $manualId)
    {
        $document=DB::transaction(function()use($system,$manualId){
            $manual=DB::table('qdms_manuals')->where('id',$manualId)->where('system_id',$system->id)->lockForUpdate()->first();
            abort_unless($manual,404);
            abort_unless($manual->status!=='archived',409,'Arşivdeki el kitabı derlenemez.');
            $schema=json_decode($manual->build_schema ?? '{}',true) ?: [];
            $ids=array_values(array_unique(array_map('intval',$schema['source_document_ids']??[])));
            if (!$ids || count($ids)>40) throw ValidationException::withMessages(['sources'=>'El kitabı için 1-40 kaynak doküman seçin.']);
            $docs=Document::where('system_id',$system->id)->whereIn('id',$ids)->get()->keyBy('id');
            // Order manual sources by numeric clause, then document number. Unmapped sources last.
            $map = is_array($schema['clause_map'] ?? null) ? $schema['clause_map'] : [];
            foreach ($ids as $sourceId) {
                $clause=trim((string)($map[$sourceId]??''));
                if ($clause !== '' && !preg_match('/^\d+(?:\.\d+){0,5}$/', $clause)) {
                    throw ValidationException::withMessages(['clauses'=>'Madde kodunu 8.3.2 biçiminde girin (#'.$sourceId.').']);
                }
            }
            usort($ids, static function($a,$b)use($map,$docs){
                $ca=trim((string)($map[$a]??'')); $cb=trim((string)($map[$b]??''));
                if ($ca==='' && $cb!=='') return 1;
                if ($cb==='' && $ca!=='') return -1;
                $na=$ca!==''?array_map('intval',explode('.',$ca)):[];
                $nb=$cb!==''?array_map('intval',explode('.',$cb)):[];
                for($i=0;$i<max(count($na),count($nb));$i++) {
                    $diff=($na[$i]??-1)<=>($nb[$i]??-1);if($diff!==0)return $diff;
                }
                return strnatcasecmp((string)($docs->get($a)?->doc_no??''),(string)($docs->get($b)?->doc_no??''));
            });
            $clausesForDocs=array_map(fn($docId)=>trim((string)($map[$docId]??'')),$ids);
            $clauseTotals=array_count_values(array_filter($clausesForDocs,fn($x)=>$x!==''));
            foreach ($clauseTotals as $code=>$count) {
                if ($count > 1) throw ValidationException::withMessages(['clauses'=>'Aynı madde kodu birden fazla kaynağa atanamaz: '.$code]);
            }
            $clauseUsed=[];
            $blocks=[];$values=[];$pinned=[];
            $add=function(array $block,?string $value=null)use(&$blocks,&$values){
                $id=(string)Str::uuid();
                $block['id']=$id;$block['origin']='user';
                $blocks[]=$block;
                if ($value!==null) $values[$id]=$value;
            };
            $add(['type'=>'heading','level'=>1,'text'=>$manual->name]);
            if (trim((string)($schema['intro']??''))!=='') $add(['type'=>'paragraph'],(string)$schema['intro']);
            foreach($ids as $id){
                $src=$docs->get($id);
                if (!$src || !$src->versions()->where('status','published')->exists()) throw ValidationException::withMessages(['sources'=>'Kaynaklardan biri artık yayında değil (#'.$id.').']);
                if ((int)$manual->document_id===(int)$src->id && $manual->document_id) throw ValidationException::withMessages(['sources'=>'El kitabı kendisini kaynak olarak kullanamaz.']);
                $v=$src->versions()->where('status','published')->orderByDesc('id')->first();
                if (!$v || !is_array($v->content) || !QdmsContentIntegrity::matches($v->content,$v->content_sha256)) {
                    throw ValidationException::withMessages(['sources'=>'Yayınlı kaynak bütünlük kontrolünden geçemedi: '.$src->doc_no]);
                }
                $clause=trim((string)($schema['clause_map'][$id]??''));
                $sectionNo=$clause;
                if($clause!=='') {
                    $clauseUsed[$clause]=($clauseUsed[$clause]??0)+1;
                    if(($clauseTotals[$clause]??0)>1) $sectionNo=$clause.'.'.$clauseUsed[$clause];
                }
                $pinned[$id]=['version_id'=>$v->id,'revision'=>$v->revision_no,'sha256'=>$v->content_sha256,'doc_no'=>$src->doc_no,'clause'=>$clause,'section_number'=>$sectionNo];
                $section=['type'=>'heading','level'=>($sectionNo !== '' ? min(4,count(explode('.',$sectionNo))) : 2),'text'=>$src->doc_no.' — '.$src->title];
                if($sectionNo!=='') $section['number_override']=$sectionNo;
                $add($section);
                $subNums=[0,0,0,0];
                $body=$v->content;
                if (($body['format']??'')==='blocks_v1') {
                    foreach(($body['blocks']??[]) as $b){
                        if (!is_array($b)) continue;
                        $type=(string)($b['type']??'');
                        if (!in_array($type,['heading','paragraph','bullet_list','ordered_list','table','field','divider','page_break'],true)) continue;
                        $new=$b;
                        if ($type==='heading') {
                            $oldLevel=max(1,min(4,(int)($b['level']??1)));
                            $new['level']=min(4,($sectionNo !== '' ? count(explode('.',$sectionNo)) : 2)+$oldLevel);
                            for ($k=0; $k<$oldLevel-1; $k++) if ($subNums[$k]===0) $subNums[$k]=1;
                            $subNums[$oldLevel-1]++;
                            for($k=$oldLevel;$k<4;$k++) $subNums[$k]=0;
                            if ($clause !== '') {
                                $suffix=implode('.',array_slice($subNums,0,$oldLevel));
                                // Clause number explicitly pins the section number; do not re-number it globally.
                                $new['number_override']=$sectionNo.'.'.$suffix;
                            } else unset($new['number_override']);
                        }
                        unset($new['id']);
                        $raw=$body['values'][$b['id']??'']??'';
                        $add($new,is_scalar($raw)?(string)$raw:'');
                    }
                } else {
                    $add(['type'=>'paragraph'],(string)($body['text']??''));
                }
            }
            $doc=$manual->document_id ? Document::where('system_id',$system->id)->findOrFail($manual->document_id) : null;
            if ($doc && !in_array($doc->status,['draft','published'],true)) {
                throw ValidationException::withMessages(['manual'=>'El kitabı kontrol/onay aşamasında. Önce iş akışını tamamlayın veya düzeltmeye iade edin.']);
            }
            if (!$doc) {
                $manualCode=($manual->manual_type==='quality' ? 'KEK' : ($manual->manual_type==='laboratory' ? 'LEK' : null));
                $manualType=$manualCode ? \App\Models\Qdms\DocumentType::where('system_id',$system->id)->where('code',$manualCode)->first() : null;
                $manualTemplate=$manualType ? \App\Models\Qdms\Template::where('system_id',$system->id)->where('type_id',$manualType->id)->where('code','QDMS-BASE-'.$manualCode)->first() : null;
                $doc=Document::create([
                    'system_id'=>$system->id,'type_id'=>$manualType?->id,'template_id'=>$manualTemplate?->id,
                    'doc_no'=>$schema['doc_no'],'title'=>$manual->name,'status'=>'draft',
                    'current_revision'=>0,'created_by'=>auth()->id(),
                ]);
            }
            if ($doc && $doc->title !== $manual->name) {
                $doc->update(['title'=>$manual->name]);
            }
            $last=$doc->versions()->orderByDesc('id')->first();
            $revision=$last ? ((int)$last->revision_no+($doc->status==='published'?1:0)) : 0;
            $iteration=$last && $doc->status==='draft' ? ((int)$last->draft_iteration+1) : 1;
            $content=[
                'format'=>'blocks_v1','blocks'=>$blocks,'values'=>$values,
                'document_meta'=>[
                    'doc_no_snapshot'=>$doc->doc_no,'title_snapshot'=>$doc->title,
                    'department'=>'Kalite Yönetimi','revision_mode'=>'auto',
                ],
                'manual_sources'=>$pinned,
            ];
            $generated=$doc->versions()->create([
                'template_version_id'=>null,'revision_no'=>$revision,'draft_iteration'=>$iteration,
                'status'=>'draft','content'=>$content,'created_by'=>auth()->id(),
                'change_reason'=>'El kitabı kaynaklarından kontrollü taslak derlemesi',
                'content_sha256'=>QdmsContentIntegrity::hash($content),
            ]);
            foreach($pinned as $sourceId=>$pin){
                DB::table('qdms_document_references')->insert([
                    'source_version_id'=>$generated->id,'target_document_id'=>$sourceId,
                    'target_version_id'=>$pin['version_id'],'reference_mode'=>'pinned',
                    'display_label'=>$pin['doc_no'],'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
            $doc->update(['status'=>'draft']);
            DB::table('qdms_manuals')->where('id',$manualId)->update([
                'document_id'=>$doc->id,'source_version_map'=>json_encode($pinned,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                'status'=>'draft','updated_at'=>now(),
            ]);
            QdmsControl::audit($system,'manual',$manualId,'manual_compiled',[
                'document_id'=>$doc->id,'version_id'=>$generated->id,'source_version_ids'=>array_column($pinned,'version_id'),
            ]);
            return $doc;
        });
        return redirect()->route('qdms.documents.show',[$system,$document])->with('success','El kitabı taslağı derlendi. Yayınlamak için onay akışını tamamlayın.');
    }
    public function configure(Request $request, System $system, int $manual)
    {
        QdmsAccess::check($system,'edit');
        $v=$request->validate([
            'name'=>'required|string|max:255',
            'intro'=>'nullable|string|max:4000',
            'sources'=>'required|array|min:1|max:40',
            'sources.*'=>'required|integer|min:1',
            'clauses'=>'nullable|array','clauses.*'=>'nullable|string|max:40',
        ]);
        $row=DB::table('qdms_manuals')->where('id',$manual)->where('system_id',$system->id)->first();
        abort_unless($row,404);
        abort_unless($row->status!=='archived',409);
        if ($row->document_id) {
            $doc=Document::where('system_id',$system->id)->findOrFail($row->document_id);
            abort_unless(in_array($doc->status,['draft','published'],true),409,'İş akışı devam eden el kitabı yapılandırılamaz.');
        }
        $old=json_decode($row->build_schema??'{}',true)?:[];
        $schema=[
            'doc_no'=>$old['doc_no']??'',
            'intro'=>$v['intro']??'',
            'source_document_ids'=>array_values(array_unique(array_map('intval',$v['sources']))),
            'clause_map'=>$v['clauses']??[],
        ];
        DB::table('qdms_manuals')->where('id',$manual)->update([
            'name'=>$v['name'],
            'build_schema'=>json_encode($schema,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
            'updated_at'=>now(),
        ]);
        QdmsControl::audit($system,'manual',$manual,'manual_sources_updated',$schema,$old);
        return $this->buildManual($system,$manual);
    }

    public function archive(System $system,int $manual)
    {
        QdmsControl::manager($system);
        $row=DB::table('qdms_manuals')->where('id',$manual)->where('system_id',$system->id)->first();
        abort_unless($row,404);
        DB::table('qdms_manuals')->where('id',$manual)->update(['status'=>'archived','updated_at'=>now()]);
        QdmsControl::audit($system,'manual',$manual,'manual_archived');
        return back()->with('success','El kitabı tanımı arşivlendi. Doküman geçmişi korundu.');
    }
}
