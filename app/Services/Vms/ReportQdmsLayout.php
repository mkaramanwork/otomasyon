<?php
namespace App\Services\Vms;
/** Read-only projection of a pinned QDMS publication into ANKA report blocks. */
final class ReportQdmsLayout {
 public static function sourceBlocks(array $source):array {
  $content=$source['content']??[]; $body=$source['schema']['body_schema']??[];
  foreach([$content['blocks']??null,$content['layout']['blocks']??null,$body['blocks']??null] as $blocks)if(is_array($blocks)&&$blocks)return array_values(array_filter($blocks,'is_array'));
  return [];
 }
 public static function slots(array $source):array {
  $out=[];$heading=''; foreach(self::sourceBlocks($source) as $i=>$b){$type=$b['type']??'';if($type==='heading')$heading=(string)($b['text']??'');if(!in_array($type,['paragraph','field','table'],true))continue;$key=hash('sha256',(string)($b['id']??'').':'.$i);$label=trim((string)($b['label']??$b['text']??''));$out[$key]=['index'=>$i,'label'=>($i+1).'. '.($heading!==''?$heading.' / ':'').($label!==''?$label:(['paragraph'=>'Paragraf','field'=>'Form alanı','table'=>'Tablo'][$type])),'type'=>$type];}return $out;
 }
 public static function compose(array $source,array $design,array $fields,array $blocks):array {
  $out=[];$used=[];$dual=($design['output_mode']??'')==='qdms'; // index lookup uses stable hashed IDs
  $lookup=[];foreach(self::slots($source) as $key=>$slot)$lookup[$slot['index']]=$key;
  $values=$source['content']['values']??[]; $map=$design['mapping']??[]; $placement=$design['qdms_placement']??[];
  $fill=fn($v)=>ReportData::fill(ReportData::str($v),$map,$fields);
  if(!$dual)$out[]=['kind'=>'heading','title'=>$source['title']??'QDMS','section'=>'','style'=>['size'=>20,'align'=>'center']];
  if(empty($design['qdms_native']))$out[]=['kind'=>'table','title'=>'QDMS — Yayınlanmış kaynak','headers'=>['Doküman kodu','QDMS revizyonu','Revizyon tarihi','Yayın tarihi','ANKA raporu'],'rows'=>[[$source['doc_no']??'', $source['revision']??'', $source['content']['document_meta']['revision_date']??'', $source['published_at']??'',($design['code']??'').' / Rev. '.($design['revision']??'')]],'section'=>''];
  $extras=$dual?($design['qdms_extras']??[]):[];
  $emit=function(int $position)use(&$out,&$used,$blocks,$extras){foreach($extras as $extra){if(($extra['after']??250)!==$position)continue;$kind=$extra['kind'];if(in_array($kind,['all','section'],true)){foreach($blocks as $j=>$b)if(!isset($used[$j])&&($kind==='all'||($b['section']??'')===$extra['section'])){$out[]=$b;$used[$j]=true;}continue;}$b=['kind'=>$kind,'title'=>$extra['title'],'section'=>''];if($kind==='text')$b['text']=$extra['text'];if($kind==='table'){$lines=preg_split('/\R/u',trim($extra['text']));$b['headers']=array_slice(array_map('trim',explode('|',array_shift($lines)??'')),0,20);$n=count($b['headers']);$b['rows']=array_map(fn($l)=>array_slice(array_pad(array_map('trim',explode('|',$l)),$n,''),0,$n),$lines);} $out[]=$b;}};
  $count=count(self::sourceBlocks($source));if($dual&&!$count&&!empty($design['template_text']))$out[]=['kind'=>'text','title'=>'QDMS kaynak metni','text'=>$fill($design['template_text']),'section'=>''];
  foreach(self::sourceBlocks($source) as $i=>$b){$emit($i-1);$type=$b['type']??'';$id=(string)($b['id']??'');$key=$lookup[$i]??null;$selection=$key?($placement[$key]??''):'';$raw=$values[$id]??$b['text']??'';$style=$b['style']??[];if(!is_array($style))$style=[];
   $fmt=['size'=>max(10,min(24,(int)($style['size']??16))),'body_size'=>max(8,min(16,(int)($style['size']??10))),'align'=>in_array($style['align']??'',['left','right','center','justify'],true)?$style['align']:'left','width'=>array_key_exists('full_width',$style)&&!$style['full_width']?85:100];
   $base=['section'=>'','style'=>$fmt,'edit_id'=>hash('sha256','qdms:'.($source['version_id']??'').':'.$id.':'.$i)];
   if($selection==='all'||str_starts_with($selection,'section:')){ $target=substr($selection,8);foreach($blocks as $j=>$block)if(!isset($used[$j])&&($selection==='all'||($block['section']??'')===$target)){$out[]=$block;$used[$j]=true;}continue; }
   if(str_starts_with($selection,'field:')){$field=substr($selection,6);$raw=$fields[$field]??'';}
   switch($type){case 'heading':$block=['kind'=>'heading','title'=>$fill($b['text']??$raw)];break;
    case 'field':$field=$b['key']??$b['field_key']??'';if($selection===''&&$field!=='')$raw=$fields[$map[$field]??$field]??$raw;$block=['kind'=>'text','title'=>$b['label']??$field,'text'=>$fill($raw)];break;
    case 'paragraph':$block=['kind'=>'text','title'=>'','text'=>$fill($raw)];break;
    case 'table':$cols=array_values($b['columns']??[]);if(!$cols){$block=['kind'=>'text','title'=>'QDMS tablo','text'=>'Sütun tanımı bulunamadı.'];break;}$rows=is_array($raw)?$raw:($raw!==''?array_map(fn($line)=>array_map('trim',explode('|',$line)),preg_split('/\R/u',(string)$raw)):($b['rows']??[]));$rows=array_map(fn($r)=>array_map($fill,array_slice(array_pad(is_array($r)?array_values($r):[$r],count($cols),''),0,count($cols))),$rows);$block=['kind'=>'table','title'=>'','headers'=>array_map($fill,$cols),'rows'=>$rows];break;
    case 'bullet_list':case 'ordered_list':$items=$raw!==''?(is_array($raw)?$raw:preg_split('/\R/u',(string)$raw)):($b['items']??[]);$lines=[];foreach($items as $n=>$item)$lines[]=($type==='ordered_list'?($n+1).'. ':'• ').$fill(is_array($item)?($item['text']??''):$item);$block=['kind'=>'text','title'=>'','text'=>implode("\n",$lines)];break;
    case 'page_break':$block=['kind'=>'text','title'=>'','text'=>'','first'=>true];$base['style']['page_break']=true;break;
    case 'divider':$block=['kind'=>'text','title'=>'','text'=>'────────────────────'];break;
    default:$block=['kind'=>'text','title'=>'Desteklenmeyen QDMS bloğu','text'=>(string)$type.' — kaynak dokümanda kontrol edin.'];
   }
   $edit=!empty($design['qdms_native'])?[]:($design['layout']['edits'][$base['edit_id']]??[]);if(!empty($design['qdms_native']))unset($base['edit_id']);$block['edit']=$edit;if(($edit['title']??'')!=='')$block['title']=$edit['title'];foreach($edit['headers']??[] as $j=>$v)if(isset($block['headers'][$j])&&$v!=='')$block['headers'][$j]=$v;$out[]=$block+$base;if(($edit['note']??'')!=='')$out[]=['kind'=>'text','title'=>'','text'=>$edit['note'],'section'=>''];
  }
  if($count)$emit($count-1);else $emit(-1);$emit(250);
  $remaining=array_diff_key($blocks,$used);if(!$dual&&$remaining){$out[]=['kind'=>'heading','title'=>'ANKA — Eşleştirilmemiş rapor bölümleri','section'=>''];foreach($remaining as $b)$out[]=$b;}
  return $out;
 }
}
