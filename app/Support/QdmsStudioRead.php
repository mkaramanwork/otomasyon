<?php
namespace App\Support;

use App\Models\Qdms\System;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Read-only bridge. Registered lists keep their configured columns and stored row_data. */
final class QdmsStudioRead
{
    public static function dynamicAllowed(System $system): bool
    {
        $user=auth()->user();
        if (!$user || !method_exists($user,'hasRole') || !$user->hasRole('admin')) return false;
        return (int)$system->owner_user_id===(int)$user->id || in_array(DB::table('qdms_members')->where('system_id',$system->id)->where('user_id',$user->id)->value('role'),['owner','manager'],true);
    }
    public static function catalog(System $system): array
    {
        QdmsAccess::check($system,'edit');
        $legacy=QdmsSourceCatalog::list($system);
        if (!self::dynamicAllowed($system)) return $legacy;
        QdmsDynamicSourceCatalog::authorize($system);
        foreach (QdmsDynamicSourceCatalog::sources($system) as $s) {
            if ($s['locked'] || str_starts_with($s['key'],'register:') || str_starts_with($s['key'],'qdms:')) continue;
            $legacy[]=$s;
        }
        return $legacy;
    }
    public static function isDynamic(string $key): bool { return (bool)preg_match('/^(table|join|context):/D',$key); }
    public static function source(System $system,string $key): array
    {
        QdmsAccess::check($system,'edit');
        if (!self::isDynamic($key)) return QdmsSourceCatalog::get($system,$key);
        QdmsDynamicSourceCatalog::authorize($system);
        $meta=QdmsDynamicSourceCatalog::describe($system,$key);
        $cols=array_column(array_filter($meta['columns'],static fn($c)=>!$c['locked']),'key');
        $rows=$cols?QdmsDynamicSourceCatalog::rows($system,$key,$cols,200,false):[];
        return ['key'=>$key,'name'=>$meta['name'],'columns'=>$cols,'rows'=>$rows,'direct'=>true,'master_key'=>$meta['master_key']??null];
    }
    public static function all(System $system,string $key,array $fields,int $limit=200): array
    {
        QdmsAccess::check($system,'edit');
        $key=str_starts_with($key,'qdms:')?substr($key,5):$key;
        if (self::isDynamic($key)) {
            QdmsDynamicSourceCatalog::authorize($system);
            // For Context, use the existing flattened list semantics only when explicitly requesting a full list.
            $out=[];
            QdmsDynamicSourceCatalog::streamRows($system,$key,$fields,static function($rows)use(&$out,$limit){
                if(count($out)+count($rows)>$limit) self::fail('Kaynak satır sınırını aşıyor; eksik liste üretilmedi.');
                array_push($out,...$rows);
            });
            return $out;
        }
        $src=QdmsEditorRead::all($system,$key,$limit);
        return self::project($src,$fields);
    }
    public static function filtered(System $system,string $key,array $fields,string $filter,string $value): array
    {
        QdmsAccess::check($system,'edit');
        if (self::isDynamic($key)) {
            QdmsDynamicSourceCatalog::authorize($system);
            return QdmsDynamicSourceCatalog::studioExact($system,$key,$fields,$filter,$value);
        }
        $key=str_starts_with($key,'qdms:')?substr($key,5):$key;
        return self::project(QdmsEditorRead::exact($system,$key,$filter,$value,200),$fields);
    }
    private static function project(array $source,array $fields): array
    {
        $indices=[];
        foreach($fields as $field){
            $matches=array_keys($source['columns'],$field,true);
            if(count($matches)!==1) self::fail('Sütun bulunamadı veya benzersiz değil: '.$field);
            $indices[]=$matches[0];
        }
        return array_map(static fn($row)=>array_map(static fn($i)=>(string)($row[$i]??''),$indices),$source['rows']);
    }
    private static function fail(string $msg): never { throw ValidationException::withMessages(['source'=>$msg]); }
}
