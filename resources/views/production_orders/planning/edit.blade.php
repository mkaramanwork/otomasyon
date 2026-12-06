@extends('layouts.admin')
@section('title','İş Emri Planını Düzenle')
@section('content')
<div class="container py-3">
<h4>İş Emri Planını Düzenle — {{ $productionOrder->batch_number }}</h4>
@if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="alert alert-info">Yalnızca <strong>Planlandı</strong> durumundaki iş emirlerinin miktarı, hattı, tarihi ve notları değiştirilebilir. Ürün, sipariş ve reçete bağlantısı sabittir.</div>
<div class="card mb-3"><div class="card-body">
<strong>Sipariş:</strong> {{ $productionOrder->orderItem?->order?->tracking_code ?? '-' }} · <strong>Cari:</strong> {{ $productionOrder->productionCustomer?->name ?? '-' }}<br>
<strong>Stok:</strong> {{ $productionOrder->stockCard?->stock_code ?? '-' }} — {{ $productionOrder->stockCard?->stock_name ?? '-' }}<br>
<strong>Reçete:</strong> {{ $productionOrder->formula?->name ?? '-' }} · <strong>Azami planlanabilir adet:</strong> {{ $maxQty }}
</div></div>
<form method="POST" action="{{ route('production_orders.planning.update',$productionOrder) }}">@csrf @method('PUT')
<div class="row g-3">
<div class="col-md-6"><label class="form-label">Planlanan adet</label><input id="planned-qty" type="number" class="form-control" name="planned_quantity" min="1" max="{{ $maxQty }}" value="{{ old('planned_quantity',$productionOrder->planned_quantity) }}" required></div>
<div class="col-md-6"><label class="form-label">Harmanlama hattı</label><select class="form-select" name="production_line_id" required>@foreach($lines as $line)<option value="{{ $line->id }}" @selected(old('production_line_id',$productionOrder->production_line_id)==$line->id)>{{ $line->name }} ({{ $line->capacity_litre ?? '-' }} L)</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label">Plan başlangıcı</label><input type="datetime-local" class="form-control" name="planned_at" value="{{ old('planned_at',$productionOrder->planned_at?->format('Y-m-d\TH:i')) }}" required></div>
<div class="col-md-6"><label class="form-label">Plan bitişi</label><input type="datetime-local" class="form-control" name="planned_end_at" value="{{ old('planned_end_at',$productionOrder->planned_end_at?->format('Y-m-d\TH:i')) }}"></div>
<div class="col-12"><div class="alert alert-secondary mb-0">Hacim: <strong id="sum-litres">-</strong> L · Harmanlama: <strong id="sum-kg">-</strong> kg</div></div>
<div class="col-md-4"><label class="form-label">Dolum hatti</label><select name="filling_line_id" class="form-select" required><option value="">Seciniz</option>@foreach($fillingLines as $f)<option value="{{ $f->id }}" @selected(old('filling_line_id',$productionOrder->filling?->filling_line_id)==$f->id)>{{ $f->name }} ({{ $f->capacity_litre ?? 'Kapasite tanimsiz' }} L)</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label">Dolum baslangic tarihi</label><input type="date" class="form-control" name="filling_start_at" value="{{ old('filling_start_at',$productionOrder->filling?->planned_start_at ? \Carbon\Carbon::parse($productionOrder->filling->planned_start_at)->format('Y-m-d') : '') }}" required></div>
<div class="col-md-4"><label class="form-label">Dolum bitis tarihi</label><input type="date" class="form-control" name="filling_end_at" value="{{ old('filling_end_at',$productionOrder->filling?->planned_end_at ? \Carbon\Carbon::parse($productionOrder->filling->planned_end_at)->format('Y-m-d') : '') }}" required></div>
<div class="col-12"><div id="mk-capacity-host" data-volume="{{ $productionOrder->stockCard?->packaging_liters }}" data-exclude="{{ $productionOrder->id }}">@include('production_orders.partials.filling_capacity')</div></div>
<div class="col-12"><label class="form-label">Notlar</label><textarea class="form-control" name="notes" rows="3">{{ old('notes',$productionOrder->notes) }}</textarea></div>
<div class="col-12"><button class="btn btn-success">Planı Güncelle</button> <a class="btn btn-outline-secondary" href="{{ route('production_orders.show',$productionOrder) }}">Vazgeç</a></div>
</div></form>
<script>document.addEventListener('DOMContentLoaded',()=>{const i=document.getElementById('planned-qty'), l=document.getElementById('sum-litres'),k=document.getElementById('sum-kg'); const vol=@json((float)($productionOrder->stockCard?->packaging_liters ?? 0)),d=@json((float)($productionOrder->stockCard?->density_kg_l ?? 0));function recalc(){const v=(Number(i.value)||0)*vol;l.textContent=v.toLocaleString('tr-TR');k.textContent=(v*d).toLocaleString('tr-TR',{maximumFractionDigits:2});}i.addEventListener('input',recalc);recalc();});</script>
</div>
@endsection
