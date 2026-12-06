<!doctype html>
<html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $data['docNo'] }} - PDF önizleme</title>
<style>body{margin:0;background:#dce4eb;font:14px Arial,sans-serif;color:#19344c}.bar{padding:12px 16px;background:#193e5a;color:#fff;display:flex;gap:12px;align-items:center;flex-wrap:wrap}.bar a{padding:8px 12px;border-radius:5px;background:#fff;color:#173d5b;text-decoration:none}.frame{width:100%;height:calc(100vh - 65px);border:0;background:#fff}.warning{background:#fff4db;color:#8a5118;padding:18px;margin:15px;border:1px solid #d3b481}</style>
</head><body>
<div class="bar"><strong>{{ $data['docNo'] }} · A4 PDF önizleme</strong><a href="{{ $backUrl }}">Dokümana dön</a>
@if($data['integrityOk'])<a href="{{ $pdfUrl }}">PDF indir</a><a href="{{ $pdfUrl }}?inline=1#view=Fit" target="_blank" rel="noopener">Tam sayfa aç</a>@endif</div>
@if($data['integrityOk'])
<iframe title="Kontrollü A4 PDF önizleme" class="frame" src="{{ $pdfUrl }}{{ str_contains($pdfUrl,'?')?'&':'?' }}inline=1#view=Fit" referrerpolicy="same-origin"></iframe>
@else <div class="warning">Bu sürümün içerik bütünlüğü doğrulanmadığından kontrollü PDF görüntülenmiyor.</div>@endif
</body></html>
