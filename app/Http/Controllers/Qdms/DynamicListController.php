<?php

namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\System;
use App\Support\{QdmsControl, QdmsDynamicSourceCatalog, QdmsDynamicAutoSync};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Create QDMS live LS/PL from read-only MKWeP database fields. */
final class DynamicListController extends Controller
{
    public function create(Request $request, System $system)
    {
        QdmsDynamicSourceCatalog::authorize($system);
        $sources = QdmsDynamicSourceCatalog::sources($system);
        $joinTables = QdmsDynamicSourceCatalog::allowedTables();
        $dbName = DB::connection()->getDatabaseName();
        $dbDriver = DB::connection()->getDriverName();
        $selectedRegister = (int)$request->query('register', 0);
        $activeBinding = $selectedRegister ? DB::table('qdms_dynamic_bindings as b')
            ->join('qdms_live_registers as r', 'r.id', '=', 'b.register_id')
            ->where('r.id', $selectedRegister)->where('r.system_id', $system->id)
            ->whereNull('r.deleted_at')->first(['b.source_key', 'b.field_map']) : null;
        if (!$activeBinding) $selectedRegister = 0;
        $existingMap = $activeBinding ? json_decode((string)$activeBinding->field_map, true) : [];
        if (!is_array($existingMap)) $existingMap = [];
        $sourceKey = (string)$request->query('source', $activeBinding?->source_key ?? 'qdms:documents');
        if (!collect($sources)->contains(fn($src) => $src['key'] === $sourceKey && !$src['locked'])) {
            $sourceKey = 'qdms:documents';
        }
        $source = QdmsDynamicSourceCatalog::describe($system, $sourceKey);
        $safe = array_values(array_filter($source['columns'], static fn($c) => !$c['locked']));
        $previewFields = array_slice(array_column($safe, 'key'), 0, 5);
        $preview = $previewFields ? QdmsDynamicSourceCatalog::rows($system, $sourceKey, $previewFields, 5, false) : [];
        $preview = array_slice($preview, 0, 5);
        $registers = DB::table('qdms_live_registers')->where('system_id', $system->id)
            ->whereNull('deleted_at')->orderBy('title')->get(['id', 'title', 'type_code', 'source_key']);
        $linked = DB::table('qdms_dynamic_bindings as b')
            ->join('qdms_live_registers as r', 'r.id', '=', 'b.register_id')
            ->where('r.system_id', $system->id)->whereNull('r.deleted_at')
            ->orderBy('r.title')->get(['b.register_id','b.source_key','b.last_synced_at',
                'b.last_row_count','r.title','r.type_code']);
        return view('qdms.dynamic.create', compact('system','sources','sourceKey','source',
            'previewFields','preview','registers','linked','selectedRegister','existingMap',
            'dbName','dbDriver','joinTables'));
    }

    /** Browser preview is read-only and returns at most five records, never credentials. */
    public function preview(Request $request, System $system)
    {
        QdmsDynamicSourceCatalog::authorize($system);
        $data = $request->validate([
            'source_key'=>'required|string|max:100',
            'fields'=>'required|array|min:1',
            'fields.*'=>'required|string|max:100',
        ]);
        $description = QdmsDynamicSourceCatalog::describe($system, $data['source_key']);
        $rows = QdmsDynamicSourceCatalog::rows($system, $data['source_key'], $data['fields'], 5, false);
        return response()->json(['columns'=>$data['fields'], 'rows'=>$rows,
            'global'=>$description['global']]);
    }

    public function store(Request $request, System $system)
    {
        QdmsDynamicSourceCatalog::authorize($system);
        $data = $request->validate([
            'source_key' => 'required|string|max:100',
            'mapping_json' => 'required|string',
            'mode' => ['required', Rule::in(['new','existing'])],
            'target_register_id' => 'nullable|integer|min:1',
            'type_code' => ['required_if:mode,new', Rule::in(['LS','PL'])],
            'title' => 'required_if:mode,new|nullable|string|max:255',
            'reason' => 'required|string|min:8|max:1000',
            'replace_confirm' => 'nullable|accepted',
        ]);
        $key = $data['source_key'];
        $map = $this->mapping($system, $key, $data['mapping_json']);
        $targetId = (int)($data['target_register_id'] ?? 0);
        if ($data['mode'] === 'existing' && (!$targetId || empty($data['replace_confirm']))) {
            throw ValidationException::withMessages(['replace_confirm'=>
                'Mevcut listeyi degistirmek icin listeyi secip eski satirlarin arsivlenmesini onaylayin.']);
        }
        if ($key === 'register:'.$targetId && $targetId > 0) {
            throw ValidationException::withMessages(['source_key'=>'Bir liste kendisini kaynak olarak kullanamaz.']);
        }
        // Streaming import inside transaction: failure restores prior live rows.
        $count = 0;
        $id = DB::transaction(function () use ($system, $data, $key, $map, $targetId, &$count) {
            $now = now();
            if ($data['mode'] === 'new') {
                $id = DB::table('qdms_live_registers')->insertGetId([
                    'system_id'=>$system->id, 'type_code'=>$data['type_code'],
                    'source_key'=>'dynamic_catalog',
                    'code'=>$data['type_code'].'-'.strtoupper(substr(str_replace('-', '', (string)Str::uuid()), 0, 12)),
                    'title'=>trim($data['title']),
                    'columns'=>json_encode(array_column($map,'label'), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'created_by'=>auth()->id(), 'updated_by'=>auth()->id(),
                    'created_at'=>$now, 'updated_at'=>$now,
                ]);
                QdmsControl::audit($system, 'live_register', $id, 'register_created',
                    ['source'=>'dynamic_catalog', 'type'=>$data['type_code']]);
            } else {
                $id = $targetId;
                $entry = DB::table('qdms_live_registers')->where('id', $id)
                    ->where('system_id', $system->id)->whereNull('deleted_at')->lockForUpdate()->first();
                abort_unless($entry, 404, 'Bu KYS icin secilen liste bulunamadi.');
                DB::table('qdms_live_registers')->where('id', $id)->update([
                    'source_key'=>'dynamic_catalog',
                    'columns'=>json_encode(array_column($map,'label'), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'updated_by'=>auth()->id(), 'updated_at'=>$now,
                ]);
                DB::table('qdms_live_register_rows')->where('register_id',$id)->whereNull('deleted_at')
                    ->update(['deleted_at'=>$now,'updated_by'=>auth()->id(),'updated_at'=>$now]);
            }
            $binding = [
                'source_key'=>$key,
                'field_map'=>json_encode($map, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'last_synced_at'=>$now, 'last_row_count'=>0,
                'updated_by'=>auth()->id(), 'updated_at'=>$now,
            ];
            $old = DB::table('qdms_dynamic_bindings')->where('register_id',$id)->first();
            if ($old) DB::table('qdms_dynamic_bindings')->where('register_id',$id)->update($binding);
            else DB::table('qdms_dynamic_bindings')->insert($binding + [
                'register_id'=>$id, 'created_by'=>auth()->id(), 'created_at'=>$now,
            ]);
            $count = QdmsDynamicSourceCatalog::streamRows($system, $key, array_column($map,'source'),
                fn(array $batch, int $offset) => $this->insertRows($id, $batch, $now, $offset));
            DB::table('qdms_dynamic_bindings')->where('register_id',$id)
                ->update(['last_row_count'=>$count]);
            QdmsControl::audit($system, 'live_register', $id, 'dynamic_source_bound', [
                'source_key'=>$key, 'mapped_fields'=>array_column($map,'source'),
                'rows'=>$count, 'reason'=>$data['reason'],
            ]);
            return $id;
        });
        return redirect()->route('qdms.registers.show', [$system, $id])
            ->with('success', 'Alan eslestirmesi kaydedildi, '.$count.' satir listelendi. Yayimli dokumanlar korunur.');
    }

    public function refresh(Request $request, System $system, int $register)
    {
        QdmsDynamicSourceCatalog::authorize($system);
        $data = $request->validate(['reason'=>'required|string|min:8|max:1000']);
        $state = QdmsDynamicAutoSync::one($system, $register, $data['reason']);
        return back()->with('success', $state === 'updated'
            ? 'Canli liste kaynakla guncellendi. Yayimli dokuman degismedi.'
            : 'Kaynak kontrol edildi; liste zaten guncel. Yayimli dokuman degismedi.');
    }

    public function tableColumns(Request $request, System $system)
    {
        QdmsDynamicSourceCatalog::authorize($system);
        $data = $request->validate(['table'=>'required|string|max:64']);
        return response()->json(['columns'=>QdmsDynamicSourceCatalog::columnsForTable($data['table'])]);
    }

    public function joinStore(Request $request, System $system)
    {
        QdmsDynamicSourceCatalog::authorize($system);
        if ($request->input('source_mode') === 'context') {
            return $this->contextStore($request, $system);
        }
        $data = $request->validate([
            'name' => 'required|string|min:3|max:200',
            'base_table' => 'required|string|max:64',
            'joins_json' => 'required|string',
        ]);
        $steps = json_decode($data['joins_json'], true);
        if (!is_array($steps) || !array_is_list($steps) || !$steps) {
            throw ValidationException::withMessages(['joins_json'=>'En az bir ilişki ekleyin.']);
        }
        $config = ['base_table'=>$data['base_table'], 'joins'=>$steps];
        // The catalogue validates all tables, aliases, keys and types against live metadata.
        QdmsDynamicSourceCatalog::validateJoinDefinition($config);
        $id = DB::table('qdms_data_sources')->insertGetId([
            'system_id'=>$system->id,
            'key'=>'join_'.(string)Str::uuid(),
            'name'=>$data['name'],
            'driver'=>'qdms_dynamic_join',
            'config'=>json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'column_schema'=>null, 'status'=>'active',
            'created_at'=>now(), 'updated_at'=>now(),
        ]);
        QdmsControl::audit($system, 'dynamic_join_source', $id, 'created', [
            'base_table'=>$data['base_table'], 'join_count'=>count($steps),
        ]);
        return redirect()->route('qdms.dynamic_lists.create', [$system, 'source'=>'join:'.$id])
            ->with('success','İlişkili kaynak oluşturuldu. Alanları seçerek listeye bağlayabilirsiniz.');
    }

    /** One logical source with a single master record and nested related groups. */
    private function contextStore(Request $request, System $system)
    {
        $data = $request->validate([
            'context_name' => 'required|string|min:3|max:160',
            'context_table' => 'required|string|max:64',
            'context_key' => 'required|string|max:64',
            'context_groups_json' => 'required|string|max:500000',
        ]);
        $groups = json_decode($data['context_groups_json'], true);
        if (!is_array($groups) || !array_is_list($groups) || !$groups || count($groups)>8) {
            throw ValidationException::withMessages(['context_groups_json'=>'1 ila 8 ilişki ekleyin.']);
        }
        $baseTable=$data['context_table'];
        $baseKey=$data['context_key'];
        $safeBase=array_column(array_filter(QdmsDynamicSourceCatalog::columnsForTable($baseTable),static fn($c)=>!$c['locked']),'key');
        if (!in_array($baseKey,$safeBase,true)) {
            throw ValidationException::withMessages(['context_key'=>'Tekil anahtar izinli bir sütun olmalıdır.']);
        }
        $definedTables=['t0'=>$baseTable];
        $steps=[];$names=[];$savedGroups=[];
        foreach ($groups as $i=>$group) {
            if (!is_array($group)) throw ValidationException::withMessages(['context_groups_json'=>'İlişki biçimi geçersiz.']);
            $label=trim((string)($group['name']??''));
            $table=(string)($group['table']??'');
            $from=(string)($group['from_alias']??'t0');
            $fromKey=(string)($group['from_key']??($from==='t0'?$baseKey:''));
            $toKey=(string)($group['key']??'');
            $fold=mb_strtolower($label,'UTF-8');
            if ($label==='' || mb_strlen($label,'UTF-8')>100 || isset($names[$fold]) || !isset($definedTables[$from])) {
                throw ValidationException::withMessages(['context_groups_json'=>'Grup adı veya üst bağlantı geçersiz.']);
            }
            $names[$fold]=true;
            $alias='t'.($i+1);
            $steps[]=['table'=>$table,'from_alias'=>$from,'from_key'=>$fromKey,'to_key'=>$toKey,'type'=>'left'];
            $definedTables[$alias]=$table;
            $savedGroups[]=['alias'=>$alias,'name'=>$label,'table'=>$table,
                'from_alias'=>$from,'from_key'=>$fromKey,'to_key'=>$toKey];
        }
        // Validate all identifiers against real schema; no client SQL accepted.
        QdmsDynamicSourceCatalog::validateJoinDefinition(['base_table'=>$baseTable,'joins'=>$steps]);
        $config=['version'=>2,'base_table'=>$baseTable,'base_key'=>$baseKey,'groups'=>$savedGroups];
        $id=DB::table('qdms_data_sources')->insertGetId([
            'system_id'=>$system->id,'key'=>'context_'.(string)Str::uuid(),
            'name'=>trim($data['context_name']),'driver'=>'qdms_dynamic_context',
            'config'=>json_encode($config,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
            'column_schema'=>null,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        QdmsControl::audit($system,'dynamic_context_source',$id,'created',[
            'base_table'=>$baseTable,'base_key'=>$baseKey,'group_count'=>count($savedGroups),
        ]);
        return redirect()->route('qdms.dynamic_lists.create',[$system,'source'=>'context:'.$id])
            ->with('success','Tekil veri merkezi tek kaynak olarak kaydedildi. Alanları bu kaynaktan seçebilirsiniz.');
    }

    private function mapping(System $system, string $key, string $json): array
    {
        $raw = json_decode($json, true);
        if (!is_array($raw) || !array_is_list($raw) || count($raw)<2) {
            throw ValidationException::withMessages(['mapping_json'=>'En az 2 alan eşleştirin.']);
        }
        $meta = QdmsDynamicSourceCatalog::describe($system, $key);
        $allowed = [];
        foreach ($meta['columns'] as $col) if (!$col['locked']) $allowed[$col['key']] = true;
        $names = []; $labels = [];
        $result = [];
        foreach ($raw as $item) {
            if (!is_array($item) || !is_string($item['source'] ?? null) || !isset($allowed[$item['source']])) {
                throw ValidationException::withMessages(['mapping_json'=>'Kaynakta gecersiz veya korunan alan secildi.']);
            }
            $field = $item['source'];
            $label = trim((string)($item['label'] ?? ''));
            $len = function_exists('mb_strlen') ? mb_strlen($label, 'UTF-8') : strlen($label);
            $fold = function_exists('mb_strtolower') ? mb_strtolower($label, 'UTF-8') : strtolower($label);
            if ($label === '' || $len>80 || isset($names[$field]) || isset($labels[$fold])) {
                throw ValidationException::withMessages(['mapping_json'=>'Kaynak alanlari ve liste basliklari bos/tekrarli olamaz (en fazla 80 karakter).']);
            }
            $names[$field]=true; $labels[$fold]=true;
            $result[] = ['source'=>$field,'label'=>$label];
        }
        return $result;
    }

    private function insertRows(int $register, array $rows, $now, int $offset = 0): void
    {
        foreach (array_chunk($rows, 50, true) as $part) {
            $payload = [];
            foreach ($part as $i => $row) {
                $payload[] = ['register_id'=>$register,
                    'row_data'=>json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'sort_order'=>$offset+$i+1, 'created_by'=>auth()->id(), 'updated_by'=>auth()->id(),
                    'created_at'=>$now, 'updated_at'=>$now];
            }
            if ($payload) DB::table('qdms_live_register_rows')->insert($payload);
        }
    }
}
