<?php
namespace App\Services\Vms;
/** Presentation projections only; the source document and experiment snapshot stay immutable. */
final class ReportModes {
 public static function select(array $d,string $mode):array {
  $d['output_mode']=$mode;
  if($mode==='anka') { if(empty($d['dual_layout_saved'])&&!empty($d['qdms'])&&($d['layout']['title']??null)===($d['qdms']['title']??null))$d['layout']['title']='ANKA — Teknik Rapor';$d['qdms_structured']=false; return $d; }
  $q=$d['qdms']??[];$custom=$d['qdms_design']??[];
  $layout=$custom['layout']??($d['layout']??[]);
  if(!empty($d['qdms_native'])){foreach(['font'=>'DejaVu Sans','margin'=>16,'logo_align'=>'left','logo_width'=>90] as $key=>$value)$layout[$key]=$value;}
  $layout['title']=$q['title']??'QDMS';
  $layout['orientation']=($q['schema']['page_schema']['orientation']??'')==='landscape'?'landscape':'portrait';
  $layout['footer']='QDMS '.($q['doc_no']??'').' / Rev. '.($q['revision']??'').' | ANKA Engine';
  $d['layout']=$layout;
  if(isset($custom['sections'])){$d['sections']=$custom['sections'];$d['independent_sections']=true;}
  unset($d['logo']);if(empty($d['qdms_native'])&&isset($custom['logo']))$d['logo']=$custom['logo'];
  $d['qdms_structured']=!empty(ReportQdmsLayout::sourceBlocks($q));
  return $d;
 }
 public static function revisionLabel(array $source):string {return 'R'.str_pad((string)($source['revision']??0),2,'0',STR_PAD_LEFT).(isset($source['draft_iteration'])?' / İ'.str_pad((string)$source['draft_iteration'],2,'0',STR_PAD_LEFT):'');}
 /** Only embedded, validated raster images from the pinned source; never fetch an external URL. */
 public static function sourceLogo(array $source):?array {
  $brand=$source['brand']??[];if(!is_array($brand))return null;
  $logo=$brand['logo']??[];$raw=is_array($logo)?($logo['data']??$logo['base64']??null):$logo;
  $raw=$raw??$brand['logo_base64']??$brand['logo_data']??null;
  if(!is_string($raw)||strlen($raw)>2800000)return null;
  if(preg_match('~^data:image/(?:png|jpeg);base64,~i',$raw,$m))$raw=substr($raw,strlen($m[0]));
  $bytes=base64_decode($raw,true);if($bytes===false)return null;$info=@getimagesizefromstring($bytes);
  if(!$info||$info[0]*$info[1]>4000000||!in_array($info['mime'],['image/png','image/jpeg'],true))return null;
  return ['data'=>base64_encode($bytes),'mime'=>$info['mime']];
 }
 private static function limit(string $s,int $n):string {return function_exists('mb_substr')?mb_substr($s,0,$n):(preg_match('/^.{0,'.$n.'}/us',$s,$m)?$m[0]:'');}
 public static function cleanExtras(array $rows):array {
  $out=[];foreach(array_slice($rows,0,80) as $row){if(!is_array($row))continue;$kind=$row['kind']??'';if(!in_array($kind,['heading','text','table','section','all'],true))continue;
   $title=self::limit((string)($row['title']??''),200);$text=self::limit((string)($row['text']??''),12000);$section=(string)($row['section']??'');if($kind==='section'&&(!isset(ReportData::SECTIONS[$section])||$section==='cover'))continue;
   if(in_array($kind,['heading','text','table'],true)&&trim($title.$text)==='')continue;
   $out[]=['kind'=>$kind,'title'=>$title,'text'=>$text,'section'=>$section,'after'=>max(-1,min(250,(int)($row['after']??250)))];
  }return $out;
 }
 public static function missing(array $blocks,array $design,array $expected=[]):array {
  $present=array_unique(array_column($blocks,'section'));$required=$expected?array_unique(array_column($expected,'section')):ReportData::REQUIRED;$required=array_diff($required,['cover','']);return array_values(array_diff($required,$present));
 }
}
