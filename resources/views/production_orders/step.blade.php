@extends('layouts.admin')
@section('title', 'Üretim Adımı')
@section('content')
<div class="container py-3">
  <h4>Üretim Adımı: {{ $step->step }}</h4>
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  <div class="card"><div class="card-body">
    <p><strong>İş Emri:</strong> {{ $step->productionOrder?->batch_number ?? '-' }}</p>
    <p><strong>Durum:</strong> {{ $step->status }}</p>
    @if($step->productionOrder?->status === 'in_production' && $step->status !== 'tamamlandı')
      <form action="{{ route('production_orders.step.complete', $step->id) }}" method="POST" onsubmit="return confirm('Bu üretim adımı tamamlandı mı?');">
        @csrf <button class="btn btn-success">Adımı Tamamla</button>
      </form>
    @endif
    <a class="btn btn-outline-secondary mt-3" href="{{ route('production_orders.show', $step->production_order_id) }}">İş Emrine Dön</a>
  </div></div>
</div>
@endsection
