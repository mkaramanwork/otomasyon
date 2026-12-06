<?php

namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\{System, Document, Template, TemplateVersion, DocumentVersion};
use App\Support\{QdmsAccess, QdmsTemplateSchema, QdmsDocumentReferences, QdmsDocumentMetadata, QdmsDocumentStructure, QdmsWorkflow, QdmsContentIntegrity, QdmsDocumentControl, QdmsControl, QdmsSourceChangeReview, QdmsDynamicAutoSync, QdmsDynamicSourceCatalog};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DocumentController extends Controller
{
    private function belongs(System $system, Document $document): void
    {
        abort_unless((int)$document->system_id === (int)$system->id,404);
    }

    public function index(System $system)
    {
        QdmsAccess::check($system);
        if (request()->query('section')==='filled_forms') {
            $documents = $system->documents()->with(['type','latestVersion'])->latest()->get();
        $formAssignments=[];
        if (QdmsAccess::can($system,'edit')) {
            $ids=$documents->filter(static fn($doc)=>strtoupper((string)($doc->type?->code??''))==='FR')->pluck('id');
            $published=DocumentVersion::query()->whereIn('document_id',$ids)->where('status','published')
                ->whereRaw("id = (SELECT MAX(pv.id) FROM qdms_document_versions pv WHERE pv.document_id=qdms_document_versions.document_id AND pv.status=?)",['published'])->get()->keyBy('document_id');
            foreach($documents as $doc){
                $v=$published->get($doc->id);$content=$v?->content;
                if(!is_array($content)||empty($content['layout']['page']['form_context'])||!\App\Support\QdmsStudioForm::bindings($content))continue;
                if(!QdmsContentIntegrity::matches($content,$v->content_sha256))continue;
                if(\App\Support\QdmsStudioForm::needsAdmin($content)&&!\App\Support\QdmsStudioRead::dynamicAllowed($system))continue;
                $formAssignments[]=['document'=>$doc,'revision'=>$v->revision_no,'context'=>$content['layout']['page']['form_context']];
            }
        }

            $module=request()->validate(['module'=>'nullable|string|max:100','search'=>'nullable|string|max:120'])['module']??'';
            $search=(string)request()->query('search','');
            $formAssignments=array_values(array_filter($formAssignments,fn($a)=>$module===''||($a['context']['module']??'')===$module));
            $records=DB::table('qdms_records')->where('system_id',$system->id)->where('record_type','form_response')->whereNull('deleted_at');
            // Restrict the operational list to accessible published dynamic forms and their previous revisions.
            $allowedDocs=array_map(static fn($a)=>$a['document']->id,$formAssignments);
            $records->whereIn('document_version_id',DocumentVersion::query()->select('id')->whereIn('document_id',$allowedDocs));
            if($search!=='')$records->where(function($q)use($search){$q->where('record_no','like','%'.$search.'%')->orWhere('title','like','%'.$search.'%');});
            $records=$records->orderByDesc('id')->paginate(40)->withQueryString();
            return response()->view('qdms.forms.center',compact('system','formAssignments','module','search','records'))->header('Cache-Control','no-store');
        }
        // Authorised editors can refresh operational LS/PL rows; approved versions stay immutable.
        // A manual scan always retries source reads before the document comparison.
        $syncSummary = null;
        if ($this->canSyncSources($system)) {
            $syncSummary = QdmsDynamicAutoSync::all($system,
                request()->boolean('check_sources') ? 'Manuel dokuman kaynak kontrolu' : 'Dokuman listesi otomatik kaynaK yenileme');
        }
        $documents = $system->documents()->with(['type','latestVersion'])->latest()->get();
        $sourceStatuses = [];
        foreach ($documents as $doc) {
            $latest = $doc->latestVersion;
            if (!$latest || !is_array($latest->content)) {
                $sourceStatuses[$doc->id] = ['state'=>'unlinked','report'=>[]];
                continue;
            }
            try {
                $report = QdmsSourceChangeReview::report($system, $latest->content);
                $sourceStatuses[$doc->id] = [
                    'state'=>empty($report) ? 'unlinked' : (QdmsSourceChangeReview::errored($report) ? 'error' : (QdmsSourceChangeReview::changed($report) ? 'changed' : 'ok')),
                    'report'=>$report,
                ];
            } catch (\Throwable $e) {
                $sourceStatuses[$doc->id] = ['state'=>'error','report'=>[], 'message'=>$e->getMessage()];
            }
        }
        return response()->view('qdms.documents.index',[
            'sourceStatuses'=>$sourceStatuses,
            'syncSummary'=>$syncSummary,
            'scanTimestamp'=>now()->format('d.m.Y H:i:s'),
            'system'=>$system,
            'documents'=>$documents,
            'archivedDocuments'=>Document::onlyTrashed()->where('system_id',$system->id)->orderByDesc('deleted_at')->get(),
            'canManage'=>(int)$system->owner_user_id===(int)auth()->id() || in_array(DB::table('qdms_members')->where('system_id',$system->id)->where('user_id',auth()->id())->value('role'),['owner','manager'],true),
        ])->header('Cache-Control','no-store, no-cache, must-revalidate, max-age=0');
    }

    private function canSyncSources(System $system): bool
    {
        $user = auth()->user();
        if (!$user || !method_exists($user, 'hasRole') || !$user->hasRole('admin')) return false;
        if ((int)$system->owner_user_id === (int)auth()->id()) return true;
        return in_array(DB::table('qdms_members')->where('system_id', $system->id)
            ->where('user_id', auth()->id())->value('role'), ['owner','manager'], true);
    }

    /** AJAX lookup for @ mentions, scoped to the authenticated member's KYS. */
    public function lookup(Request $request, System $system)
    {
        QdmsAccess::check($system);
        $request->validate(['q'=>'nullable|string|max:100','exclude'=>'nullable|integer|min:1']);
        $query = trim((string) $request->query('q', ''));
        $documents = Document::query()
            ->where('system_id', $system->id)
            ->when($request->integer('exclude') > 0, fn($q) => $q->where('id', '!=', $request->integer('exclude')))
            ->when($query !== '', function ($q) use ($query) {
                $q->where(function ($sub) use ($query) {
                    $sub->where('doc_no', 'like', '%'.$query.'%')
                        ->orWhere('title', 'like', '%'.$query.'%');
                });
            })
            ->orderBy('doc_no')
            ->limit(12)
            ->get(['id', 'doc_no', 'title', 'status']);

        return response()->json(['documents' => $documents])->header('Cache-Control', 'no-store');
    }

    public function create(Request $request,System $system)
    {
        QdmsAccess::check($system,'edit');
        return view('qdms.documents.form',[
            'system'=>$system,'document'=>new Document,
            'templates'=>$system->templates()->whereHas('type', fn($q) => $q->whereNull('deleted_at'))->with('type')->orderBy('name')->get(),
            'selectedTemplateId'=>$request->query('template_id'),
            'content'=>null,
            'body'=>'',
            'iteration'=>null,
            'metaForm'=>QdmsDocumentMetadata::forForm([], 0),
        ]);
    }

    public function store(Request $request,System $system)
    {
        QdmsAccess::check($system,'edit');
        $v=$request->validate([
            'doc_no'=>['required','string','max:100',Rule::unique('qdms_documents','doc_no')->where('system_id',$system->id)],
            'title'=>'required|string|max:255',
            'template_id'=>['required',Rule::exists('qdms_templates','id')->where('system_id',$system->id)],
            'template_version_id'=>'nullable|integer',
            'content_json'=>'nullable|string|max:1900000',
        ] + QdmsDocumentMetadata::rules());
        $doc=DB::transaction(function() use($system,$v) {
            $template=Template::where('system_id',$system->id)->whereHas('type', fn($q) => $q->whereNull('deleted_at'))->findOrFail($v['template_id']);
            $version=$template->versions()->orderByDesc('version_no')->firstOrFail();
            if (!empty($v['template_version_id']) && (int)$v['template_version_id']!==(int)$version->id) {
                throw ValidationException::withMessages(['template_id'=>'Şablon değişmiş. Formu yenileyip tekrar dene.']);
            }
            $schema=QdmsTemplateSchema::fromVersion($version);
            $payload=$this->payload($v['content_json']??'');
            $merged=QdmsDocumentStructure::validated($schema['blocks'], $payload['blocks'] ?? $schema['blocks']);
            $content=QdmsTemplateSchema::contentFromSubmission($merged,$payload['values'],strtoupper((string)($template->type?->code ?? ''))==='FR');
            $content['layout']=['header'=>$schema['header'],'footer'=>$schema['footer'],'page'=>$this->safePage($payload['page']??null,$schema['page'])];
            $content['block_layout']=$this->safeBlockLayout($payload['block_layout']??[], $merged);
            [$revisionNo, $meta, $manualChange] = QdmsDocumentMetadata::prepare($v, 0, null, true);
            $meta['doc_no_snapshot'] = $v['doc_no'];
            $meta['title_snapshot'] = $v['title'];
            $content['document_meta'] = $meta;
            \App\Support\QdmsSourceCatalog::apply($system,$content,$payload['source_bindings']??[]);
            $references=QdmsDocumentReferences::resolve($system,$content);
            $doc=$system->documents()->create([
                'doc_no'=>$v['doc_no'],'title'=>$v['title'],'type_id'=>$template->type_id,
                'template_id'=>$template->id,'status'=>'draft','current_revision'=>0,'created_by'=>auth()->id(),
            ]);
            $createdVersion=$doc->versions()->create([
                'template_version_id'=>$version->id,'revision_no'=>$revisionNo,'draft_iteration'=>1,
                'status'=>'draft','content'=>$content,'created_by'=>auth()->id(),
                'change_reason'=>$manualChange ? $meta['last_override_reason'] : null,
                'content_sha256'=>$this->hashContent($content),
            ]);
            QdmsDocumentReferences::store($createdVersion,$references);
            $this->auditMetadata($system, $doc, 'draft_created', null, [
                'doc_no'=>$doc->doc_no,'revision_no'=>$revisionNo,'metadata'=>$meta,
            ]);
            return $doc;
        });
        return redirect()->route('qdms.documents.show',[$system,$doc])->with('success','Dinamik doküman taslağı kaydedildi.');
    }

    public function show(System $system,Document $document)
    {
        QdmsAccess::check($system); $this->belongs($system,$document);
        $version=$document->versions()->orderByDesc('id')->firstOrFail();
        $referenceMap=QdmsDocumentReferences::forVersion($system,$version);
        $metaForm=QdmsDocumentMetadata::forForm($version->content ?? [], (int)$version->revision_no);
        $historical=false;
        $versionList=$document->versions()->orderByDesc('id')->limit(50)->get(['id','revision_no','draft_iteration','status','published_at','created_at']);
        $workflow=QdmsWorkflow::get($system);
        $workflowHistory= $workflow ? DB::table('qdms_workflow_actions as a')->leftJoin('users as u','u.id','=','a.actor_user_id')->where('a.workflow_id',$workflow->id)->where('a.subject_type','document')->where('a.subject_id',$document->id)->orderBy('a.id')->get(['a.*','u.name as actor_name']) : collect();
        $canAct=[];
        foreach (['submit','review','approve','publish','return','revise'] as $decision) {
            $canAct[$decision]=QdmsWorkflow::canAct($system,$document,$decision,$workflow);
        }
        $publishedVersion=$document->versions()->where('status','published')->orderByDesc('id')->first();
        $controlSignatures = QdmsDocumentControl::forVersion($version, $workflowHistory);
        $integrityOk = is_array($version->content) && QdmsContentIntegrity::matches($version->content, $version->content_sha256);
        $canonicalHash = is_array($version->content) ? QdmsContentIntegrity::hash($version->content) : '';
        $sourceReview = QdmsSourceChangeReview::report($system, is_array($version->content) ? $version->content : []);
        $canReseal = !$historical && !$integrityOk && in_array($document->status, ['draft','in_review','in_approval','approved'], true)
            && in_array($version->status, ['draft','in_review','in_approval','approved'], true)
            && ((int)$system->owner_user_id === (int)auth()->id()
                || in_array(DB::table('qdms_members')->where('system_id',$system->id)->where('user_id',auth()->id())->value('role'), ['owner','manager'], true));
        return view('qdms.documents.show',compact('system','document','version','referenceMap','metaForm','workflow','workflowHistory','canAct','publishedVersion','versionList','historical','controlSignatures','integrityOk','canonicalHash','canReseal','sourceReview'));
    }

    public function version(System $system, Document $document, DocumentVersion $version)
    {
        QdmsAccess::check($system); $this->belongs($system,$document);
        abort_unless((int)$version->document_id === (int)$document->id, 404);
        $historical=true;
        $referenceMap=QdmsDocumentReferences::forVersion($system,$version);
        $metaForm=QdmsDocumentMetadata::forForm($version->content ?? [], (int)$version->revision_no);
        $workflow=QdmsWorkflow::get($system);
        $workflowHistory=$workflow ? DB::table('qdms_workflow_actions as a')->leftJoin('users as u','u.id','=','a.actor_user_id')->where('a.workflow_id',$workflow->id)->where('a.subject_type','document')->where('a.subject_id',$document->id)->orderBy('a.id')->get(['a.*','u.name as actor_name']) : collect();
        $canAct=array_fill_keys(['submit','review','approve','publish','return','revise'],false);
        $sourceReview = []; // Historical revisions are immutable; no live status projected on them.
        $publishedVersion=$document->versions()->where('status','published')->orderByDesc('id')->first();
        $versionList=$document->versions()->orderByDesc('id')->limit(50)->get(['id','revision_no','draft_iteration','status','published_at','created_at']);
        $controlSignatures = QdmsDocumentControl::forVersion($version, $workflowHistory);
        $integrityOk = is_array($version->content) && QdmsContentIntegrity::matches($version->content, $version->content_sha256);
        $canonicalHash = is_array($version->content) ? QdmsContentIntegrity::hash($version->content) : '';
        $canReseal = !$historical && !$integrityOk && in_array($document->status, ['draft','in_review','in_approval','approved'], true)
            && in_array($version->status, ['draft','in_review','in_approval','approved'], true)
            && ((int)$system->owner_user_id === (int)auth()->id()
                || in_array(DB::table('qdms_members')->where('system_id',$system->id)->where('user_id',auth()->id())->value('role'), ['owner','manager'], true));
        return view('qdms.documents.show',compact('system','document','version','referenceMap','metaForm','workflow','workflowHistory','canAct','publishedVersion','versionList','historical','controlSignatures','integrityOk','canonicalHash','canReseal'));
    }

    public function edit(System $system,Document $document)
    {
        QdmsAccess::check($system,'edit');$this->belongs($system,$document);
        // A non-draft cannot be edited in place. Guide the user to the safe revision workflow.
        if ($document->status !== 'draft') {
            return redirect()->route('qdms.documents.show',[$system,$document])
                ->with('qdms_notice','Bu doküman artık taslak değil. Düzenlemek için önce yetkili kullanıcıyla Yeni Revizyon Başlat işlemini kullanın.');
        }
        if (DB::table('qdms_manuals')->where('document_id',$document->id)->exists()) {
            return redirect()->route('qdms.manuals.index',$system)
                ->with('qdms_notice','El kitabı düzenlemesi El Kitapları bölümünden yapılır.');
        }
        $version=$document->versions()->orderByDesc('id')->firstOrFail();
        $revisionMeta = is_array($version->content['document_meta'] ?? null) ? $version->content['document_meta'] : [];
        if (($revisionMeta['revision_kind'] ?? 'main') === 'content') {
            return redirect()->route('qdms.documents.show', [$system, $document])
                ->with('qdms_notice', 'Bu belge içerik revizyonu taslağıdır (R'.str_pad((string)$version->revision_no,2,'0',STR_PAD_LEFT).'/İ'.str_pad((string)($revisionMeta['content_revision'] ?? 0),2,'0',STR_PAD_LEFT).'). Metin editöründen kaydedilmez. Canlı Kaynak Değişiklik Kontrolü bölümünde farkları inceleyip Güncel Veriyi Taslağa Al ile kaydedin; ardından Kontrole Gönder işlemini kullanın.');
        }
        return view('qdms.documents.form',[
            'system'=>$system,'document'=>$document,
            'templates'=>$system->templates()->whereHas('type', fn($q) => $q->whereNull('deleted_at'))->with('type')->orderBy('name')->get(),
            'selectedTemplateId'=>$document->template_id,
            'content'=>$version->content,
            'body'=>$version->content['text']??'',
            'iteration'=>$version->draft_iteration,
            'metaForm'=>QdmsDocumentMetadata::forForm($version->content ?? [], (int)$version->revision_no),
        ]);
    }

    public function update(Request $request,System $system,Document $document)
    {
        QdmsAccess::check($system,'edit');$this->belongs($system,$document);
        if ($document->status !== 'draft') {
            return redirect()->route('qdms.documents.show',[$system,$document])
                ->with('qdms_notice','Bu belge taslak durumunda değil. Eski sürümü değiştirmek yerine Yeni Revizyon Başlat işlemini kullanın.');
        }
        if (DB::table('qdms_manuals')->where('document_id',$document->id)->exists()) {
            return redirect()->route('qdms.manuals.index',$system)
                ->with('qdms_notice','El kitabı maddeleri El Kitapları / Madde Tasarımcısı üzerinden güncellenir.');
        }
        $v=$request->validate([
            'title'=>'required|string|max:255',
            'content_json'=>'nullable|string|max:1900000',
            'body'=>'nullable|string|max:200000',
            'expected_iteration'=>'required|integer|min:1',
            'doc_no'=>['required','string','max:100', Rule::unique('qdms_documents','doc_no')->ignore($document->id)->where('system_id',$system->id)],
        ] + QdmsDocumentMetadata::rules());
        DB::transaction(function()use($system,$document,$v) {
            $locked=Document::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($locked->status!=='draft') throw ValidationException::withMessages(['title'=>'Belge onay sürecine geçmiş. Kaydedilmedi; dokümanı yeniden açın.']);
            $last=$locked->versions()->orderByDesc('id')->firstOrFail();
            if ((int)$v['expected_iteration'] !== (int)$last->draft_iteration) {
                throw ValidationException::withMessages(['title'=>'Bu doküman başka bir oturumda güncellendi. Sayfayı yenile.']);
            }
            $existing=$last->content??[];
            $draftMeta=is_array($existing['document_meta']??null)?$existing['document_meta']:[];
            if (($draftMeta['revision_kind']??'main')==='content') {
                throw ValidationException::withMessages(['content_json'=>'İçerik revizyonunda esas metin ve doküman kimliği düzenlenemez. Doküman detayındaki Güncel Veriyi Taslağa Al işleminden sonra kontrol/onaya gönderin. Yapısal değişiklik için ana revizyon açın.']);
            }
            if (($existing['format']??'')==='blocks_v1') {
                $payload=$this->payload($v['content_json']??'');
                $templateVersion= $last->template_version_id ? TemplateVersion::find($last->template_version_id) : null;
                $baseBlocks= $templateVersion && (($templateVersion->body_schema['format'] ?? '') === 'blocks_v1')
                    ? QdmsTemplateSchema::fromVersion($templateVersion)['blocks']
                    : array_values(array_filter($existing['blocks']??[],fn($b)=>($b['origin']??'')!=='user'));
                $submittedBlocks=$payload['blocks'] ?? $existing['blocks'] ?? [];
                $merged=QdmsDocumentStructure::validated($baseBlocks,$submittedBlocks);
                $content=QdmsTemplateSchema::contentFromSubmission($merged,$payload['values'],strtoupper((string)($locked->type?->code ?? ''))==='FR');
                $content['layout']=$existing['layout']??[];
                if (isset($payload['page'])) $content['layout']['page']=$this->safePage($payload['page'],$content['layout']['page']??[]);
                $content['block_layout']=$this->safeBlockLayout($payload['block_layout']??($existing['block_layout']??[]),$merged);
                if (is_array($existing['live_register'] ?? null)) {
                    $content['live_register']=$existing['live_register'];
                    $content['live_register']['manually_edited_at']=now()->toDateTimeString();
                }
            } else {
                $content=['format'=>'plain_text_v1','text'=>$v['body']??''];
            }
            $previousMeta = is_array($existing['document_meta']??null) ? $existing['document_meta'] : [];
            $docNoChanged = $v['doc_no'] !== $locked->doc_no;
            [$revisionNo, $meta, $metadataChanged] = QdmsDocumentMetadata::prepare(
                $v, (int)$last->revision_no, $previousMeta, false, $docNoChanged
            );
            $meta['doc_no_snapshot'] = $v['doc_no'];
            $meta['title_snapshot'] = $v['title'];
            // Preserve independent content version across manual draft iterations.
            foreach (['revision_kind','content_revision','revision_started_at','revision_reason'] as $key) {
                if (array_key_exists($key,$previousMeta)) $meta[$key]=$previousMeta[$key];
            }
            $content['document_meta'] = $meta;
            if (is_array($existing['source_review_history'] ?? null)) $content['source_review_history']=$existing['source_review_history'];
            if (($existing['format']??'')==='blocks_v1') {
                \App\Support\QdmsSourceCatalog::apply($system,$content,$payload['source_bindings']??[]);
            }
            $references=QdmsDocumentReferences::resolve($system,$content,(int)$locked->id);
            $before = ['doc_no'=>$locked->doc_no,'revision_no'=>(int)$last->revision_no,'metadata'=>$previousMeta];
            $locked->update(['title'=>$v['title'],'doc_no'=>$v['doc_no']]);
            $createdVersion=$locked->versions()->create([
                'template_version_id'=>$last->template_version_id,'revision_no'=>$revisionNo,
                'draft_iteration'=>(int)$last->draft_iteration+1,'status'=>'draft',
                'content'=>$content,'created_by'=>auth()->id(),
                'change_reason'=>$last->change_reason ?: ($metadataChanged ? $meta['last_override_reason'] : null),
                'content_sha256'=>$this->hashContent($content),
            ]);
            QdmsDocumentReferences::store($createdVersion,$references);
            if ($metadataChanged) {
                $this->auditMetadata($system, $locked, 'draft_metadata_changed', $before, [
                    'doc_no'=>$locked->doc_no,'revision_no'=>$revisionNo,'metadata'=>$meta,
                ]);
            }
        });
        return redirect()->route('qdms.documents.show',[$system,$document])->with('success','Yeni doküman taslak iterasyonu kaydedildi.');
    }

    /** Explicitly import reviewed live data into a NEW draft iteration only. */
    public function refreshDraftSources(Request $request, System $system, Document $document)
    {
        QdmsAccess::check($system, 'edit');
        $this->belongs($system, $document);
        $data = $request->validate([
            'expected_version_id'=>'required|integer|min:1',
            'reason'=>'required|string|min:8|max:2000',
            'reviewed'=>'required|accepted',
        ]);
        DB::transaction(function () use ($system, $document, $data) {
            $locked=Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            if($locked->status!=='draft') throw ValidationException::withMessages(['reason'=>'Yalnızca açık taslak güncellenebilir. Yayımlanmış belge için önce Yeni Revizyon Başlat seçin.']);
            $last=$locked->versions()->orderByDesc('id')->lockForUpdate()->firstOrFail();
            if((int)$last->id !== (int)$data['expected_version_id'] || $last->status!=='draft')
                throw ValidationException::withMessages(['reason'=>'Taslak başka oturumda değişti. Sayfayı yenileyin.']);
            $original=$last->content??[];
            $report=QdmsSourceChangeReview::report($system, $original);
            if(QdmsSourceChangeReview::errored($report)) throw ValidationException::withMessages(['reason'=>'En az bir canlı veri kaynağı okunamıyor veya sınırı aşıyor. Kaynak bağlantılarını kontrol edin.']);
            if(!QdmsSourceChangeReview::changed($report)) throw ValidationException::withMessages(['reason'=>'Aktarılacak yeni veri farkı yok.']);
            $bindings=$original['source_bindings']??[];
            if(!is_array($bindings)||!$bindings) throw ValidationException::withMessages(['reason'=>'Bu belgede kayıtlı canlı kaynak bağlantısı bulunamadı.']);
            $updated=$original;
            \App\Support\QdmsSourceCatalog::apply($system,$updated,$bindings);
            $history=is_array($updated['source_review_history']??null)?$updated['source_review_history']:[];
            $history[]=['at'=>now()->toIso8601String(),'actor_user_id'=>auth()->id(),
                'reason'=>trim($data['reason']),
                'summary'=>array_values(array_map(static fn($x)=>[
                    'key'=>$x['key'],'added'=>$x['added_count'],'removed'=>$x['removed_count'],'changed'=>$x['changed_count']
                ],array_filter($report,static fn($x)=>$x['status']==='changed')))];
            $updated['source_review_history']=array_slice($history,-30);
            $created=$locked->versions()->create([
                'template_version_id'=>$last->template_version_id,
                'revision_no'=>$last->revision_no,
                'draft_iteration'=>(int)$last->draft_iteration+1,
                'status'=>'draft','content'=>$updated,
                'created_by'=>auth()->id(),
                // Preserve the revision reason from the published-to-draft transition.
                'change_reason'=>$last->change_reason ?: trim($data['reason']),
                'content_sha256'=>QdmsContentIntegrity::hash($updated),
            ]);
            $references=QdmsDocumentReferences::resolve($system,$updated,(int)$locked->id);
            QdmsDocumentReferences::store($created,$references);
            DB::table('qdms_audit_logs')->insert([
                'system_id'=>$system->id,'subject_type'=>'document','subject_id'=>$locked->id,
                'action'=>'draft_live_sources_imported','actor_user_id'=>auth()->id(),
                'before'=>json_encode(['version_id'=>$last->id,'hash'=>$last->content_sha256], JSON_UNESCAPED_UNICODE),
                'after'=>json_encode(['version_id'=>$created->id,'reason'=>trim($data['reason']),
                    'changes'=>end($history)['summary']], JSON_UNESCAPED_UNICODE),
                'occurred_at'=>now(),'ip_address'=>request()->ip(),
            ]);
        });
        return redirect()->route('qdms.documents.show',[$system,$document])
            ->with('success','Güncel kaynak bilgileri yalnızca yeni taslak iterasyonuna alındı. Kontrol, onay ve yayın adımları hâlâ gereklidir.');
    }

    public function destroy(Request $request, System $system, Document $document)
    {
        QdmsControl::manager($system);
        $this->belongs($system,$document);
        $data=$request->validate(['reason'=>'required|string|min:5|max:1000']);
        DB::transaction(function () use ($system, $document, $data) {
            $locked=Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            $withdrawn=DB::table('qdms_document_distributions')->where('document_id',$locked->id)->where('status','active')
                ->update(['status'=>'withdrawn','withdrawn_by'=>auth()->id(),'withdrawn_at'=>now(),'updated_at'=>now()]);
            DB::table('qdms_document_reviews')->where('document_id',$locked->id)->where('status','pending')
                ->update(['status'=>'cancelled','updated_at'=>now()]);
            $locked->delete();
            QdmsControl::audit($system,'document',$locked->id,'document_archived',[
                'reason'=>$data['reason'], 'withdrawn_distributions'=>$withdrawn, 'status'=>$locked->status,
            ]);
        });
        return redirect()->route('qdms.documents.index',$system)->with('success','Doküman arşivlendi; sürümler ve onay kayıtları korundu.');
    }

    public function archived(System $system,int $documentId)
    {
        QdmsControl::manager($system);
        $document=Document::onlyTrashed()->where('system_id',$system->id)->findOrFail($documentId);
        $versions=$document->versions()->orderByDesc('id')->get();
        $audit=DB::table('qdms_audit_logs')->where('system_id',$system->id)->where('subject_type','document')
            ->where('subject_id',$document->id)->orderByDesc('id')->limit(30)->get();
        return view('qdms.documents.archived',compact('system','document','versions','audit'));
    }

    public function restore(Request $request, System $system, int $documentId)
    {
        QdmsControl::manager($system);
        $request->validate(['confirmed'=>'required|accepted']);
        $doc=Document::onlyTrashed()->where('system_id',$system->id)->findOrFail($documentId);
        $doc->restore();
        QdmsControl::audit($system,'document',$doc->id,'document_restored',['distribution_status'=>'withdrawn']);
        return redirect()->route('qdms.documents.show',[$system,$doc])->with('success','Doküman geri yüklendi. Dağıtım kayıtları otomatik yeniden açılmadı.');
    }

    private function auditMetadata(System $system, Document $document, string $action, ?array $before, array $after): void
    {
        DB::table('qdms_audit_logs')->insert([
            'system_id'=>$system->id,
            'subject_type'=>'document',
            'subject_id'=>$document->id,
            'action'=>$action,
            'actor_user_id'=>auth()->id(),
            'before'=>$before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE),
            'after'=>json_encode($after, JSON_UNESCAPED_UNICODE),
            'ip_address'=>request()->ip(),
            'occurred_at'=>now(),
        ]);
    }

    /** Validated document-specific visual pairings: not template data and not approval data. */
    private function safeBlockLayout($submitted, array $blocks): array
    {
        if (!is_array($submitted)) return [];
        $allowed = array_fill_keys(array_column($blocks, 'id'), true);
        $result = [];
        foreach ($submitted as $id => $item) {
            if (!isset($allowed[$id]) || !is_array($item)) continue;
            $width = max(25,min(75,(int)($item['width']??50)));
            $result[$id] = ['pair'=>($item['pair']??false)===true,'width'=>$width];
        }
        return $result;
    }

    private function safePage($submitted,array $fallback): array
    {
        $page=$submitted??$fallback;
        if (!is_array($page) || !in_array($page['size']??null,['A4','A3'],true) || !in_array($page['orientation']??null,['portrait','landscape'],true)) {
            if ($submitted!==null) throw ValidationException::withMessages(['content_json'=>'Sayfa boyutu veya yönü geçersiz.']);
            return ['size'=>'A4','orientation'=>'portrait'];
        }
        $result=['size'=>$page['size'],'orientation'=>$page['orientation']]+QdmsTemplateSchema::formPage($page+$fallback);
        \App\Support\QdmsFormModules::validateChange($result,$fallback);
        return $result;
    }

    private function payload(string $json): array
    {
        $payload=json_decode($json,true);
        if (!is_array($payload) || !is_array($payload['values']??null)) {
            throw ValidationException::withMessages(['content_json'=>'Dinamik doküman verisi geçersiz.']);
        }
        if (isset($payload['blocks']) && !is_array($payload['blocks'])) {
            throw ValidationException::withMessages(['content_json'=>'Doküman blokları geçersiz.']);
        }
        return $payload;
    }

    private function hashContent(array $content): string
    {
        return QdmsContentIntegrity::hash($content);
    }
}
