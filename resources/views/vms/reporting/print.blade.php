@php $reportLayout=\App\Services\Vms\ReportDesign::clean($design['layout']??[]); @endphp
<!DOCTYPE html>
<html lang="tr"><head><meta charset="utf-8"><title>{{ $design['code']??'ANKA' }} / Rev. {{ $report->revision }}</title><style>
@page{size:A4 {{ $reportLayout['orientation'] }};margin:{{ $reportLayout['margin'] }}mm}*{box-sizing:border-box}body{font-family:DejaVu Sans,Arial,sans-serif;font-size:10pt;color:#1f2937;margin:0;background:white}h1{font-size:20pt;margin:0 0 6px}h3{page-break-after:avoid}table{font-size:9pt;max-width:100%;line-height:1.35}table th:first-child,table td:first-child{min-width:65px}h3{margin-top:14px}section{margin-bottom:16px}thead{display:table-header-group}tr{page-break-inside:avoid}img{page-break-inside:avoid}section{overflow-wrap:break-word}.print-top{margin-bottom:18px;padding-bottom:8px;border-bottom:2px solid #24364b}.status{font-size:10pt;font-weight:bold}.print-action{margin-bottom:16px}@media print{.print-action{display:none}}@media screen{body{max-width:1000px;margin:24px auto;padding:16px}}
</style></head><body>
@if(empty($pdf))
<div class="print-action"><button onclick="window.print()">Yazdır / PDF olarak kaydet</button></div>
@endif
@if(($design['output_mode']??'')==='qdms'&&!empty($design['qdms_native']))
@include('vms.reporting.qdms_header')
<div class="status" style="margin:8px 0">{{ $report->status==='approved'?'ONAYLI ANKA KAYDI':'TASLAK / ONAYSIZ ANKA KAYDI' }}</div>
@else
<header class="print-top"><h1>{{ $reportLayout['title'] }}</h1><div>{{ $design['organization']??'' }} · {{ $design['code']??'' }} · Rev. {{ $report->revision }}</div><div class="status">{{ $report->status==='approved'?'ONAYLI RAPOR':'TASLAK / ONAYSIZ RAPOR' }}</div></header>
@endif
@include('vms.reporting.blocks')
@if(($design['output_mode']??'')==='qdms'&&!empty($design['qdms_native']))
<footer style="font-size:8pt;border-top:1px solid #94a3b8;padding-top:5px">{{ $design['qdms']['doc_no'] }} · {{ \App\Services\Vms\ReportModes::revisionLabel($design['qdms']) }} · ANKA {{ $design['code']??'' }} / {{ $report->revision }}</footer>
@else
<footer style="font-size:8pt;color:#64748b;border-top:1px solid #cbd5e1;padding-top:8px">{{ $reportLayout['footer'] }} · Rapor ID {{ $report->id }} · <span style="overflow-wrap:anywhere">Kaynak SHA-256: {{ $report->source_hash }}</span></footer>
@endif
@if($print)<script>window.addEventListener('load',()=>window.print());</script>@endif
</body></html>
