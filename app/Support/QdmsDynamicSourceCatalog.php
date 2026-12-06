<?php

namespace App\Support;

use App\Models\Qdms\System;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Safe, read-only database catalogue. The application already reads its connection
 * from .env; no credentials or browser-provided SQL is accepted here.
 */
final class QdmsDynamicSourceCatalog
{

    public static function authorize(System $system): void
    {
        QdmsControl::manager($system);
        $user = auth()->user();
        abort_unless($user && method_exists($user, 'hasRole') && $user->hasRole('admin'),
            403, 'Veritabani tablo kesfi sadece MKWeP yoneticisine aciktir.');
    }

    /** Sensitive/system tables are visible as locked names, never as data sources. */
    public static function lockedTable(string $name): bool
    {
        return (bool) preg_match('/(^|_)(users?|accounts?|auth|password|passwords|tokens?|secrets?|sessions?|jobs?|cache|migrations?|permissions?|roles?|oauth|audit|logs?|failed|personal_access|api_keys?|settings|config|queue|notifications?|permission|model_has|role_has|telescope|horizon|pulse)(_|$)/i', $name)
            || str_starts_with($name, 'qdms_')
            || str_starts_with($name, 'sessions_')
            || str_starts_with($name, 'information_schema');
    }

    public static function lockedColumn(string $name, string $type): bool
    {
        if (preg_match('/password|passwd|secret|token|api.?key|salt|remember|private.?key|credential|session|cookie|hash|signature|attachment|filepath|file_path|photo|image|avatar|iban|bank|salary|wage|tc_kimlik|identity|birth|national.?id|email|phone|gsm|address|adres|ip_address|ip_adresi|tax.?number|vergi.?no/i', $name)) {
            return true;
        }
        return (bool) preg_match('/blob|binary|bytea|json|geometry|point|polygon/i', $type);
    }

    private static function tableNames(): array
    {
        $connection = DB::connection();
        $schema = Schema::connection($connection->getName());
        $driver = $connection->getDriverName();
        $entries = $schema->getTables();
        $defaultSchema = match ($driver) {
            'mysql', 'mariadb' => $connection->getDatabaseName(),
            'pgsql' => 'public',
            'sqlite' => 'main',
            default => null,
        };
        $names = [];
        foreach ($entries as $entry) {
            $name = is_array($entry) ? (string) ($entry['name'] ?? '') : '';
            $scope = is_array($entry) ? (string) ($entry['schema'] ?? '') : '';
            if ($defaultSchema && $scope !== '' && $scope !== $defaultSchema) continue;
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', $name)) continue;
            $names[] = $name;
        }
        $names = array_values(array_unique($names));
        natcasesort($names);
        return array_values($names);
    }

    public static function sources(System $system): array
    {
        $result = [
            ['key' => 'qdms:documents', 'name' => 'QDMS / Yayınlı Dokümanlar', 'locked' => false, 'group' => 'QDMS'],
            ['key' => 'qdms:members', 'name' => 'QDMS / KYS Üyeleri', 'locked' => false, 'group' => 'QDMS'],
        ];
        foreach (DB::table('qdms_live_registers')->where('system_id', $system->id)
            ->whereNull('deleted_at')->orderBy('title')->get(['id', 'title']) as $register) {
            $result[] = ['key' => 'register:'.$register->id, 'name' => 'QDMS Liste / '.$register->title,
                'locked' => false, 'group' => 'QDMS'];
        }
        $availableTables = [];
        $protectedTables = [];
        foreach (self::tableNames() as $name) {
            $locked = self::lockedTable($name);
            $entry = ['key'=>'table:'.$name, 'name'=>$name, 'locked'=>$locked,
                'group'=>$locked ? 'Korunan sistem tablolari' : 'MKWeP veritabani'];
            if ($locked) $protectedTables[] = $entry;
            else $availableTables[] = $entry;
        }
        // Reuse existing QDMS data-source configuration storage; no schema migration.
        foreach (DB::table('qdms_data_sources')
            ->where('system_id', $system->id)
            ->where('driver', 'qdms_dynamic_join')
            ->where('status', 'active')->orderBy('name')->get(['id', 'name']) as $join) {
            $result[] = ['key'=>'join:'.$join->id, 'name'=>'İlişkili / '.$join->name,
                'locked'=>false, 'group'=>'İlişkili tablolar'];
        }
        foreach (DB::table('qdms_data_sources')->where('system_id',$system->id)
            ->where('driver','qdms_dynamic_context')->where('status','active')
            ->orderBy('name')->get(['id','name']) as $context) {
            $result[]=['key'=>'context:'.$context->id,'name'=>'Tekil / '.$context->name,
                'locked'=>false,'group'=>'Tekil ve ilişkili kayıtlar'];
        }
        return array_merge($result, $availableTables, $protectedTables);
    }

    private static function checkSource(System $system, string $key): void
    {
        $available = collect(self::sources($system))->first(static fn ($item) => $item['key'] === $key);
        if (!$available || $available['locked']) {
            throw ValidationException::withMessages(['source_key' => 'Kaynak bulunamadi veya guvenlik nedeniyle erisime kapali.']);
        }
    }

    public static function allowedTables(): array
    {
        return array_values(array_filter(self::tableNames(), static fn($n) => !self::lockedTable($n)));
    }

    public static function columnsForTable(string $table): array
    {
        abort_unless(in_array($table, self::allowedTables(), true), 422);
        $schema = Schema::connection(DB::getDefaultConnection());
        return collect($schema->getColumns($table))->filter(static fn($c) =>
            preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', (string)($c['name'] ?? '')))
            ->map(static fn($c) => ['key'=>(string)$c['name'], 'type'=>(string)($c['type_name'] ?? $c['type'] ?? ''),
                'locked'=>self::lockedColumn((string)$c['name'], (string)($c['type_name'] ?? $c['type'] ?? ''))])
            ->values()->all();
    }

    /** Validates user-defined join chains using schema metadata, never raw SQL. */
    public static function validateJoinDefinition(array $settings): array
    {
        $base = $settings['base_table'] ?? null;
        $allowed = self::allowedTables();
        abort_unless(is_string($base) && in_array($base, $allowed, true), 422, 'Ana tablo izinli değil.');
        $steps = $settings['joins'] ?? null;
        abort_unless(is_array($steps) && array_is_list($steps) && count($steps) > 0, 422, 'En az bir ilişki gerekli.');
        $tables = ['t0'=>$base];
        $normalised = [];
        foreach ($steps as $index=>$step) {
            abort_unless(is_array($step), 422);
            $alias = 't'.($index+1);
            $target = $step['table'] ?? null;
            $from = $step['from_alias'] ?? null;
            $leftKey = $step['from_key'] ?? null;
            $rightKey = $step['to_key'] ?? null;
            $type = $step['type'] ?? null;
            abort_unless(is_string($target) && in_array($target, $allowed, true), 422, 'İlişkili tablo izinli değil.');
            abort_unless(is_string($from) && isset($tables[$from]), 422, 'İlişki mevcut bir tabloya bağlanmalıdır.');
            abort_unless(is_string($type) && in_array($type, ['left','inner'], true), 422, 'İlişki tipi geçersiz.');
            $left = array_column(self::columnsForTable($tables[$from]), 'key');
            $right = array_column(self::columnsForTable($target), 'key');
            abort_unless(is_string($leftKey) && in_array($leftKey, $left, true)
                && is_string($rightKey) && in_array($rightKey, $right, true), 422, 'İlişki anahtarları geçersiz.');
            $normalised[] = ['alias'=>$alias, 'table'=>$target, 'from_alias'=>$from,
                'from_key'=>$leftKey, 'to_key'=>$rightKey, 'type'=>$type];
            $tables[$alias] = $target;
        }
        return ['base_table'=>$base, 'tables'=>$tables, 'joins'=>$normalised];
    }

    private static function joinConfig(System $system, string $key): array
    {
        $id = substr($key, 5);
        abort_unless(str_starts_with($key, 'join:') && ctype_digit($id), 404);
        $row = DB::table('qdms_data_sources')->where('system_id', $system->id)
            ->where('driver', 'qdms_dynamic_join')->where('status', 'active')
            ->where('id', (int)$id)->first(['id', 'name', 'config']);
        abort_unless($row, 404);
        $settings = json_decode((string)$row->config, true);
        abort_unless(is_array($settings), 422);
        // Previously saved V2.5.1 two-table sources remain readable with a,b aliases.
        if (!isset($settings['joins']) && isset($settings['related_table'])) {
            $normal = self::validateJoinDefinition([
                'base_table'=>$settings['base_table'] ?? null,
                'joins'=>[['table'=>$settings['related_table'], 'from_alias'=>'t0',
                    'from_key'=>$settings['base_key'] ?? null,
                    'to_key'=>$settings['related_key'] ?? null,
                    'type'=>$settings['join_type'] ?? null]],
            ]);
            $normal['tables']=['a'=>$normal['base_table'], 'b'=>$settings['related_table']];
            $normal['joins'][0]['alias']='b';
            $normal['joins'][0]['from_alias']='a';
        } else {
            $normal = self::validateJoinDefinition($settings);
        }
        $normal['name'] = $row->name;
        return $normal;
    }

    /** Read and verify a grouped source belonging to this KYS. */
    private static function contextConfig(System $system,string $key): array
    {
        $id=substr($key,8);
        abort_unless(str_starts_with($key,'context:') && ctype_digit($id),404);
        $row=DB::table('qdms_data_sources')->where('id',(int)$id)
            ->where('system_id',$system->id)->where('driver','qdms_dynamic_context')
            ->where('status','active')->first(['name','config']);
        abort_unless($row,404);
        $config=json_decode((string)$row->config,true);
        abort_unless(is_array($config)&&($config['version']??null)===2,422);
        $steps=[];
        foreach ($config['groups']??[] as $g) {
            $steps[]=['table'=>$g['table'],'from_alias'=>$g['from_alias'],
                'from_key'=>$g['from_key'],'to_key'=>$g['to_key'],'type'=>'left'];
        }
        $normal=self::validateJoinDefinition(['base_table'=>$config['base_table'],'joins'=>$steps]);
        $safe=array_column(array_filter(self::columnsForTable($config['base_table']),
            static fn($c)=>!$c['locked']),'key');
        abort_unless(in_array($config['base_key'],$safe,true),422);
        $config['tables']=$normal['tables'];$config['name']=$row->name;
        return $config;
    }

    private static function contextColumns(array $cfg): array
    {
        $cols=[];
        foreach ($cfg['tables'] as $alias=>$table) {
            $label=$alias==='t0'?'ANA KAYIT':($cfg['groups'][(int)substr($alias,1)-1]['name']??$table);
            foreach (self::columnsForTable($table) as $col) {
                $cols[]=['key'=>$alias.'.'.$col['key'],'label'=>$label.' / '.$col['key'],
                    'type'=>$alias==='t0'?$col['type']:'ilişkili çoklu değer','locked'=>$col['locked']];
            }
        }
        return $cols;
    }

    /** One result row per master; related values are accumulated in parent order. */
    private static function contextRows(System $system,array $cfg,array $chosen,int $max,?string $filterField=null,?string $filterValue=null): array
    {
        $main=$cfg['base_table'];$mainKey=$cfg['base_key'];
        $available=array_column(self::columnsForTable($main),'key');
        $query=DB::table($main);
        if(in_array('deleted_at',$available,true))$query->whereNull('deleted_at');
        if(in_array('system_id',$available,true))$query->where('system_id',$system->id);
        if($filterField!==null){
            abort_unless($filterField==='t0.'.$mainKey,422,'Yalnızca tekil anahtar ile filtreleme yapılabilir.');
            $query->where($mainKey,$filterValue);
        }
        $masters=$query->orderBy($mainKey)->limit($max)->get();
        $output=[];
        foreach($masters as $master){
            $items=['t0'=>[$master]];
            foreach($cfg['groups'] as $g){
                $parents=$items[$g['from_alias']]??[];
                $values=[];$table=$g['table'];
                $cols=array_column(self::columnsForTable($table),'key');
                foreach($parents as $parent){
                    $foreign=$parent->{$g['from_key']}??null;
                    if($foreign===null)continue;
                    $q=DB::table($table)->where($g['to_key'],$foreign);
                    if(in_array('deleted_at',$cols,true))$q->whereNull('deleted_at');
                    if(in_array('system_id',$cols,true))$q->where('system_id',$system->id);
                    $order=in_array('id',$cols,true)?'id':$g['to_key'];
                    // Bound per parent, never return unlimited sensitive data.
                    foreach($q->orderBy($order)->limit(200)->get() as $related){$values[]=$related;}
                    abort_if(count($values)>500,422,'İlişkili kayıt sınırı aşıldı.');
                }
                $items[$g['alias']]=$values;
            }
            $line=[];
            foreach($chosen as $field){
                [$alias,$column]=explode('.',$field,2);
                if($alias==='t0'){$line[]=self::normalise($master->{$column}??null);continue;}
                $pieces=[];
                foreach($items[$alias]??[] as $record){$pieces[]=self::normalise($record->{$column}??null);}
                $line[]=implode("\n",$pieces);
            }
            $output[]=$line;
        }
        return $output;
    }

    private static function joinQuery(System $system, array $config)
    {
        $baseAlias = array_key_first($config['tables']);
        $query = DB::table($config['base_table'].' as '.$baseAlias);
        $baseCols = array_column(self::columnsForTable($config['base_table']), 'key');
        if (in_array('deleted_at', $baseCols, true)) $query->whereNull($baseAlias.'.deleted_at');
        if (in_array('system_id', $baseCols, true)) $query->where($baseAlias.'.system_id', $system->id);
        foreach ($config['joins'] as $step) {
            $alias = $step['alias'];
            $table = $step['table'];
            $cols = array_column(self::columnsForTable($table), 'key');
            $query->{$step['type']==='inner' ? 'join' : 'leftJoin'}($table.' as '.$alias,
                function ($join) use ($step, $alias, $cols, $system) {
                    $join->on($step['from_alias'].'.'.$step['from_key'], '=', $alias.'.'.$step['to_key']);
                    // Conditions belong in ON, otherwise LEFT JOIN becomes an INNER JOIN.
                    if (in_array('deleted_at', $cols, true)) $join->whereNull($alias.'.deleted_at');
                    if (in_array('system_id', $cols, true)) $join->where($alias.'.system_id', '=', $system->id);
                });
        }
        return $query;
    }

    private static function joinOrderColumn(string $table): string
    {
        $cols = array_column(self::columnsForTable($table), 'key');
        return in_array('id', $cols, true) ? 'id' : $cols[0];
    }

    private static function normalise($value): string
    {
        if ($value === null) return '';
        if ($value instanceof \DateTimeInterface) return $value->format('d.m.Y H:i');
        if (is_bool($value)) return $value ? 'Evet' : 'Hayır';
        if (!is_scalar($value)) return '';
        $value = (string)$value;
        return function_exists('mb_substr') ? mb_substr($value, 0, 1500, 'UTF-8') : substr($value, 0, 1500);
    }

    /** Process database-backed records in bounded batches, without a hard row cap. */
    public static function streamRows(System $system, string $key, array $chosen, callable $consumer): int
    {
        $meta = self::describe($system, $key);
        $allowed = array_column(array_filter($meta['columns'], static fn($c)=>!$c['locked']), 'key');
        if (!$chosen || count($chosen) !== count(array_unique($chosen)) || array_diff($chosen, $allowed)) {
            throw ValidationException::withMessages(['mapping_json'=>'Geçersiz veya tekrar eden kaynak sütunları.']);
        }
        if (str_starts_with($key, 'table:')) {
            $table = substr($key, 6);
            $all = array_column($meta['columns'], 'key');
            $query = DB::table($table);
            if (in_array('deleted_at', $all, true)) $query->whereNull('deleted_at');
            if (in_array('system_id', $all, true)) $query->where('system_id', $system->id);
            $order = in_array('id', $all, true) ? 'id' : $chosen[0];
            $query->orderBy($order);
            $count = 0;
            $query->select($chosen)->chunk(200, function ($part) use ($chosen, $consumer, &$count) {
                $rows = [];
                foreach ($part as $record) {
                    $rows[] = array_map(static fn($f) => self::normalise($record->{$f} ?? null), $chosen);
                }
                $consumer($rows, $count);
                $count += count($rows);
            });
            return $count;
        }
        if(str_starts_with($key,'context:')) {
            $cfg=self::contextConfig($system,$key);
            $total=0;
            $main=$cfg['base_table'];
            $query=DB::table($main);
            $cols=array_column(self::columnsForTable($main),'key');
            if(in_array('deleted_at',$cols,true))$query->whereNull('deleted_at');
            if(in_array('system_id',$cols,true))$query->where('system_id',$system->id);
            $query->orderBy($cfg['base_key'])->chunk(100,function($batch)use($system,$cfg,$chosen,$consumer,&$total){
                $records=[];
                foreach($batch as $base){
                    $one=self::contextRows($system,$cfg,$chosen,1,'t0.'.$cfg['base_key'],(string)$base->{$cfg['base_key']});
                    if($one)$records[]=$one[0];
                }
                if($records){$consumer($records,$total);$total+=count($records);}
            });
            return $total;
        }
        if (str_starts_with($key, 'join:')) {
            $config = self::joinConfig($system, $key);
            $query = self::joinQuery($system, $config);
            $select = [];
            foreach ($chosen as $i => $field) $select[] = $field.' as c'.$i;
            $query->select($select);
            foreach ($config['tables'] as $alias=>$table) $query->orderBy($alias.'.'.self::joinOrderColumn($table));
            $count = 0;
            $query->chunk(200, function ($part) use ($chosen, $consumer, &$count) {
                $rows = [];
                foreach ($part as $record) {
                    $row = [];
                    foreach ($chosen as $i => $_field) $row[] = self::normalise($record->{'c'.$i} ?? null);
                    $rows[] = $row;
                }
                $consumer($rows, $count);
                $count += count($rows);
            });
            return $count;
        }
        $rows = self::rows($system, $key, $chosen, PHP_INT_MAX, false);
        foreach (array_chunk($rows, 200) as $index => $chunk) $consumer($chunk, $index * 200);
        return count($rows);
    }

    /** V3.3: safe exact-match scoped read for form previews. Existing rows()/streamRows() untouched. */
    public static function filteredRows(System $system,string $key,array $chosen,string $filterField,string $value,int $max=100): array
    {
        $description=self::describe($system,$key);
        $allowed=array_column(array_filter($description['columns'],static fn($column)=>!$column['locked']),'key');
        if (!$chosen || count($chosen)!==count(array_unique($chosen))
            || array_diff($chosen,$allowed) || !in_array($filterField,$allowed,true) || $value==='') {
            throw ValidationException::withMessages(['source_key'=>'Gecersiz kaynak alanı veya filtre.']);
        }
        $max=max(1,min(100,$max));
        if (str_starts_with($key,'context:')) {
            $cfg=self::contextConfig($system,$key);
            abort_unless($filterField==='t0.'.$cfg['base_key'],422,'Context ana kayit anahtari secilmeli.');
            $q=self::editorScopedTable($system,$cfg['base_table']);
            self::editorExactWhere($q,$cfg['base_key'],$value);
            if(!$q->exists())return [];
            $grouped=self::editorContext($system,$key,$value);
            $groups=array_column($grouped['groups'],null,'alias');
            $line=[];
            foreach($chosen as $field){
                [$alias,$column]=explode('.',$field,2);
                $group=$groups[$alias];$i=array_search($column,$group['columns'],true);
                $line[]=implode("\n",array_map(static fn($r)=>$r[$i]??'', $group['rows']));
            }
            return [$line];
        }
        if (str_starts_with($key,'table:')) {
            $table=substr($key,6);
            $columns=array_column($description['columns'],'key');
            $query=DB::table($table);
            if (in_array('system_id',$columns,true)) $query->where('system_id',$system->id);
            if (in_array('deleted_at',$columns,true)) $query->whereNull('deleted_at');
            self::editorExactWhere($query,$filterField,$value);
            $records=$query->limit($max+1)->get($chosen);
            if ($records->count()>$max) throw ValidationException::withMessages(['source_key'=>'100 kayittan fazla sonuc var. Daha secici filtre kullanin.']);
            return $records->map(static fn($row)=>array_map(static fn($field)=>self::normalise($row->{$field}??null),$chosen))->all();
        }
        if (str_starts_with($key,'join:')) {
            $cfg=self::joinConfig($system,$key);
            $query=self::joinQuery($system,$cfg);
            self::editorExactWhere($query,$filterField,$value);
            $aliases=[];
            foreach ($chosen as $i=>$field) $aliases[]=$field.' as c'.$i;
            $records=$query->select($aliases)->limit($max+1)->get();
            if ($records->count()>$max) throw ValidationException::withMessages(['source_key'=>'100 kayittan fazla sonuc var. Daha secici filtre kullanin.']);
            return $records->map(static function($row) use($chosen){
                $values=[];
                foreach ($chosen as $i=>$_) $values[]=self::normalise($row->{'c'.$i}??null);
                return $values;
            })->all();
        }
        // QDMS lists/plans retain their existing row_data storage and column names.
        if (str_starts_with($key,'register:')) {
            $id=(int)substr($key,9);
            $reg=DB::table('qdms_live_registers')->where('id',$id)->where('system_id',$system->id)->whereNull('deleted_at')->first(['columns']);
            abort_unless($reg,404);
            $cols=json_decode((string)$reg->columns,true)?:[];
            $idx=array_search($filterField,$cols,true);
            $wanted=array_map(static fn($field)=>array_search($field,$cols,true),$chosen);
            $output=[];
            DB::table('qdms_live_register_rows')->where('register_id',$id)->whereNull('deleted_at')
                ->orderBy('sort_order')->orderBy('id')->select('row_data')->chunk(200,function($batch) use (&$output,$idx,$value,$wanted,$max){
                    foreach ($batch as $entry) {
                        $row=json_decode((string)$entry->row_data,true)?:[];
                        if ((string)($row[$idx]??'')!==$value) continue;
                        $output[]=array_map(static fn($column)=>(string)($row[$column]??''),$wanted);
                        if (count($output)>$max) throw ValidationException::withMessages(['source_key'=>'100 kayittan fazla sonuc var.']);
                    }
                });
            return $output;
        }
        $original=str_starts_with($key,'qdms:')?substr($key,5):$key;
        $result=QdmsEditorRead::exact($system,$original,$filterField,$value,$max);
        $wanted=array_map(static fn($field)=>array_search($field,$result['columns'],true),$chosen);
        return array_map(static fn($row)=>array_map(static fn($i)=>(string)($row[$i]??''),$wanted),$result['rows']);
    }

    /** V4.01: paged choices for authorised template / context previews. */
    public static function editorChoices(System $system,string $key,string $field,string $label,string $term,int $page): array
    {
        self::authorize($system);
        $meta=self::describe($system,$key);
        $safe=array_column(array_filter($meta['columns'],static fn($c)=>!$c['locked']),'key');
        abort_unless(in_array($field,$safe,true)&&in_array($label,$safe,true),422,'Gecersiz secim alani.');
        if(str_starts_with($key,'register:')||str_starts_with($key,'qdms:')) {
            return QdmsEditorRead::choices($system,str_starts_with($key,'qdms:')?substr($key,5):$key,$field,$label,$term,$page);
        }
        if(str_starts_with($key,'context:')) {
            $cfg=self::contextConfig($system,$key);
            abort_unless($field==='t0.'.$cfg['base_key']&&str_starts_with($label,'t0.'),422,'Context icin ana kayit anahtari ve ana alan secin.');
            $q=self::editorScopedTable($system,$cfg['base_table']);
            $field=substr($field,3);$label=substr($label,3);
        } elseif(str_starts_with($key,'join:')) {
            $q=self::joinQuery($system,self::joinConfig($system,$key));
        } else {
            $q=self::editorScopedTable($system,substr($key,6));
        }
        $q->select($field.' as choice_id',$label.' as choice_label');
        return QdmsEditorRead::pageChoices($q,$term,$page);
    }

    /** Opt-in exact lookup for the shared editor; legacy filteredRows remains unchanged. */
    public static function studioExact(System $system,string $key,array $fields,string $filter,string $value): array
    {
        self::authorize($system);
        $meta=self::describe($system,$key);
        $safe=array_column(array_filter($meta['columns'],static fn($c)=>!$c['locked']),'key');
        abort_unless($fields && count(array_unique($fields))===count($fields) && !array_diff($fields,$safe) && in_array($filter,$safe,true) && $value!=='',422,'Geçersiz kaynak veya ilişki alanı.');
        if (str_starts_with($key,'context:')) {
            abort_unless($filter===self::editorContextKey($system,$key),422,'Gruplu kaynakta ana kayıt kimliği kullanılmalıdır.');
            $aliases=array_unique(array_map(static fn($f)=>explode('.',$f,2)[0],$fields));
            abort_unless(count($aliases)===1,422,'Bir dinamik tabloda aynı ilişkili gruba ait sütunları seçin; farklı grupları ayrı tablo olarak ekleyin.');
            $result=self::editorContext($system,$key,$value);
            foreach($result['groups'] as $group){
                if($group['alias']!==reset($aliases))continue;
                $indices=array_map(static fn($f)=>array_search(explode('.',$f,2)[1],$group['columns'],true),$fields);
                abort_if(in_array(false,$indices,true),422,'İlişkili sütun bulunamadı.');
                return array_map(static fn($r)=>array_map(static fn($i)=>$r[$i]??'', $indices),$group['rows']);
            }
            abort(422,'İlişkili grup bulunamadı.');
        }
        if(str_starts_with($key,'join:')){
            $cfg=self::joinConfig($system,$key);$q=self::joinQuery($system,$cfg);
            foreach($cfg['tables'] as $alias=>$table)$q->orderBy($alias.'.'.self::joinOrderColumn($table));
        }else{
            $table=substr($key,6);$q=self::editorScopedTable($system,$table);$q->orderBy(self::joinOrderColumn($table));
        }
        self::editorExactWhere($q,$filter,$value);
        $select=[];foreach($fields as $i=>$field)$select[]=$field.' as c'.$i;
        $records=$q->select($select)->limit(201)->get();
        abort_if($records->count()>200,422,'200 satır sınırı aşıldı; eksik veri aktarılmadı.');
        return $records->map(static fn($r)=>array_map(static fn($i)=>self::normalise($r->{'c'.$i}??null),array_keys($fields)))->all();
    }

    private static function editorScopedTable(System $system,string $table)
    {
        $cols=array_column(self::columnsForTable($table),'key');
        $q=DB::table($table);
        if(in_array('deleted_at',$cols,true))$q->whereNull('deleted_at');
        if(in_array('system_id',$cols,true))$q->where('system_id',$system->id);
        return $q;
    }

    private static function editorExactWhere($q,string $field,string $value): void
    {
        $column=$q->getGrammar()->wrap($field);
        $q->whereRaw("CAST($column AS BINARY) = CAST(? AS BINARY)",[$value]);
    }

    /** V4.01: one master and separate related rows; no writes, no flattened values. */
    public static function editorContext(System $system,string $key,string $value): array
    {
        self::authorize($system);
        $cfg=self::contextConfig($system,$key);
        $q=self::editorScopedTable($system,$cfg['base_table']);
        self::editorExactWhere($q,$cfg['base_key'],$value);
        $masters=$q->limit(2)->get();
        abort_unless($masters->count()===1,422,$masters->isEmpty()?'Ana kayit bulunamadi.':'Ana kayit anahtari benzersiz degil.');
        $items=['t0'=>$masters->all()];$groups=[];$parentIndices=['t0'=>[null]];
        foreach($cfg['groups'] as $g){
            $alias=$g['alias'];$items[$alias]=[];$parentIndices[$alias]=[];
            foreach($items[$g['from_alias']]??[] as $parentIndex=>$parent){
                $v=$parent->{$g['from_key']}??null;if($v===null)continue;
                $q=self::editorScopedTable($system,$g['table'])->where($g['to_key'],$v);
                $batch=$q->orderBy(self::joinOrderColumn($g['table']))->limit(201)->get();
                abort_if($batch->count()>200,422,'Iliskili kayit siniri asildi; eksik veri aktarilmadi.');
                foreach($batch as $row){$items[$alias][]=$row;$parentIndices[$alias][]=$parentIndex;}
                abort_if(count($items[$alias])>500,422,'Iliskili grup siniri asildi.');
            }
        }
        foreach($cfg['tables'] as $alias=>$table){
            $cols=array_column(array_filter(self::columnsForTable($table),static fn($c)=>!$c['locked']),'key');
            $rows=array_map(static fn($r)=>array_map(static fn($c)=>self::normalise($r->{$c}??null),$cols),$items[$alias]);
            $groups[]=['key'=>$key,'alias'=>$alias,'name'=>$alias==='t0'?'Ana kayit':($cfg['groups'][(int)substr($alias,1)-1]['name']??$table), 'columns'=>$cols,'rows'=>$rows,'parent_alias'=>$alias==='t0'?null:($cfg['groups'][(int)substr($alias,1)-1]['from_alias']??null),'parent_indices'=>$parentIndices[$alias]];
        }
        return ['key'=>$key,'groups'=>$groups];
    }

    public static function editorContextKey(System $system,string $key): string
    {
        self::authorize($system);
        return 't0.'.self::contextConfig($system,$key)['base_key'];
    }

    /** @return array{key:string,name:string,columns:array<int,array{key:string,label:string,type:string,locked:bool}>,global:bool} */
    public static function describe(System $system, string $key): array
    {
        self::checkSource($system, $key);
        if ($key === 'qdms:documents' || $key === 'qdms:members') {
            $original = QdmsSourceCatalog::list($system);
            $selected = collect($original)->firstWhere('key', substr($key, 5));
            $columns = $selected['columns'] ?? [];
            return ['key' => $key, 'name' => (string) ($selected['name'] ?? $key),
                'columns' => array_map(static fn ($name) => ['key'=>(string)$name,'label'=>(string)$name,
                    'type'=>'metin','locked'=>false], $columns), 'global'=>false];
        }
        if(str_starts_with($key,'context:')) {
            $cfg=self::contextConfig($system,$key);
            return ['key'=>$key,'name'=>$cfg['name'],'columns'=>self::contextColumns($cfg),'master_key'=>'t0.'.$cfg['base_key'],
                'global'=>!in_array('system_id',array_column(self::columnsForTable($cfg['base_table']),'key'),true)];
        }
        if (str_starts_with($key, 'join:')) {
            $cfg = self::joinConfig($system, $key);
            $columns = [];
            foreach ($cfg['tables'] as $alias=>$table) {
                foreach (self::columnsForTable($table) as $col) {
                    $columns[] = ['key'=>$alias.'.'.$col['key'], 'label'=>$table.'.'.$col['key'],
                        'type'=>$col['type'], 'locked'=>$col['locked']];
                }
            }
            return ['key'=>$key,'name'=>$cfg['name'],'columns'=>$columns,
                'global'=>!collect($cfg['tables'])->contains(fn($table) => in_array('system_id', array_column(self::columnsForTable($table), 'key'), true))];
        }
        if (str_starts_with($key, 'register:')) {
            $id = substr($key, 9);
            abort_unless(ctype_digit($id), 404);
            $reg = DB::table('qdms_live_registers')->where('system_id', $system->id)
                ->where('id', (int)$id)->whereNull('deleted_at')->first();
            abort_unless($reg, 404);
            $columns = json_decode((string)$reg->columns, true);
            $columns = is_array($columns) ? array_values($columns) : [];
            return ['key'=>$key,'name'=>'QDMS / '.$reg->title,'global'=>false,
                'columns'=>array_map(static fn ($name) => ['key'=>(string)$name,'label'=>(string)$name,
                    'type'=>'metin','locked'=>false], $columns)];
        }
        $table = substr($key, 6);
        abort_unless(str_starts_with($key, 'table:') && preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', $table), 404);
        $schema = Schema::connection(DB::getDefaultConnection());
        $columns = [];
        foreach ($schema->getColumns($table) as $column) {
            $name = (string)($column['name'] ?? '');
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', $name)) continue;
            $type = (string)($column['type_name'] ?? $column['type'] ?? '');
            $columns[] = ['key'=>$name,'label'=>$name,'type'=>$type,
                'locked'=>self::lockedColumn($name, $type)];
        }
        if (!$columns) {
            foreach ($schema->getColumnListing($table) as $name) {
                $columns[] = ['key'=>$name,'label'=>$name,'type'=>'',
                    'locked'=>self::lockedColumn($name, '')];
            }
        }
        $names = array_column($columns, 'key');
        return ['key'=>$key,'name'=>'MKWeP / '.$table,'columns'=>$columns,
            'global'=>!in_array('system_id', $names, true)];
    }

    public static function rows(System $system, string $key, array $chosen, int $max = 5, bool $strict = true): array
    {
        $description = self::describe($system, $key);
        $allowed = [];
        foreach ($description['columns'] as $col) {
            if (!$col['locked']) $allowed[$col['key']] = true;
        }
        if (!$chosen || count(array_unique($chosen)) !== count($chosen)) {
            throw ValidationException::withMessages(['mapping_json'=>'Benzersiz ve geçerli sütunlar seçilmelidir.']);
        }
        foreach ($chosen as $field) {
            if (!is_string($field) || !isset($allowed[$field])) {
                throw ValidationException::withMessages(['mapping_json'=>'Kaynakta olmayan veya korunan alan secildi.']);
            }
        }
        if(str_starts_with($key,'context:')) {
            return self::contextRows($system,self::contextConfig($system,$key),$chosen,$max);
        }
        if (str_starts_with($key, 'join:')) {
            $cfg = self::joinConfig($system, $key);
            $query = self::joinQuery($system, $cfg);
            $aliases = [];
            foreach ($chosen as $i => $field) $aliases[] = $field.' as c'.$i;
            $query->select($aliases);
            foreach ($cfg['tables'] as $alias=>$table) $query->orderBy($alias.'.'.self::joinOrderColumn($table));
            $records = $query->limit($max)->get();
            return $records->map(static function($record) use ($chosen) {
                $result = [];
                foreach ($chosen as $i => $_field) $result[] = self::normalise($record->{'c'.$i} ?? null);
                return $result;
            })->all();
        }
        if (str_starts_with($key, 'table:')) {
            $table = substr($key, 6);
            $baseCols = array_column($description['columns'], 'key');
            $query = DB::table($table);
            if (in_array('deleted_at', $baseCols, true)) $query->whereNull('deleted_at');
            if (in_array('system_id', $baseCols, true)) $query->where('system_id', $system->id);
            if (in_array('id', $baseCols, true)) $query->orderBy('id');
            else $query->orderBy($chosen[0]);
            // max+1 prevents silently truncating a large live list on binding/refresh.
            $records = $query->limit($max+($strict ? 1 : 0))->get($chosen);
            if ($strict && $records->count() > $max) {
                throw ValidationException::withMessages(['source_key'=>
                    "Kaynakta {$max} satirdan fazla kayit var. Eksik liste olusturulmamasi icin aktarim durduruldu. Filtreli kaynak ozelligi daha sonra eklenebilir."]);
            }
            return $records->map(static function ($record) use ($chosen) {
                return array_map(static function($field) use ($record) {
                    $value = $record->{$field} ?? null;
                    if ($value === null) return '';
                    if ($value instanceof \DateTimeInterface) return $value->format('d.m.Y H:i');
                    if (is_bool($value)) return $value ? 'Evet' : 'Hayir';
                    if (is_scalar($value)) {
                        $text = (string)$value;
                        return function_exists('mb_substr') ? mb_substr($text, 0, 1500, 'UTF-8') : substr($text, 0, 1500);
                    }
                    return '';
                }, $chosen);
            })->all();
        }
        $originalKey = str_starts_with($key, 'qdms:') ? substr($key, 5) : $key;
        $source = QdmsSourceCatalog::get($system, $originalKey);
        $indices = array_map(static fn($field) => array_search($field, $source['columns'], true), $chosen);
        $rows = $source['rows'];
        if ($strict && count($rows) > $max) {
            throw ValidationException::withMessages(['source_key'=>"Kaynakta {$max} satirdan fazla kayit var."]);
        }
        return array_map(static fn($row) => array_map(static fn($i) => (string)($row[$i] ?? ''), $indices), array_slice($rows, 0, $max));
    }
}
