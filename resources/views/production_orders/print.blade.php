<!doctype html>
<html lang="tr"><head><meta charset="utf-8"><title>İş Emri {{ $productionOrder->batch_number }}</title>
<style>body{font:13px Arial,sans-serif;color:#17202a;margin:25px}h1{font-size:21px;margin:0}h2{font-size:15px;margin:18px 0 8px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #abb4bc;padding:7px;text-align:left;vertical-align:top}th{background:#eaeef3}.head{display:flex;justify-content:space-between;border-bottom:2px solid #17202a;padding-bottom:14px;margin-bottom:15px}.meta{display:grid;grid-template-columns:1fr 1fr;gap:8px}.field{border-bottom:1px solid #dde2e7;padding:6px 0}.muted{color:#667085}.actions{margin:10px 0 20px}.signatures{display:flex;gap:20px;margin-top:35px}.signatures div{width:33%;border-top:1px solid #677381;padding-top:10px}@media print{.actions{display:none}body{margin:10mm}thead{display:table-header-group}tr{break-inside:avoid}}</style></head>
<body>
<div class="actions"><button onclick="window.print()">Yazdır / PDF Kaydet</button> <button onclick="window.close()">Kapat</button></div>
<div class="head"><div><h1>MKWeP · ÜRETİM İŞ EMRİ</h1><div class="muted">Harmanlama planlama ve operatör uygulama formu</div></div><div style="text-align:right"><h1>{{ $productionOrder->batch_number }}</h1><small>Oluşturma: {{ $productionOrder->created_at?->format('d.m.Y H:i') ?? '-' }}</small></div></div>
<div class="meta">
<div class="field"><b>İş Emri No:</b> {{ $productionOrder->batch_number }}</div><div class="field"><b>Durum:</b> {{ $productionOrder->status }}</div>
<div class="field"><b>Cari:</b> {{ $productionOrder->productionCustomer?->name ?? $productionOrder->customer?->name ?? '-' }}</div><div class="field"><b>Cari Kodu:</b> {{ $productionOrder->productionCustomer?->customer_code ?? '-' }}</div>
<div class="field"><b>Sipariş:</b> {{ $productionOrder->orderItem?->order?->tracking_code ?? '-' }}</div><div class="field"><b>Sipariş Satır ID:</b> {{ $productionOrder->order_item_id ?? '-' }}</div>
<div class="field"><b>Stok Kodu:</b> {{ $productionOrder->stockCard?->stock_code ?? '-' }}</div><div class="field"><b>Ürün:</b> {{ $productionOrder->stockCard?->stock_name ?? $productionOrder->product?->name ?? '-' }}</div>
<div class="field"><b>Harmanlama Hattı:</b> {{ $productionOrder->line?->name ?? '-' }}</div><div class="field"><b>Kimyasal Reçete:</b> {{ $productionOrder->formula?->name ?? '-' }}</div>
<div class="field"><b>Plan Başlangıç:</b> {{ $productionOrder->planned_at?->format('d.m.Y H:i') ?? '-' }}</div><div class="field"><b>Plan Bitiş:</b> {{ $productionOrder->planned_end_at?->format('d.m.Y H:i') ?? '-' }}</div>
<div class="field"><b>Planlanan Adet:</b> {{ $productionOrder->planned_quantity ?? '-' }}</div><div class="field"><b>Harmanlama Miktarı:</b> {{ number_format((float)$productionOrder->quantity_kg,2,',','.') }} kg</div>
</div>
<h2>Kimyasal Reçete · İş Emrine Ait Hesaplanan Miktarlar</h2>
<table><thead><tr><th>#</th><th>Hammadde</th><th>Reçete %</th><th>Hesaplanan kg</th><th>Operatör Onayı</th></tr></thead><tbody>
@forelse($productionOrder->productionFormulaDetails as $i => $r)
<tr><td>{{ $i+1 }}</td><td>{{ $r->formulaDetail?->rawMaterial?->name ?? 'Tanımsız' }}</td><td>{{ number_format((float)($r->formulaDetail?->percentage ?? 0),3,',','.') }}</td><td>{{ number_format((float)$r->calculated_amount,2,',','.') }}</td><td>☐</td></tr>
@empty<tr><td colspan="5">Reçete detayı bulunamadı.</td></tr>@endforelse
</tbody></table>
<h2>Üretim Adımları</h2><table><thead><tr><th>Adım</th><th>Durum</th><th>Kontrol</th></tr></thead><tbody>
@foreach($productionOrder->steps as $step)<tr><td>{{ $step->step }}</td><td>{{ $step->status }}</td><td>☐</td></tr>@endforeach
</tbody></table>
<h2>Notlar</h2><p>{{ $productionOrder->notes ?: '-' }}</p>
<div class="signatures"><div>Planlayan / Tarih</div><div>Harmanlama Operatörü / Tarih</div><div>Üretim Sorumlusu / Tarih</div></div>
</body></html>
