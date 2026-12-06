@extends('layouts.admin')
@section('title', 'Siparişten İş Emri Oluştur')
@section('content')
<div class="container py-3">
<h4>Siparişten İş Emri Oluştur</h4>
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="card mb-3"><div class="card-body">
<div><strong>Sipariş:</strong> {{ $item->order->tracking_code }} · <strong>Cari:</strong> {{ $item->order->productionCustomer->customer_code }} — {{ $item->order->productionCustomer->name }}</div>
<div><strong>Stok:</strong> {{ $item->stockCard->stock_code }} — {{ $item->stockCard->stock_name }}</div>
<div><strong>Kimyasal reçete:</strong> {{ $item->stockCard->chemicalFormula->name }}</div>
<div><strong>Ambalaj:</strong> {{ $item->stockCard->packaging_liters }} L · <strong>Yoğunluk:</strong> {{ $item->stockCard->density_kg_l }} kg/L</div>
<div><strong>Sipariş adedi:</strong> {{ $item->quantity }} · <strong>Planlanan:</strong> {{ $already }} · <strong>Kalan:</strong> {{ $remaining }}</div>
</div></div>
@if($remaining>0)
<form method="POST" action="{{ route('production_orders.planning.store',$item->id) }}">@csrf
<div class="row g-3">
<div class="col-md-6"><label class="form-label">Bu iş emrine planlanacak adet</label><input class="form-control" type="number" name="planned_quantity" id="planned_quantity" min="1" max="{{ $remaining }}" value="{{ old('planned_quantity',$remaining) }}" required></div>
<div class="col-md-6"><label class="form-label">Harmanlama hattı</label><select class="form-select" name="production_line_id" required><option value="">Seçiniz</option>@foreach($lines as $line)<option value="{{ $line->id }}" @selected(old('production_line_id')==$line->id)>{{ $line->name }} @if($line->capacity_litre)({{ $line->capacity_litre }} L)@endif</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label">Plan başlangıcı</label><input class="form-control" type="datetime-local" name="planned_at" value="{{ old('planned_at') }}" required></div>
<div class="col-md-6"><label class="form-label">Plan bitişi</label><input class="form-control" type="datetime-local" name="planned_end_at" value="{{ old('planned_end_at') }}"></div>
<div class="col-12"><div class="alert alert-info mb-0">Hesaplanan ihtiyaç: <strong id="plan-litres">-</strong> litre / <strong id="plan-kg">-</strong> kg. Kazan kapasitesi sunucuda kontrol edilir.</div></div>
<div class="col-md-4"><label class="form-label">Dolum hatti</label><select class="form-select" name="filling_line_id" required><option value="">Seciniz</option>@foreach($fillingLines as $f)<option value="{{ $f->id }}" @selected(old('filling_line_id')==$f->id)>{{ $f->name }} ({{ $f->capacity_litre ?? 'Kapasite tanimsiz' }} L)</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label">Dolum baslangic tarihi</label><input type="date" name="filling_start_at" class="form-control" value="{{old('filling_start_at')}}" required></div>
<div class="col-md-4"><label class="form-label">Dolum bitis tarihi</label><input type="date" name="filling_end_at" class="form-control" value="{{old('filling_end_at')}}" required></div>
<div class="col-12"><div id="mk-capacity-host" data-volume="{{ $item->stockCard->packaging_liters }}">@include('production_orders.partials.filling_capacity')</div></div>
<div class="col-12"><label class="form-label">Notlar</label><textarea class="form-control" name="notes" rows="2">{{ old('notes') }}</textarea></div>
<div class="col-12"><button class="btn btn-success" type="submit">İş Emrini Oluştur</button> <a href="{{ route('production_orders.planning.index') }}" class="btn btn-outline-secondary">Geri Dön</a></div>
</div></form>
<script>document.addEventListener('DOMContentLoaded',function(){const input=document.getElementById('planned_quantity');const l=document.getElementById('plan-litres');const kg=document.getElementById('plan-kg');const size=@json($item->stockCard->packaging_liters);const density=@json($item->stockCard->density_kg_l);function update(){const litres=(Number(input.value)||0)*size;l.textContent=litres.toLocaleString('tr-TR',{maximumFractionDigits:3});kg.textContent=(litres*density).toLocaleString('tr-TR',{maximumFractionDigits:2});}input.addEventListener('input',update);update();});</script>
@else<div class="alert alert-warning">Sipariş kaleminin tamamı planlandı.</div><a href="{{ route('production_orders.planning.index') }}" class="btn btn-outline-secondary">Listeye Dön</a>@endif
</div>
@endsection
