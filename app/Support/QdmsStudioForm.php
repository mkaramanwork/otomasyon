<?php
namespace App\Support;

use App\Models\Qdms\System;
use Illuminate\Validation\ValidationException;

/** Explicit opt-in derived form instance; original document content remains immutable. */
final class QdmsStudioForm
{
    private static function fail(string $msg): never { throw ValidationException::withMessages(['form'=>$msg]); }
    public static function bindings(array $content): array
    {
        $out=[];
        foreach($content['blocks']??[] as $block){
            if(!is_array($block))continue;
            $type=$block['type']??'';
            $binding=match($type){'field'=>$block['source_binding']??null,'paragraph'=>$block['inline_data']??null,'table'=>$block['table_design']['dynamic_rows']??null,default=>null};
            if($type==='table')foreach($block['table_design']['cell_bindings']??[] as $pos=>$cell){
                $out[(string)$block['id'].'#'.$pos]=[$block,$cell+['cell_position'=>$pos]];
            }
            if(!is_array($binding)||empty($binding['source_key'])||!in_array($binding['record_mode']??null,['active','manual','all'],true))continue;
            if($type==='table'&&empty($binding['enabled']))continue;
            if($type==='paragraph'&&empty($binding['items']))continue;
            $out[(string)$block['id']]=[$block,$binding];
        }
        return $out;
    }
    public static function requiresRecord(array $content): bool
    {
        if(!empty($content['layout']['page']['form_context']['source']))return true;
        foreach(self::bindings($content) as [$block,$binding])if($binding['record_mode']==='active')return true;
        return false;
    }
    public static function needsAdmin(array $content): bool
    {
        if(QdmsStudioRead::isDynamic((string)($content['layout']['page']['form_context']['source']??'')))return true;
        foreach(self::bindings($content) as [$block,$binding])if(QdmsStudioRead::isDynamic($binding['source_key']))return true;
        return false;
    }
    public static function resolve(System $system,array $content,string $record): array
    {
        QdmsAccess::check($system,'edit');
        if(self::needsAdmin($content)) QdmsDynamicSourceCatalog::authorize($system);
        $ctx=$content['layout']['page']['form_context']??[];
        if($ctx && ($record==='' || count(QdmsStudioRead::filtered($system,$ctx['source'],[$ctx['key']],$ctx['key'],$record))!==1))self::fail('Ana kaynakta benzersiz kayit bulunamadi.');
        return self::apply($content,$record,
            static fn($source,$fields,$filter,$value)=>QdmsStudioRead::filtered($system,$source,$fields,$filter,$value),
            static fn($source,$fields)=>QdmsStudioRead::all($system,$source,$fields));
    }
    public static function apply(array $content,string $record,callable $filtered,callable $all): array
    {
        $bindings=self::bindings($content);
        if(!$bindings)self::fail('Bu dokümanda dinamik bağlantı tanımlı değil. Şablon veya doküman editöründe bağlantı tanımlayın.');
        if(self::requiresRecord($content)&&trim($record)==='')self::fail('Ana kayıt kimliği gerekli.');
        if(strlen($record)>120)self::fail('Ana kayıt kimliği çok uzun.');
        $values=$content['values']??[];$fields=[];$results=[];$cache=[];
        foreach($bindings as $id=>[$block,$b]){
            $type=$block['type'];$source=$b['source_key'];$mode=$b['record_mode'];$filter=$b['filter_field']??'';
            $parameter=$mode==='active'?$record:(string)($b['filter_value']??'');
            $isCell=isset($b['cell_position']);
            $columns=$isCell?[$b['field']??'']:match($type){'field'=>[$b['field']??''],'paragraph'=>array_column($b['items']??[],'field'),'table'=>array_values($b['mapping']??[])};
            $columns=array_values(array_unique(array_filter($columns,static fn($x)=>is_string($x)&&$x!=='')));
            if(!$columns)self::fail('Eksik veri sütunu: '.$id);
            if($mode==='all'&&$type!=='table')self::fail('Tüm liste yalnızca tabloya bağlanabilir.');
            if($mode!=='all'&&($filter===''||$parameter===''))self::fail('Eksik ilişki alanı veya filtre: '.$id);
            $cacheKey=json_encode([$source,$columns,$mode,$filter,$parameter]);
            $rows=$cache[$cacheKey]??=($mode==='all'?$all($source,$columns):$filtered($source,$columns,$filter,$parameter));
            if(!is_array($rows)||count($rows)>200)self::fail('Kaynak satır sınırı aşıldı: '.$source);
            if($type==='table'&&!$isCell&&isset($b['presentation']))$rows=QdmsRelatedPresentation::selectRows($rows,$columns,$b['presentation']);
            if(($type!=='table'||$isCell)&&count($rows)!==1)self::fail('Tekil alan için tam bir kayıt bulunmalıdır: '.$source.' / '.$filter);
            if($isCell){
                $blockId=(string)$block['id'];[$r,$c]=array_map('intval',explode(':',$b['cell_position']));
                $width=count($block['columns']??[]);$matrix=$block['rows']??[];
                if(isset($values[$blockId]) && (string)$values[$blockId]!==''){
                    $matrix=array_map(static fn($line)=>array_slice(array_pad(array_map('trim',explode('|',$line)),$width,''),0,$width),explode("\n",str_replace("\r\n","\n",(string)$values[$blockId])));
                }
                if(!isset($matrix[$r])||$c>=$width)self::fail('Tekil hücre artık tabloda yok.');
                $matrix[$r][$c]=(string)($b['prefix']??'').(string)($rows[0][0]??'');
                $values[$blockId]=implode("\n",array_map(static fn($line)=>implode(' | ',array_map(static fn($v)=>str_replace(["\r","\n",'|'],[' ',' ','/'],(string)$v),$line)),$matrix));
                if(strlen($values[$blockId])>120000)self::fail('Dinamik hücre mevcut içerik sınırını aşıyor.');
                $results[$id]=['source_key'=>$source,'mode'=>$mode,'row_count'=>1];
                $results[$blockId]??=['source_key'=>$source,'mode'=>'cells','row_count'=>count($matrix)];
                continue;
            }
            if($type==='field'){
                $raw=(string)($rows[0][0]??'');$kind=$block['field_type']??'text';
                if($kind==='checkbox'){
                    $v=function_exists('mb_strtolower')?mb_strtolower(trim($raw),'UTF-8'):strtolower(trim($raw));
                    if(!in_array($v,['1','0','evet','hayır','hayir','true','false','yes','no'],true))self::fail('Onay kutusu için kaynak değeri geçersiz.');
                    $raw=in_array($v,['1','evet','true','yes'],true);
                }
                if($kind==='select'&&$raw!==''&&!in_array($raw,$block['options']??[],true))self::fail('Kaynak değeri formun mevcut seçim seçeneklerinde yok.');
                if($kind==='number'&&$raw!==''&&!is_numeric($raw))self::fail('Kaynak sayısal değil.');
                if($kind==='date'&&$raw!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$raw))self::fail('Kaynak tarih biçimi geçersiz.');
                $values[$id]=$raw;$fields[$id]=$raw;
            }elseif($type==='paragraph'){
                $text=(string)($values[$id]??$block['text']??'');$map=[];
                foreach($b['items']??[] as $item){
                    $i=array_search($item['field'],$columns,true);
                    if($i===false)self::fail('Metin alanı eşleştirmesi eksik.');
                    $token=$item['token'];if(!str_contains($text,$token))self::fail('Metindeki veri işareti bulunamadı: '.$token);
                    $map[$token]=(string)($rows[0][$i]??'');
                }
                $values[$id]=strtr($text,$map);
            }else{
                $old=$block['rows']??[];$at=(int)($b['template_row']??0);$matrix=[];
                $width=count($block['columns']??[]);
                if(!$width||!isset($old[$at]))self::fail('Dinamik tablo için tekrar satırı tanımlayın.');
                foreach($rows as $row){
                    $line=$old[$at];
                    foreach($b['mapping']??[] as $i=>$field){
                        if($field==='')continue;
                        $j=array_search($field,$columns,true);if($j===false)self::fail('Tablo eşleştirmesi eksik.');
                        $line[(int)$i]=(string)($row[$j]??'');
                    }
                    $matrix[]=$line;
                }
                $matrix=array_merge(array_slice($old,0,$at),$matrix,array_slice($old,$at+1));
                $values[$id]=implode("\n",array_map(static fn($line)=>implode(' | ',array_map(static fn($v)=>str_replace(["\r","\n",'|'],[' ',' ','/'],(string)$v),$line)),$matrix));
            }
            if(strlen((string)$values[$id])>120000)self::fail('Dinamik alan mevcut içerik sınırını aşıyor.');
            $results[$id]=['source_key'=>$source,'mode'=>$mode,'row_count'=>count($rows)];
        }
        $content['values']=$values;
        return ['content'=>$content,'fields'=>$fields,'results'=>$results,'record'=>$record];
    }
}
