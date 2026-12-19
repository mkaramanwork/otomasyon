<?php
require __DIR__.'/revision192_test.php';
use App\Services\Vms\{ReportData,ReportRender,ReportExport};
$sample=$s;$sample['entries'][0]['data']['extras']=['test'=>['value'=>0.4]];$sample['entries'][0]['data']['results'][0]['output']['warnings']=['TEST-NOTE'];
$design=$d;$design['independent_sections']=true;$design['sections']=['raw','uncertainty','notes','criteria','extras','evaluation'];
$design['layout']=['sections'=>['extras'=>['title'=>'Custom extra'],'criteria'=>['title'=>'Custom criteria'],'notes'=>['title'=>'Custom notes']]];
$blocks=ReportRender::blocks($sample,$design,[]);
foreach(['extras','criteria','notes'] as $key){$filtered=array_values(array_filter($blocks,fn($b)=>($b['section']??'')===$key));check(count($filtered)>=2,'Independent section '.$key);check($filtered[0]['title']===$design['layout']['sections'][$key]['title'],'Custom title '.$key);$hidden=$design;$hidden['sections']=array_values(array_diff($design['sections'],[$key]));$b2=ReportRender::blocks($sample,$hidden,[]);check(!array_filter($b2,fn($b)=>($b['section']??'')===$key),'Hidden section '.$key);$json=json_encode($b2,JSON_UNESCAPED_UNICODE);if($key==='notes')check(!str_contains($json,'TEST-NOTE'),'No duplicated technical notes');if($key==='criteria')check(!str_contains($json,'Kabul kriterleri'),'No duplicated criteria table');$sh=ReportRender::sheets($sample,$b2,$hidden);if($key==='extras')check(!isset($sh['Ek girdiler']),'Excel extra sheet hidden');if($key==='criteria')check(!isset($sh['Kriterler']),'Excel criteria sheet hidden');}
check(ReportData::assess($sample)===ReportData::assess($sample),'Assessment independent of presentation');
check(str_contains(ReportExport::docx($blocks,$design,'Taslak'),'Custom notes'),'Word selected custom note heading');
check(!str_contains(ReportExport::docx(ReportRender::blocks($sample,array_replace($design,['sections'=>['uncertainty']]),[]),$design,'Taslak'),'TEST-NOTE'),'Word hidden note');
$original=ReportRender::blocks($sample,$design,[]);
$table=array_values(array_filter($original,fn($b)=>$b['kind']==='table'&&!empty($b['edit_id'])))[0];
$modified=$design;$modified['layout']['edits'][$table['edit_id']]=['title'=>'Online title','headers'=>['0'=>'Online column'],'note'=>'Online note'];
$changed=ReportRender::blocks($sample,$modified,[]);$match=array_values(array_filter($changed,fn($b)=>($b['edit_id']??'')===$table['edit_id']))[0];
check($match['title']==='Online title'&&$match['headers'][0]==='Online column','Inline title and column persisted');
check($match['rows']===$table['rows'],'Scientific source rows unchanged');
check((bool)array_filter($changed,fn($b)=>($b['text']??'')==='Online note'),'Inline report annotation rendered');
check(str_contains(ReportExport::docx($changed,$modified,'Taslak'),'Online column'),'Inline changes exported to Word');
