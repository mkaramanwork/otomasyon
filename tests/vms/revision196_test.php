<?php
require __DIR__.'/revision195_test.php';
use App\Services\Vms\{ReportModes,ReportRender,ReportData,ReportExport};
$legacy=$design;$native=$design;$native['qdms_native']=true;$native['qdms']['draft_iteration']=0;$native['qdms_extras']=[['kind'=>'all','section'=>'','after'=>250,'title'=>'','text'=>'']];$native['qdms_design']=['layout'=>['title'=>'Wrong title','margin'=>30,'font'=>'Arial','footer'=>'Wrong footer'],'logo'=>['data'=>'invalid']];
$q=ReportModes::select($native,'qdms');$a=ReportModes::select($native,'anka');$qb=ReportRender::blocks($s,$q,[]);
check($q['layout']['title']===$native['qdms']['title'],'Native source title locked');
check(!isset($q['logo']),'User logo ignored in native mode');
check($q['layout']['margin']===16,'Native margin independent');
check(!array_filter($qb,fn($b)=>$b['title']==='QDMS — Yayınlanmış kaynak'),'Duplicate metadata table removed');
check(!in_array('cover',array_column($qb,'section'),true),'Native mode no ANKA cover');
check(ReportModes::revisionLabel($native['qdms'])==='R03 / İ00','Pinned revision formatted');
check(ReportModes::sourceLogo(['brand'=>['logo'=>'https://example.org/logo.png']])===null,'Remote logo not fetched');
check(ReportRender::blocks($s,$a,[])===ReportRender::blocks($s,ReportModes::select($legacy,'anka'),[]),'ANKA output identical');
check(str_contains(ReportExport::docx($qb,$q,'Taslak'),'R03 / İ00'),'Word includes source revision');
check(ReportData::hash($native['qdms'])===ReportData::hash($q['qdms']),'Pinned source immutable');
