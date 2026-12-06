@extends('layouts.admin')
@section('title','Üretim / Ürün Raporu')
@section('content')
<div class="container-fluid py-3">
 <h4>Üretim / Ürün Raporu</h4>
 <form method="GET" action="{{ route('reports.product') }}" class="card card-body mb-3"><div class="row g-2">
  <div class="col-md-2"><label>Plan Başlangıç</label><input type="date" name="start_date" class="form-control" value="{{ request('start_date') }}"></div>
  <div class="col-md-2"><label>Plan Bitiş</label><input type="date" name="end_date" class="form-control" value="{{ request('end_date') }}"></div>
  <div class="col-md-3"><label>Ürün Adı</label><input name="product" class="form-control" maxlength="120" value="{{ request('product') }}"></div>
  <div class="col-md-2"><label>Batch</label><input name="batch" class="form-control" maxlength="120" value="{{ request('batch') }}"></div>
  <div class="col-md-2"><label>Durum</label><input name="status" class="form-control" maxlength="60" value="{{ request('status') }}"></div>
  <div class="col-md-1 d-flex align-items-end"><button class="btn btn-primary w-100">Ara</button></div>
  <div class="col-12"><a href="{{ route('reports.product') }}" class="btn btn-outline-secondary btn-sm">Temizle</a></div>
 </div></form>
 @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
 <div class="table-responsive"><table class="table table-bordered table-striped table-sm align-middle"><thead class="table-dark"><tr><th>İş Emri</th><th>Batch</th><th>Ürün</th><th>Planlama Tarihi</th><th>Planlanan Adet</th><th>Planlanan kg</th><th>Durum</th><th>Planlayan</th></tr></thead><tbody>
 @forelse($orders as $order)<tr><td>{{ $order->id }}</td><td>{{ $order->batch_number ?? '-' }}</td><td>{{ $order->product?->name ?? '-' }}</td><td>{{ $order->planned_at?->format('d.m.Y H:i') ?? '-' }}</td><td>{{ number_format((float)$order->planned_quantity,2,',','.') }}</td><td>{{ number_format((float)$order->quantity_kg,2,',','.') }}</td><td>{{ $order->status ?? '-' }}</td><td>{{ $order->creator?->name ?? '-' }}</td></tr>
 @empty<tr><td colspan="8">Sonuç yok</td></tr>@endforelse
 </tbody></table></div>{{ $orders->links() }}
</div>
@endsection
