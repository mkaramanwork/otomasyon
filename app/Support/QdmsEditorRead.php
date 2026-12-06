<?php
namespace App\Support;

use App\Models\Qdms\System;
use Illuminate\Support\Facades\DB;

/** V4.01: read-only, scoped, paginated access; legacy live table paths are unchanged. */
final class QdmsEditorRead
{
    private static function source(System $system,string $key): array
    {
        QdmsAccess::check($system,'edit');
        if(preg_match('/^register:([1-9][0-9]{0,17})$/D',$key,$m)){
            $reg=DB::table('qdms_live_registers')->where('system_id',$system->id)->whereNull('deleted_at')->find($m[1]);
            abort_unless($reg,404);
            $cols=json_decode((string)$reg->columns,true);
            abort_unless(is_array($cols)&&count($cols)>0,422);
            $q=DB::table('qdms_live_register_rows')->where('register_id',$reg->id)->whereNull('deleted_at')->selectRaw('sort_order as ord0, id as ord1');
            foreach(array_values($cols) as $i=>$c){$q->selectRaw("CASE WHEN JSON_TYPE(JSON_EXTRACT(row_data, '$[$i]')) IN ('STRING','INTEGER','DOUBLE','BOOLEAN') THEN JSON_UNQUOTE(JSON_EXTRACT(row_data, '$[$i]')) ELSE '' END as c$i");}
            return ['key'=>$key,'name'=>'Liste/Plan: '.$reg->title,'columns'=>array_values($cols),'query'=>$q];
        }
        if($key==='documents'){
            $q=DB::table('qdms_documents as d')->join('qdms_document_versions as v','v.document_id','=','d.id')->leftJoin('qdms_document_types as t','t.id','=','d.type_id')
                ->where('d.system_id',$system->id)->whereNull('d.deleted_at')->where('v.status','published')
                ->whereRaw('v.id = (SELECT MAX(v2.id) FROM qdms_document_versions v2 WHERE v2.document_id=d.id AND v2.status=?)',['published'])
                ->selectRaw("d.id as ord0,v.id as ord1,d.doc_no as c0,d.title as c1,COALESCE(t.name,'') as c2,CONCAT('R',IF(v.revision_no<10,CONCAT('0',v.revision_no),v.revision_no)) as c3,COALESCE(DATE_FORMAT(v.published_at,'%d.%m.%Y'),'') as c4");
            return ['key'=>$key,'name'=>'Yayınlı Doküman Ana Listesi','columns'=>['Doküman No','Doküman Adı','Tür','Revizyon','Yayın Tarihi'],'query'=>$q];
        }
        if($key==='members'){
            $q=DB::table('qdms_members as m')->join('users as u','u.id','=','m.user_id')->where('m.system_id',$system->id)
                ->selectRaw("u.id as ord0,m.id as ord1,u.name as c0,CASE m.role WHEN 'owner' THEN 'Sahip' WHEN 'manager' THEN 'Yönetici' WHEN 'editor' THEN 'Düzenleyici' WHEN 'viewer' THEN 'Görüntüleyici' ELSE m.role END as c1");
            $owner=DB::table('users')->where('id',$system->owner_user_id)->whereNotExists(function($q)use($system){$q->selectRaw('1')->from('qdms_members as m')->where('m.system_id',$system->id)->whereColumn('m.user_id','users.id');})->selectRaw("id as ord0,id as ord1,name as c0, 'KYS Sahibi' as c1");
            $q->unionAll($owner);
            return ['key'=>$key,'name'=>'KYS Personeli / Üyeler','columns'=>['Personel','KYS Görevi'],'query'=>$q];
        }
        abort(422,'Gecersiz kaynak.');
    }
    private static function index(array $source,string $field): int
    {
        $i=array_keys($source['columns'],$field,true);
        abort_unless(count($i)===1,422,'Sutun bulunamadi veya benzersiz degil.');
        return $i[0];
    }
    public static function pageChoices($query,string $term,int $page): array
    {
        $q=DB::query()->fromSub($query,'choices')->whereNotNull('choice_id')->whereRaw("CAST(choice_id AS CHAR) <> ''");
        if($term!=='')$q->where(function($q)use($term){$q->whereRaw('LOCATE(LOWER(?),LOWER(CAST(choice_id AS CHAR)))>0',[$term])->orWhereRaw('LOCATE(LOWER(?),LOWER(CAST(choice_label AS CHAR)))>0',[$term]);});
        $rows=$q->selectRaw('CAST(choice_id AS BINARY) as id, MIN(CAST(choice_label AS CHAR)) as label')->groupByRaw('CAST(choice_id AS BINARY)')->orderBy('id')->offset((max(1,$page)-1)*50)->limit(51)->get();
        return ['items'=>$rows->take(50)->map(static fn($r)=>['id'=>(string)$r->id,'label'=>(string)($r->label??$r->id).' ('.$r->id.')'])->values()->all(),'page'=>$page,'has_more'=>$rows->count()>50];
    }
    public static function choices(System $system,string $key,string $field,string $label,string $term,int $page): array
    {
        $s=self::source($system,$key);$i=self::index($s,$field);$j=self::index($s,$label);
        $q=DB::query()->fromSub($s['query'],'source_rows')->select("c$i as choice_id","c$j as choice_label");
        return self::pageChoices($q,$term,$page);
    }
    public static function all(System $system,string $key,int $max=200): array
    {
        $s=self::source($system,$key);
        $rows=DB::query()->fromSub($s['query'],'source_rows')->orderBy('ord0')->orderBy('ord1')->limit($max+1)->get();
        abort_if($rows->count()>$max,422,'Kaynak satır sınırını aşıyor; eksik liste üretilmedi.');
        unset($s['query']);$s['rows']=$rows->map(static fn($r)=>array_map(static fn($i)=>(string)($r->{'c'.$i}??''),array_keys($s['columns'])))->all();
        return $s;
    }
    public static function exact(System $system,string $key,string $field,string $value,int $max=100): array
    {
        $s=self::source($system,$key);$i=self::index($s,$field);
        $rows=DB::query()->fromSub($s['query'],'source_rows')->whereRaw("CAST(c$i AS BINARY) = CAST(? AS BINARY)",[$value])->orderBy('ord0')->orderBy('ord1')->limit($max+1)->get();
        abort_if($rows->count()>$max,422,'Kayit siniri asildi veya anahtar benzersiz degil.');
        unset($s['query']);$s['rows']=$rows->map(static fn($r)=>array_map(static fn($i)=>(string)($r->{'c'.$i}??''),array_keys($s['columns'])))->all();
        return $s;
    }
}
