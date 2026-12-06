<?php
namespace App\Support;

use App\Models\Qdms\System;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The only allowed read-only providers for document field/table binding. */
final class QdmsSourceCatalog
{
    public static function list(System $system): array
    {
        $sources = [
            ['key'=>'documents','name'=>'Yayınlı Doküman Ana Listesi','columns'=>['Doküman No','Doküman Adı','Tür','Revizyon','Yayın Tarihi']],
            ['key'=>'members','name'=>'KYS Personeli / Üyeler','columns'=>['Personel','KYS Görevi']],
        ];
        $registers=DB::table('qdms_live_registers')->where('system_id',$system->id)->whereNull('deleted_at')
            ->orderBy('title')->get(['id','title','columns']);
        foreach ($registers as $reg) {
            $columns=json_decode((string)$reg->columns,true);
            if (!is_array($columns) || count($columns)<1) continue;
            $sources[]=['key'=>'register:'.$reg->id,'name'=>'Liste/Plan: '.$reg->title,
                'columns'=>array_values(array_map('strval',$columns))];
        }
        return $sources;
    }
    public static function get(System $system,string $key): array
    {
        $key=trim($key);
        if (str_starts_with($key,'join:')) {
            QdmsDynamicSourceCatalog::authorize($system);
            $meta=QdmsDynamicSourceCatalog::describe($system,$key);
            $cols=array_column(array_filter($meta['columns'],static fn($c)=>!$c['locked']),'key');
            if (!$cols) abort(422,'Kaynakta kullanilabilir sutun yok.');
            return ['key'=>$key,'name'=>$meta['name'],'columns'=>$cols,
                'rows'=>QdmsStudioRead::all($system,$key,$cols,200)];
        }
        if ($key==='members') {
            $members=DB::table('qdms_members as m')->join('users as u','u.id','=','m.user_id')
                ->where('m.system_id',$system->id)->orderBy('u.name')->limit(200)->get(['u.id','u.name','m.role']);
            $roles=['owner'=>'Sahip','manager'=>'Yönetici','editor'=>'Düzenleyici','viewer'=>'Görüntüleyici'];
            $rows=$members->map(fn($m)=>[(string)$m->name, $roles[$m->role]??(string)$m->role])->all();
            $ownerId=(int)$system->owner_user_id;
            if($ownerId && !$members->contains('id',$ownerId)) {
                $owner=DB::table('users')->where('id',$ownerId)->first(['name']);
                if($owner) $rows[]=[$owner->name,'KYS Sahibi'];
            }
            return ['key'=>$key,'name'=>'KYS Personeli / Üyeler','columns'=>['Personel','KYS Görevi'],'rows'=>$rows];
        }
        if ($key==='documents') {
            $docs=DB::table('qdms_documents as d')->join('qdms_document_versions as v','v.document_id','=','d.id')
                ->leftJoin('qdms_document_types as t','t.id','=','d.type_id')
                ->where('d.system_id',$system->id)->whereNull('d.deleted_at')->where('v.status','published')
                ->whereRaw('v.id = (SELECT MAX(v2.id) FROM qdms_document_versions v2 WHERE v2.document_id=d.id AND v2.status=?)',['published'])
                ->orderBy('d.doc_no')->limit(200)->get(['d.doc_no','d.title','t.name as type_name','v.revision_no','v.published_at']);
            $rows=$docs->map(fn($d)=>[(string)$d->doc_no,(string)$d->title,(string)($d->type_name??''),
                'R'.str_pad((string)$d->revision_no,2,'0',STR_PAD_LEFT),
                $d->published_at ? date('d.m.Y',strtotime((string)$d->published_at)):''])->all();
            return ['key'=>$key,'name'=>'Yayınlı Doküman Ana Listesi','columns'=>['Doküman No','Doküman Adı','Tür','Revizyon','Yayın Tarihi'],'rows'=>$rows];
        }
        if (preg_match('/^register:([1-9][0-9]{0,17})$/D',$key,$match)) {
            $reg=DB::table('qdms_live_registers')->where('system_id',$system->id)->whereNull('deleted_at')
                ->find((int)$match[1]);
            if (!$reg) abort(404,'KYS veri kaynağı bulunamadı.');
            $cols=json_decode((string)$reg->columns,true) ?: [];
            if (!is_array($cols) || count($cols)<1) abort(422,'Kaynak sütunları geçersiz.');
            $rows=DB::table('qdms_live_register_rows')->where('register_id',$reg->id)->whereNull('deleted_at')
                ->orderBy('sort_order')->orderBy('id')->limit(200)->pluck('row_data')
                ->map(function($raw) use ($cols) {
                    $arr=json_decode((string)$raw,true) ?: [];
                    return array_map(fn($v)=>is_scalar($v)?(string)$v:'',array_slice(array_pad($arr,count($cols),''),0,count($cols)));
                })->all();
            return ['key'=>$key,'name'=>'Liste/Plan: '.$reg->title,'columns'=>array_values($cols),'rows'=>$rows];
        }
        throw ValidationException::withMessages(['content_json'=>'İzin verilmeyen veri kaynağı.']);
    }
    /** Server-side snapshot, not arbitrary user SQL or unverified client-supplied rows. */
    public static function apply(System $system,array &$content,array $bindings): void
    {
        if (count($bindings)>50) throw ValidationException::withMessages(['content_json'=>'En fazla 50 kaynak bağlantısı kullanılabilir.']);
        $found=[]; $snap=[];
        $content['blocks'] ??= [];
        foreach ($content['blocks'] as &$block) {
            $id=(string)($block['id']??'');
            if (!isset($bindings[$id])) continue;
            if (($block['type']??'')!=='table' || ($block['origin']??'')!=='user')
                throw ValidationException::withMessages(['content_json'=>'Veri bağlantıları yalnızca kullanıcı tarafından eklenen tablo bloklarına uygulanabilir.']);
            $binding=$bindings[$id];
            if (!is_array($binding) || !is_string($binding['key']??null))
                throw ValidationException::withMessages(['content_json'=>'Veri kaynağı tanımı geçersiz.']);
            $source=self::get($system,$binding['key']);
            if (str_starts_with($binding['key'],'register:') && QdmsAccess::can($system,'edit')) {
                $full=QdmsEditorRead::all($system,$binding['key'],200);
                $source['rows']=$full['rows'];
            }
            $available=$source['columns'];
            $requested=$binding['columns']??$available;
            if (!is_array($requested) || !$requested || count($requested)!==count(array_unique($requested)))
                throw ValidationException::withMessages(['content_json'=>'Bağlı kaynak sütun seçimi geçersiz.']);
            foreach($requested as $name) if(!in_array($name,$available,true))
                throw ValidationException::withMessages(['content_json'=>'Veri kaynağında tanımsız sütun seçildi.']);
            $indices=array_map(fn($name)=>array_search($name,$available,true),$requested);
            $columns=array_values($requested);
            $rows=array_map(fn($row)=>array_map(fn($i)=>$row[$i]??'', $indices),$source['rows']);
            if(count($rows)>200)
                throw ValidationException::withMessages(['content_json'=>'Veri kaynağında en fazla 200 satır kullanılabilir.']);
            $headers=$binding['headers']??$columns;
            if(!is_array($headers)||count($headers)!==count($columns)) throw ValidationException::withMessages(['content_json'=>'Görünen sütun başlıkları geçersiz.']);
            $headers=array_values(array_map(static fn($x)=>mbLimit(trim((string)$x),180),$headers));
            foreach($headers as $i=>$h)if($h==='')$headers[$i]=$columns[$i];
            $block['columns']=$headers;
            $lines=[];
            foreach($rows as $row) {
                $cells=[];
                foreach($row as $cell) $cells[]=str_replace(["\r","\n","|"],[' ',' ','/'],mbLimit((string)$cell,120));
                $lines[]=implode(' | ',$cells);
            }
            $data=implode("\n",$lines);
            if(strlen($data)>120000) throw ValidationException::withMessages(['content_json'=>'Bu tablo kontrollü sürüm için çok büyük. Kaynaktaki satır veya sütun sayısını azaltın.']);
            $content['values'][$id]=$data;
            $snap[$id]=['key'=>$source['key'],'name'=>$source['name'],'captured_at'=>now()->toIso8601String(),
                'columns'=>$columns,'headers'=>$headers,'row_count'=>count($rows)];
            $found[$id]=true;
        }
        unset($block);
        foreach(array_keys($bindings) as $id) if(!isset($found[$id])) throw ValidationException::withMessages(['content_json'=>'Silinmiş veya geçersiz bloğa kaynak bağlanamaz.']);
        $content['source_bindings']=$snap;
    }
}
/** Keep all bound values short, portable across mbstring configurations. */
function mbLimit(string $v,int $n): string { return function_exists('mb_substr') ? mb_substr($v,0,$n,'UTF-8') : substr($v,0,$n); }
