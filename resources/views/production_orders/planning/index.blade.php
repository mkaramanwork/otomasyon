@extends('layouts.admin')
@section('title', 'Siparişten Üretim Planlama')
@section('content')
<div class="container-fluid py-3">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div><h4>Siparişten Üretim Planlama</h4><p class="text-muted mb-0">Yalnızca onaylı siparişler. Planlanan adet dolum tamamlanana kadar tamamlanan adet sayılmaz.</p></div>
    <a href="{{ route('production_orders.index') }}" class="btn btn-outline-secondary">İş Emirleri</a>
  </div>
  @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
  <form method="GET" class="mb-3"><div class="input-group"><input class="form-control" type="search" name="q" value="{{ $q }}" placeholder="Sipariş numarası, cari kodu, stok kodu veya adı"><button class="btn btn-primary">Ara</button></div></form>
  <div class="table-responsive"><table class="table table-hover table-bordered align-middle">
    <thead class="table-light"><tr><th>Sipariş</th><th>Cari</th><th>Stok</th><th>Sipariş (adet)</th><th>Planlanan</th><th>Kalan</th><th>İşlem</th></tr></thead>
    <tbody>@forelse($items as $item)
      @php $planned=(int)($plannedByItem[$item->id]??0); $remaining=max(0,(int)$item->quantity-$planned); @endphp
      <tr><td>{{ $item->order?->tracking_code }}</td><td>{{ $item->order?->productionCustomer?->customer_code }} — {{ $item->order?->productionCustomer?->name }}</td><td>{{ $item->stockCard?->stock_code }}<br><small>{{ $item->stockCard?->stock_name }}</small></td><td>{{ $item->quantity }}</td><td>{{ $planned }}</td><td><strong>{{ $remaining }}</strong></td><td>@if($remaining>0)<a href="{{ route('production_orders.planning.create',$item->id) }}" class="btn btn-sm btn-primary">Planla</a>@else<span class="badge bg-success">Tamamı planlandı</span>@endif @if($planned>0)<a href="{{ route('production_orders.planning.material_needs',$item->id) }}" class="btn btn-sm btn-outline-warning ms-1">Ihtiyac / Eksik Listesi</a>@endif</td></tr>
    @empty<tr><td colspan="7" class="text-center text-muted">Planlamaya uygun onaylı sipariş bulunamadı.</td></tr>@endforelse</tbody>
  </table></div>{{ $items->links() }}
</div>
@endsection
