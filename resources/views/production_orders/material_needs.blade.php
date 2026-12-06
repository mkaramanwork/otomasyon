@extends('layouts.admin')
@section('title','Plan Sonrasi Malzeme Ihtiyac Listesi')
@section('content')
<div class="container-fluid py-3">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div><h4>Plan Sonrasi Malzeme Ihtiyac / Eksik Listesi</h4>
      <p class="text-muted mb-0">Siparis kalemi #{{ $item->id }} | {{ $item->stockCard?->stock_code ?? '-' }} — {{ $item->stockCard?->stock_name ?? '-' }}</p>
    </div>
    <div class="d-flex gap-2">
      <button type="button" onclick="window.print()" class="btn btn-outline-primary">Yazdir</button>
      <a href="{{ route('production_orders.planning.index') }}" class="btn btn-outline-secondary">Planlamaya Don</a>
    </div>
  </div>
  <div class="alert alert-info">
    Salt okunur hesaplama. Stok dusumu ve rezervasyon yapilmaz. Yalniz kaydedilmis,
    stoktan henuz dusulmemis planlar ihtiyaca eklenir. Diger aktif planlar tahmini
    tahsis olarak dikkate alinir.
  </div>
  @if(count($warnings))
    <div class="alert alert-warning"><strong>Kontrol gereken kayitlar:</strong>
      <ul class="mb-0">@foreach($warnings as $warning)<li>{{ $warning }}</li>@endforeach</ul>
    </div>
  @endif
  <h5>Ilgili Kaydedilmis Is Emirleri</h5>
  <div class="table-responsive">
    <table class="table table-sm table-bordered">
      <thead class="table-light"><tr><th>Batch</th><th>Durum</th><th>Planlanan</th><th>Kg</th></tr></thead>
      <tbody>@forelse($orders as $o)<tr>
        <td>{{ $o->batch_number }}</td><td>{{ $o->status }}</td>
        <td>{{ number_format((float)$o->planned_quantity,0,',','.') }} adet</td>
        <td>{{ number_format((float)$o->quantity_kg,2,',','.') }}</td>
      </tr>@empty<tr><td colspan="4">Kaydedilmis is emri yok.</td></tr>@endforelse</tbody>
    </table>
  </div>
  <h5>Kimyasal Recete / Hammadde Eksikleri (kg)</h5>
  <div class="table-responsive">
    <table class="table table-bordered table-striped align-middle">
      <thead class="table-dark"><tr>
        <th>Hammadde</th><th>Bu Planin Ihtiyaci</th><th>Hareket Bakiyesi</th>
        <th>Diger Aktif Plan Ihtiyaci</th><th>Projeksiyon Stok</th><th>Eksik</th><th>Durum</th>
      </tr></thead>
      <tbody>@forelse($rows as $r)
        <tr><td>{{ $r['name'] }}</td>
          <td>{{ number_format($r['need'],2,',','.') }}</td>
          <td>{{ $r['balance']===null ? 'Dogrulanamadi' : number_format($r['balance'],2,',','.') }}</td>
          <td>{{ number_format($r['other'],2,',','.') }}</td>
          <td>{{ $r['available']===null ? '-' : number_format($r['available'],2,',','.') }}</td>
          <td>{{ $r['shortage']===null ? '-' : number_format($r['shortage'],2,',','.') }}</td>
          <td>@if($r['shortage']===null)<span class="badge bg-secondary">Kontrol gerekli</span>
            @elseif($r['shortage']>0)<span class="badge bg-danger">Eksik</span>
            @else<span class="badge bg-success">Yeterli (tahmini)</span>@endif</td>
        </tr>
      @empty<tr><td colspan="7" class="text-center">Kimyasal ihtiyac kaydi yok.</td></tr>@endforelse</tbody>
    </table>
  </div>
  <h5>Fiziksel Recete Ihtiyaclari</h5>
  <p class="text-muted">Bu kalemlerin stok karti ile baglantisi dogrulanmadigi icin eksik miktari hesaplanmaz. Birim, fiziksel recete tanimina baglidir.</p>
  <div class="table-responsive">
    <table class="table table-bordered table-sm">
      <thead class="table-light"><tr><th>Parametre</th><th>Etiket / Tanim</th><th>Toplam Ihtiyac (recete biriminde)</th></tr></thead>
      <tbody>@forelse($physical as $p)<tr><td>{{ $p['name'] }}</td><td>{{ $p['label'] }}</td>
        <td>{{ number_format($p['need'],4,',','.') }}</td></tr>
      @empty<tr><td colspan="3">Fiziksel recete hesap kaydi yok.</td></tr>@endforelse</tbody>
    </table>
  </div>
</div>
@endsection
