<?php

namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\{System, Template};
use App\Support\{QdmsAccess, QdmsTemplateSchema, QdmsDynamicSourceCatalog};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TemplateController extends Controller
{
    private function belongs(System $system, Template $template): void
    {
        abort_unless((int)$template->system_id === (int)$system->id, 404);
    }

    public function index(System $system)
    {
        QdmsAccess::check($system);
        return view('qdms.templates.index', ['system'=>$system,'templates'=>$system->templates()->with('type')->orderBy('name')->get(), 'archivedTemplates'=>Template::onlyTrashed()->where('system_id',$system->id)->orderBy('name')->get(),
            'canEdit'=>QdmsAccess::can($system,'edit'),
            'canManage'=>(int)$system->owner_user_id===(int)auth()->id() || in_array(DB::table('qdms_members')->where('system_id',$system->id)->where('user_id',auth()->id())->value('role'),['owner','manager'],true)]);
    }

    public function create(Request $request, System $system)
    {
        QdmsAccess::check($system, 'edit');
        // V3.3 uses the already existing create GET route. Normal create remains untouched.
        if ($request->query('v33') !== null) {
            QdmsDynamicSourceCatalog::authorize($system);
            $mode = $request->validate([
                'v33' => ['required', Rule::in(['sources','describe','records','purchase_choices','context_choices'])],
                'source_key' => 'nullable|string|max:100',
                'context_key' => 'nullable|string|max:100',
                'context_label' => 'nullable|string|max:100',
                'fields' => 'nullable|array',
                'fields.*' => 'string|max:100',
                'filter_field' => 'nullable|string|max:100',
                'filter_value' => 'nullable|string|max:120',
                'record_mode' => 'nullable|in:all,active,manual',
                'search' => 'nullable|string|max:120',
                'page' => 'nullable|integer|min:1|max:100000',
            ]);
            // V3.3.2: an authorised user selects an existing purchase request for
            // TEMPLATE PREVIEW only. Never accept a free-form SQL/table name here.
            if ($mode['v33'] === 'purchase_choices') {
                if (!\Illuminate\Support\Facades\Schema::hasTable('purchase_requests')) {
                    return response()->json(['items'=>[]])->header('Cache-Control','private, no-store');
                }
                $items=DB::table('purchase_requests')->orderByDesc('id')->limit(150)
                    ->get(['id','request_code'])->map(static fn($r)=>[
                        'id'=>(string)$r->id,
                        'label'=>(string)$r->request_code.' (#'.$r->id.')',
                    ])->all();
                return response()->json(['items'=>$items])->header('Cache-Control','private, no-store');
            }
            // Universal preview: list a bounded sample from any already-authorized
            // QDMS data source; never accept SQL, raw table names or expressions.
            if ($mode['v33'] === 'context_choices') {
                $sourceKey=(string)($mode['source_key'] ?? '');
                $key=(string)($mode['context_key'] ?? '');
                $label=(string)($mode['context_label'] ?? '');
                $meta=QdmsDynamicSourceCatalog::describe($system,$sourceKey);
                $permitted=array_column(array_filter($meta['columns'],static fn($col)=>!$col['locked']),'key');
                if (!in_array($key,$permitted,true) || !in_array($label,$permitted,true)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['context_key'=>'Geçerli anahtar ve görünen alan seçiniz.']);
                }
                if(array_key_exists('page',$mode)){
                    return response()->json(QdmsDynamicSourceCatalog::editorChoices($system,$sourceKey,$key,$label,$mode['search']??'',(int)$mode['page']))->header('Cache-Control','private, no-store');
                }
                $cols=$key===$label?[$key]:[$key,$label];
                $rows=QdmsDynamicSourceCatalog::rows($system,$sourceKey,$cols,200,false);
                $items=[];
                foreach ($rows as $row) {
                    $id=(string)($row[0]??'');
                    if ($id==='' || isset($items[$id])) continue;
                    $text=(string)($row[count($cols)-1]??$id);
                    $items[$id]=['id'=>$id,'label'=>$text!==$id?$text.' ('.$id.')':$id];
                }
                return response()->json(['items'=>array_values($items),'sample_limit'=>200])
                    ->header('Cache-Control','private, no-store');
            }
            if ($mode['v33'] === 'sources') {
                $list = array_values(array_filter(QdmsDynamicSourceCatalog::sources($system),
                    static fn($source) => !$source['locked']));
                return response()->json(['sources'=>$list])->header('Cache-Control','private, no-store');
            }
            $sourceKey = (string)($mode['source_key'] ?? '');
            if ($mode['v33'] === 'describe') {
                return response()->json(QdmsDynamicSourceCatalog::describe($system,$sourceKey))
                    ->header('Cache-Control','private, no-store');
            }
            $fields = $mode['fields'] ?? [];
            $filterField = (string)($mode['filter_field'] ?? '');
            $filterValue = (string)($mode['filter_value'] ?? '');
            if (($mode['record_mode']??'')==='all' && $fields) {
                $rows=\App\Support\QdmsStudioRead::all($system,$sourceKey,$fields);
                return response()->json(['columns'=>$fields,'rows'=>$rows,'count'=>count($rows)])->header('Cache-Control','private, no-store');
            }
            if (!$fields || $filterField === '' || $filterValue === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'filter_value'=>'Kayıt önizlemesi için kaynak alanları ve filtre değeri gereklidir.']);
            }
            $rows = isset($mode['record_mode']) ? \App\Support\QdmsStudioRead::filtered($system,$sourceKey,$fields,$filterField,$filterValue) : QdmsDynamicSourceCatalog::filteredRows($system,$sourceKey,$fields,$filterField,$filterValue,100);
            return response()->json(['columns'=>$fields,'rows'=>$rows,'count'=>count($rows)])
                ->header('Cache-Control','private, no-store');
        }
        return view('qdms.templates.form', [
            'system'=>$system, 'template'=>new Template,
            'types'=>$system->types()->orderBy('name')->get(),
            'schema'=>QdmsTemplateSchema::starter(),
        ]);
    }

    public function store(Request $request, System $system)
    {
        QdmsAccess::check($system, 'edit');
        $data = $request->validate([
            'code'=>['required','string','max:80',Rule::unique('qdms_templates','code')->where('system_id',$system->id)],
            'name'=>'required|string|max:255',
            'type_id'=>['required',Rule::exists('qdms_document_types','id')->where('system_id',$system->id)->whereNull('deleted_at')],
            'schema_json'=>'required|string|max:350000',
        ]);
        $schema=QdmsTemplateSchema::parse($data['schema_json']);
        \App\Support\QdmsFormModules::validateChange($schema['page']);
        DB::transaction(function() use ($system,$data,$schema) {
            $template=$system->templates()->create([
                'type_id'=>$data['type_id'],'code'=>$data['code'],'name'=>$data['name'],
                'status'=>'draft','current_version'=>1,'created_by'=>auth()->id(),
            ]);
            $template->versions()->create([
                'version_no'=>1,'state'=>'draft',
                'header_schema'=>$schema['header'],
                'body_schema'=>['format'=>'blocks_v1','blocks'=>$schema['blocks']],
                'footer_schema'=>$schema['footer'],
                'page_schema'=>$schema['page'],
                'field_schema'=>QdmsTemplateSchema::fields($schema),
                'created_by'=>auth()->id(),
            ]);
        });
        return redirect()->route('qdms.templates.index',$system)->with('success','Dinamik şablon taslağı kaydedildi.');
    }

    public function edit(System $system, Template $template)
    {
        QdmsAccess::check($system, 'edit'); $this->belongs($system,$template);
        $version=$template->versions()->orderByDesc('version_no')->firstOrFail();
        return view('qdms.templates.form', [
            'system'=>$system,'template'=>$template,'types'=>$system->types()->orderBy('name')->get(),
            'schema'=>QdmsTemplateSchema::fromVersion($version),
        ]);
    }

    public function update(Request $request, System $system, Template $template)
    {
        QdmsAccess::check($system, 'edit'); $this->belongs($system,$template);
        abort_unless($template->status==='draft',409,'Yayınlanmış şablon değiştirilemez.');
        $data=$request->validate([
            'code'=>['required','string','max:80',Rule::unique('qdms_templates','code')->where('system_id',$system->id)->ignore($template->id)],
            'name'=>'required|string|max:255',
            'type_id'=>['required',Rule::exists('qdms_document_types','id')->where('system_id',$system->id)->whereNull('deleted_at')],
            'schema_json'=>'required|string|max:350000',
        ]);
        $schema=QdmsTemplateSchema::parse($data['schema_json']);
        DB::transaction(function() use ($template,$data,$schema) {
            $locked=Template::whereKey($template->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status==='draft',409);
            $last=$locked->versions()->orderByDesc('version_no')->firstOrFail();
            \App\Support\QdmsFormModules::validateChange($schema['page'],QdmsTemplateSchema::fromVersion($last)['page']);
            $next=(int)$last->version_no+1;
            $locked->versions()->create([
                'version_no'=>$next,'state'=>'draft',
                'header_schema'=>$schema['header'],
                'body_schema'=>['format'=>'blocks_v1','blocks'=>$schema['blocks']],
                'footer_schema'=>$schema['footer'],
                'page_schema'=>$schema['page'],
                'field_schema'=>QdmsTemplateSchema::fields($schema),
                'created_by'=>auth()->id(),
            ]);
            $locked->update(['code'=>$data['code'],'name'=>$data['name'],'type_id'=>$data['type_id'],'current_version'=>$next]);
        });
        return redirect()->route('qdms.templates.index',$system)->with('success','Şablonun yeni taslak sürümü kaydedildi.');
    }


    // Never hard-delete a template: historical document versions must remain readable.
    public function destroy(System $system, Template $template)
    {
        QdmsAccess::check($system, 'edit'); $this->belongs($system, $template);
        $userId = auth()->id();
        $role = DB::table('qdms_members')->where('system_id',$system->id)->where('user_id',$userId)->value('role');
        abort_unless((int)$system->owner_user_id === (int)$userId || in_array($role,['owner','manager'],true),403);
        DB::transaction(function() use($system,$template) {
            $count = DB::table('qdms_documents')->where('template_id',$template->id)->count();
            $template->delete();
            DB::table('qdms_audit_logs')->insert([
                'system_id'=>$system->id, 'subject_type'=>'template', 'subject_id'=>$template->id,
                'action'=>'template_archived', 'actor_user_id'=>auth()->id(),
                'after'=>json_encode(['referencing_documents'=>$count], JSON_UNESCAPED_UNICODE),
                'occurred_at'=>now(),'ip_address'=>request()->ip(),
            ]);
        });
        return redirect()->route('qdms.templates.index',$system)->with('success','Şablon arşive alındı. Önceki doküman sürümleri korundu.');
    }

    public function restore(System $system, int $templateId)
    {
        QdmsAccess::check($system,'edit');
        $userId = auth()->id();
        $role = DB::table('qdms_members')->where('system_id',$system->id)->where('user_id',$userId)->value('role');
        abort_unless((int)$system->owner_user_id === (int)$userId || in_array($role,['owner','manager'],true),403);
        $template=Template::withTrashed()->where('system_id',$system->id)->findOrFail($templateId);
        $template->restore();
        DB::table('qdms_audit_logs')->insert([
            'system_id'=>$system->id,'subject_type'=>'template','subject_id'=>$template->id,
            'action'=>'template_restored','actor_user_id'=>auth()->id(),'occurred_at'=>now(),'ip_address'=>request()->ip(),
        ]);
        return back()->with('success','Şablon yeniden aktif edildi.');
    }

    // Read-only schema endpoint for preparing a document from this template.
    public function schema(System $system, Template $template)
    {
        QdmsAccess::check($system); $this->belongs($system,$template);
        $version=$template->versions()->orderByDesc('version_no')->firstOrFail();
        return response()->json([
            'template_id'=>$template->id,
            'template_version_id'=>$version->id,
            'schema'=>QdmsTemplateSchema::fromVersion($version),
        ])->header('Cache-Control','no-store');
    }
}
