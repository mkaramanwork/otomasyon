<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $title }} | MK QDMS Studio</title>
<style>
@page{size:A4 landscape;margin:15mm 12mm}*{box-sizing:border-box}body{margin:0;font:11px/1.5 'DejaVu Sans',Arial,sans-serif;color:#203e53}h1{margin:0;font-size:17px}h2{font-size:13px;margin:22px 0 6px;background:#eaf2f7;padding:7px;border-left:3px solid #235e82}.small{font-size:9px;color:#607489}.muted{color:#607489}.control{padding:12px;background:#f0f4f8;display:flex;align-items:center;gap:8px;flex-wrap:wrap}.control input,.control select{padding:7px;min-width:135px}.control button,.control a{border:0;background:#174e70;color:white;padding:8px;text-decoration:none;cursor:pointer}.screen{padding:16px}.meta{padding:7px 0 12px;border-bottom:2px solid #32648a}table{width:100%;border-collapse:collapse;table-layout:fixed}th,td{border:1px solid #c1ced8;padding:7px 6px;text-align:left;vertical-align:top;word-break:break-word}th{background:#e9f1f7}thead{display:table-header-group}tr{page-break-inside:avoid}.action{display:inline-block;border:1px solid #7897aa;border-radius:4px;padding:3px 6px;margin:1px;color:#194e6e;text-decoration:none;white-space:nowrap}.info{border:1px solid #b4cad6;padding:8px;margin:12px 0;background:#f7fafc}.pdf-only{display:none}
@media print{.control,.action{display:none!important}.screen{padding:0}.pdf-only{display:inline}}.pdf .control,.pdf .action{display:none}.pdf .screen{padding:0}.pdf .pdf-only{display:inline}
</style></head><body class="{{ $pdfMode?'pdf':''}}">
@if(!$pdfMode)<form class="control" method="get" action="{{route('qdms.reports.document_register',$system)}}">
<label>Başlık <input name="title" value="{{$title}}" maxlength="150"></label>
<label>Ara <input type="search" name="search" value="{{$search}}" placeholder="Kod veya doküman adı"></label>
<label>Tür <select name="type"><option value="">Tüm türler</option>@foreach($types as $t)<option value="{{$t->id}}" @selected((string)$type===(string)$t->id)>{{$t->name}}</option>@endforeach</select></label>
<button name="format" value="html">Listele</button><button name="format" value="pdf">PDF indir</button><button name="format" value="xlsx">Excel indir</button><button type="button" onclick="window.print()">Yazdır</button>
<a href="{{route('qdms.documents.index',$system)}}">Dokümanlara dön</a></form>@endif
<div class="screen"><h1>{{$title}}</h1><div class="meta small"><strong>{{$system->name}}</strong> · {{$generatedAt}} · {{$documents->count()}} yayımlanmış doküman · Son yürürlükteki sürümler</div>
@if(!$pdfMode)<div class="info">Bu alan <strong>salt okunur</strong>. Sadece son yayımlanmış sürüm gösterilir; açık taslaklar yayın dokümanının yerini almaz. "Boş" ve "Dolu" PDF aynı yayımlanmış sürüme aittir.</div>@endif
@if($groups->isEmpty())
<div class="info">Aranan koşullarda yayımlanmış doküman yok.</div>
@else
@foreach($groups as $docs)
@php
$first = $docs->first();
@endphp
<h2>{{ $first?->type?->name??'Diğer' }} ({{ $docs->count() }})</h2>
<table><thead><tr><th style="width:12%">Doküman No</th><th style="width:32%">Doküman Adı</th><th style="width:13%">Tür</th><th style="width:13%">Revizyon</th><th style="width:13%">Yayın Tarihi</th><th style="width:17%">Onaylı PDF</th></tr></thead><tbody>
@foreach($docs as $doc)
@php
  $ver=$published[$doc->id]??null;
  $content=is_array($ver?->content)?$ver->content:(json_decode((string)($ver?->content??''),true)?:[]);
  $iRev=(int)($content['document_meta']['content_revision']??0);
  $label=$ver?sprintf('R%02d / İ%02d',(int)$ver->revision_no,$iRev):'—';
  $typeText=mb_strtolower((string)($doc->type?->code??'').' '.(string)($doc->type?->name??''),'UTF-8');
  $canBlank=(bool)preg_match('/(^|[^a-z])(ls|pl|fr)([^a-z]|$)|liste|plan|form/u',$typeText);
@endphp
<tr><td>{{$doc->doc_no}}</td><td>{{$doc->title}}</td><td>{{$doc->type?->name??'—'}}</td><td><strong>{{$label}}</strong></td><td>{{$ver&&$ver->published_at?date('d.m.Y',strtotime((string)$ver->published_at)):'—'}}</td><td>
@if($ver)
  @if(!$pdfMode)
    <a class="action" target="_blank" rel="noopener" href="{{route('qdms.documents.export.pdf',[$system,$doc,$ver->id])}}?inline=1">{{ $canBlank?'Dolu PDF':'PDF' }}</a>
    @if($canBlank)<a class="action" target="_blank" rel="noopener" href="{{route('qdms.documents.export.pdf',[$system,$doc,$ver->id])}}?inline=1&amp;mode=blank">Boş PDF</a>@endif
  @endif
  <span class="pdf-only">{{ $canBlank?'Boş / Dolu':'Tek' }} PDF<br>Yayımlanmış</span>
@endif
</td></tr>
@endforeach
</tbody></table>
@endforeach
@endif
<p class="small" style="margin-top:14px">Kontrollü referans: QDMS yayımlanmış doküman sürümü. Bu rapor oluşturulduğu andaki kayıtları gösterir; asıl dokümanlar QDMS'deki sürüm kimliğiyle doğrulanır.</p>
</div></body></html>
