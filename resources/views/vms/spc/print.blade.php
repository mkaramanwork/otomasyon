@php $page=$design['qdms']['schema']['page_schema']??[];$paper=in_array($page['size']??'',['A4','A3'],true)?$page['size']:'A4';$orientation=($page['orientation']??'')==='landscape'?'landscape':'portrait'; @endphp
<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><title>SPC-{{ $c->id }}</title><style>@page{size:{{ $paper }} {{ $orientation }};margin:12mm}body{font-family:Arial,sans-serif;color:#244e6b;font-size:10pt}table{width:100%;border-collapse:collapse}td,th{border:1px solid #aebfca;padding:4px;text-align:left;overflow-wrap:anywhere}thead{display:table-header-group}tr{break-inside:avoid}h3{break-after:avoid}img{max-width:100%;height:auto}@media print{.print-action{display:none}}</style></head><body>
<button class="print-action" onclick="window.print()">Yazdır / PDF olarak kaydet</button>
@include('vms.reporting.qdms_header')
<p>SPC-{{ $c->id }} · Canlı takip çıktısı · {{ now()->format('d.m.Y H:i') }} · Pilot / geçici limitler</p>
@foreach($blocks as $block)
@if($block['kind']==='spc_chart')<h3>Kontrol grafiği</h3><img alt="Takip grafiği" src="data:image/svg+xml;base64,{{ base64_encode(\App\Services\Vms\SpcChart::render($b,[],array_map(fn($p)=>['value'=>$p->value,'evaluation'=>json_decode($p->evaluation,true)],$points),$c->lsl===null?null:(float)$c->lsl,$c->usl===null?null:(float)$c->usl,$c->unit)) }}">
@else @include('vms.reporting.blocks',['blocks'=>[$block]]) @endif
@endforeach
<footer style="border-top:1px solid #aebfca;padding-top:5px;font-size:8pt">{{ $design['qdms']['doc_no'] }} · {{ \App\Services\Vms\ReportModes::revisionLabel($design['qdms']) }} · SPC-{{ $c->id }}</footer></body></html>
