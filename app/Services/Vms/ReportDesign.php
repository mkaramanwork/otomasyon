<?php
namespace App\Services\Vms;
/** Presentation only. Never changes recorded observations, assessment or approval. */
final class ReportDesign {
 public static function clean(array $input):array {
  $out=['title'=>self::txt($input['title']??'ANKA — Teknik Rapor',200),'orientation'=>($input['orientation']??'')==='landscape'?'landscape':'portrait','margin'=>self::num($input['margin']??13,8,30),'font'=>in_array($input['font']??'', ['Arial','DejaVu Sans','Times New Roman','Calibri'],true)?$input['font']:'DejaVu Sans','decimals'=>self::num($input['decimals']??6,2,12),'footer'=>self::txt($input['footer']??'ANKA Engine',200),'logo_width'=>self::num($input['logo_width']??140,40,250),'logo_align'=>self::align($input['logo_align']??'left'),'sections'=>[],'edits'=>[]];
  foreach(array_slice(is_array($input['edits']??null)?$input['edits']:[],0,300,true) as $id=>$edit){if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)||!is_array($edit))continue;$row=['title'=>self::txt($edit['title']??'',200),'note'=>self::txt($edit['note']??'',5000),'headers'=>[]];foreach(array_slice(is_array($edit['headers']??null)?$edit['headers']:[],0,30,true) as $i=>$v)if(ctype_digit((string)$i))$row['headers'][(int)$i]=self::txt($v,200);$out['edits'][$id]=$row;}
  foreach(ReportData::SECTIONS as $key=>$label){$r=is_array($input['sections']??null)?($input['sections'][$key]??[]):[];if(!is_array($r))$r=[];$out['sections'][$key]=['title'=>self::txt($r['title']??$label,200),'size'=>self::num($r['size']??16,10,32),'body_size'=>self::num($r['body_size']??10,8,16),'width'=>self::num($r['width']??100,20,100),'chart_width'=>self::num($r['chart_width']??80,20,100),'align'=>self::align($r['align']??'left'),'color'=>self::color($r['color']??'#24364b','#24364b'),'background'=>self::color($r['background']??'#ffffff','#ffffff'),'header_color'=>self::color($r['header_color']??'#e8eff7','#e8eff7'),'bold'=>!isset($r['bold'])||!empty($r['bold']),'italic'=>!empty($r['italic']),'underline'=>!empty($r['underline']),'border'=>!isset($r['border'])||!empty($r['border']),'page_break'=>!empty($r['page_break']),'note'=>self::txt($r['note']??'',5000),'first_column'=>self::num($r['first_column']??30,10,60)];}return $out;
 }
 private static function txt($v,int $n):string{return is_string($v)?(function_exists('mb_substr')?mb_substr($v,0,$n):substr($v,0,$n)):'';}
 private static function num($v,int $min,int $max):int{return max($min,min($max,is_numeric($v)?(int)$v:$min));}
 private static function align($v):string{return in_array($v,['left','center','right','justify'],true)?$v:'left';}
 private static function color($v,string $default):string{return is_string($v)&&preg_match('/^#[0-9a-f]{6}$/iD',$v)?$v:$default;}
 public static function apply(array $blocks,array $design):array {
  $layout=self::clean($design['layout']??[]);$seen=[];$first=[];$out=[];$ids=[];
  foreach($blocks as $b){$section=$b['section']??'';$style=$layout['sections'][$section]??[];
   if($b['kind']==='chart'||in_array($b['title'],['Personel / grup kesinliği','Teknik notlar'],true)){$copy=$b;unset($copy['section']);$hash=ReportData::hash([$section,$copy]);if(isset($seen[$hash]))continue;$seen[$hash]=true;}
   if($section!==''&&!isset($first[$section])){$first[$section]=true;$heading=$style['title']??ReportData::SECTIONS[$section];$out[]=['kind'=>'heading','title'=>$heading,'section'=>$section,'style'=>$style,'first'=>true];if(!empty($style['note']))$out[]=['kind'=>'text','title'=>'','text'=>$style['note'],'section'=>$section,'style'=>$style];}
   if($b['title']===(ReportData::SECTIONS[$section]??null))$b['title']='';
   $identity=ReportData::hash([$section,$b['kind'],$b['title'],$b['headers']??[],$b['rows']??[],$b['text']??null,$b['x']??[],$b['y']??[]]);$occ=$ids[$identity]??0;$ids[$identity]=$occ+1;$id=hash('sha256',$identity.':'.$occ);$b['edit_id']=$id;$edit=$layout['edits'][$id]??[];$b['edit']=$edit;if(($edit['title']??'')!=='')$b['title']=$edit['title'];foreach($edit['headers']??[] as $i=>$value)if(isset($b['headers'][$i])&&$value!=='')$b['headers'][$i]=$value;$b['style']=$style;$out[]=$b;if(($edit['note']??'')!=='')$out[]=['kind'=>'text','title'=>'Rapor açıklaması','text'=>$edit['note'],'section'=>$section,'style'=>$style];
  }return $out;
 }
 public static function display($v,int $places=6):string {if(is_float($v)&&is_finite($v)){if($v!=0&&abs($v)<10**(-$places))return sprintf('%.3e',$v);return rtrim(rtrim(number_format($v,$places,',',''),'0'),',');}return ReportData::str($v);}
}
