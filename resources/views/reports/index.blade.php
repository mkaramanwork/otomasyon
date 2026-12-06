@extends('layouts.admin')
@section('title', 'MKWeP Rapor Merkezi')
@section('content')
<div class="container-fluid py-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
      <h3 class="mb-1">📊 MKWeP Rapor Merkezi</h3>
      <p class="text-muted mb-0">Üretim, dolum, stok ve kalite kayıtlarına tek noktadan erişim</p>
    </div>
  </div>
  @php
    $reports = [
      ['route'=>'reports.product','icon'=>'🏭','name'=>'Üretim / Ürün Raporu','detail'=>'Ürün, batch, tarih ve üretim durumuna göre arama','color'=>'primary'],
      ['route'=>'reports.fillings','icon'=>'🧴','name'=>'Dolum Raporu','detail'=>'Dolum kayıtları, reçeteler, batch ve hat bilgileri','color'=>'info'],
      ['route'=>'reports.stoch','icon'=>'🛢️','name'=>'Ham Madde Stok Hareketleri','detail'=>'Baz yağ, katık ve diğer ham maddelerin giriş-çıkışları','color'=>'success'],
      ['route'=>'reports.physical_stoch','icon'=>'📦','name'=>'Fiziksel Stok Hareketleri','detail'=>'Etiket, koli, ambalaj ve palet hareketleri','color'=>'warning'],
      ['route'=>'quality-checks.index','icon'=>'🧪','name'=>'Kalite Kontrol Kayıtları','detail'=>'Mal kabul, bekleyen, onaylanan ve reddedilen kayıtlar','color'=>'secondary'],
      ['route'=>'production_orders.planning.index','icon'=>'📋','name'=>'Üretim Planlama','detail'=>'Planlama ve bağlantılı ihtiyaç / eksik kayıtlarına erişim','color'=>'dark'],
    ];
  @endphp
  <div class="row g-3">
    @foreach($reports as $report)
      @if(\Illuminate\Support\Facades\Route::has($report['route']))
        <div class="col-12 col-md-6 col-xl-4">
          <div class="card h-100 shadow-sm border-0">
            <div class="card-body d-flex flex-column">
              <div class="fs-2 mb-2">{{ $report['icon'] }}</div>
              <h5 class="card-title">{{ $report['name'] }}</h5>
              <p class="card-text text-muted flex-grow-1">{{ $report['detail'] }}</p>
              <a class="btn btn-outline-{{ $report['color'] }} w-100" href="{{ route($report['route']) }}">Raporu Aç →</a>
            </div>
          </div>
        </div>
      @endif
    @endforeach
  </div>
  <div class="alert alert-light border mt-4 mb-0 small">
    <strong>Stok kartı:</strong> Tek bir ürüne ait stok kartı, ürün kimliği gerektirdiği için doğrudan genel bağlantıyla açılmaz. Ürün bazlı stok kartı bağlantısı ayrıca ürün seçimine bağlanabilir.
  </div>
</div>
@endsection
