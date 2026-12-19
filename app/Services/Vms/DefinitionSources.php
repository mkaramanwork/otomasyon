<?php
namespace App\Services\Vms;
use Illuminate\Support\Facades\DB;
final class DefinitionSources {
    private const MAP = [
        'parameter'=>['model'=>\App\Models\LabParameter::class,'tables'=>['lab_parameters'],'name'=>'parameter','fields'=>['id','parameter','sample_type','method_tr','method_en','method_ru','unit','scope','uncertainty']],
        'reference'=>['model'=>\App\Models\ExternalDocument::class,'tables'=>['external_documents'],'name'=>'title','fields'=>['id','title','document_code','institution','revision_no','publish_date','review_date','url']],
        'equipment'=>['model'=>\App\Models\Equipment::class,'tables'=>['equipment','equipments'],'name'=>'name','fields'=>['id','tag','name','brand','model','serial_no','status','calibration_due_at','purchase_date']],
    ];
    public function schema(string $type): ?array {
        $cfg=self::MAP[$type] ?? null; if (!$cfg) return null;
        $tables=$cfg['tables']; $connection=null;
        if (class_exists($cfg['model'])) { $model=new $cfg['model']; array_unshift($tables,$model->getTable()); $connection=$model->getConnectionName(); }
        $db=DB::connection($connection); $schema=$db->getSchemaBuilder();
        $fallback=null;
        foreach(array_unique($tables) as $table) {
            if (!$schema->hasTable($table)) continue;
            $columns=$schema->getColumnListing($table);
            if (!in_array('id',$columns,true) || !in_array($cfg['name'],$columns,true)) continue;
            $candidate=['connection'=>$connection,'table'=>$table,'name'=>$cfg['name'],'fields'=>array_values(array_intersect($cfg['fields'],$columns))];
            $fallback ??= $candidate;
            if($db->table($table)->exists()) return $candidate;
        }
        return $fallback;
    }
    public function search(string $type, string $q, ?array $schema=null): ?\Illuminate\Pagination\LengthAwarePaginator {
        $s=$schema ?? $this->schema($type); if (!$s) return null;
        return DB::connection($s['connection'])->table($s['table'])->select($s['fields'])->when($q!=='',function($b) use($s,$q){ $b->where(function($b) use($s,$q){ foreach(array_intersect([$s['name'],'tag','model','serial_no','document_code','method_tr'],$s['fields']) as $field) $b->orWhere($field,'like','%'.$q.'%'); }); })->orderBy($s['name'])->orderBy('id')->paginate(25,['*'],'source_page')->withQueryString()->through(fn($r)=>(array)$r);
    }
    public function find(string $type, int $id): ?array {
        $s=$this->schema($type); if (!$s) return null;
        $r=DB::connection($s['connection'])->table($s['table'])->select($s['fields'])->where('id',$id)->first();
        return $r ? ['key'=>$s['table'].':'.$id,'data'=>(array)$r,'name'=>(string)$r->{$s['name']}] : null;
    }
}
