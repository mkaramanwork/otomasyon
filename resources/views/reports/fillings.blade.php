@extends('layouts.admin')
@section('title','Dolum Raporu')
@section('content')
<div class="container-fluid py-3">
 <h4>Dolum Raporu</h4>
 <form method="GET" action="{{ route('reports.fillings') }}" class="card card-body mb-3"><div class="row g-2">
  <div class="col-md-2"><label>Başlangıç</label><input type="date" name="start_date" class="form-control" value="{{ request('start_date') }}"></div>
  <div class="col-md-2"><label>Bitiş</label><input type="date" name="end_date" class="form-control" value="{{ request('end_date') }}"></div>
  <div class="col-md-2"><label>Batch</label><input name="batch" maxlength="120" class="form-control" value="{{ request('batch') }}"></div>
  <div class="col-md-2"><label>Ürün</label><input name="product" maxlength="120" class="form-control" value="{{ request('product') }}"></div>
  <div class="col-md-2"><label>Dolum Hattı</label><input name="line" maxlength="120" class="form-control" value="{{ request('line') }}"></div>
  <div class="col-md-2"><label>Durum</label><input name="status" maxlength="60" class="form-control" value="{{ request('status') }}"></div>
  <div class="col-12 d-flex gap-2"><button class="btn btn-primary">Ara / Filtrele</button><a href="{{ route('reports.fillings') }}" class="btn btn-outline-secondary">Temizle</a></div>
 </div></form>
 @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
 <div class="alert alert-light border">Filtreye göre <strong>{{ number_format((int)$recordCount,0,',','.') }}</strong> dolum kaydı. <span class="text-muted">Toplam kg, veritabanında doğrulanmış gerçekleşen dolum alanı bulunana kadar hesaplanmaz.</span></div>
 <div class="table-responsive"><table class="table table-bordered table-striped table-sm align-middle"><thead class="table-dark"><tr><th>ID</th><th>Batch</th><th>Ürün</th><th>Hat</th><th>Adet</th><th>Hacim</th><th>Yoğunluk</th><th>kg (kayıtta varsa)</th><th>Durum</th><th>Tarih</th><th>Ayrıntı</th></tr></thead><tbody>
 @forelse($fillings as $f)<tr><td>{{ $f->id }}</td><td>{{ $f->productionOrder?->batch_number ?? '-' }}</td><td>{{ $f->productionOrder?->product?->name ?? '-' }}</td><td>{{ $f->fillingLine?->name ?? '-' }}</td><td>{{ $f->filled_quantity ?? '-' }}</td><td>{{ $f->volume ?? '-' }}</td><td>{{ $f->density ?? '-' }}</td><td>{{ is_numeric($f->total_kg ?? null) ? number_format((float)$f->total_kg,2,',','.') : '—' }}</td><td>{{ $f->status }}</td><td>{{ $f->created_at?->format('d.m.Y H:i') ?? '-' }}</td><td><button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#fill-details-{{ $f->id }}">Detay</button></td></tr>
 @empty<tr><td colspan="11">Sonuç yok</td></tr>@endforelse
 </tbody></table></div>{{ $fillings->withQueryString()->links() }}
 @foreach($fillings as $f)
 <div class="modal fade" id="fill-details-{{ $f->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Dolum Detay — {{ $f->productionOrder?->batch_number ?? $f->id }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body">
  <h6>Fiziksel reçete: 1 ürün için miktarlar</h6><table class="table table-sm table-bordered"><thead><tr><th>Malzeme</th><th>Stok Kodu</th><th>Birim miktar</th><th>Birim</th></tr></thead><tbody>@forelse($f->physicalFormula?->details ?? [] as $d)<tr><td>{{ $d->parameter?->name ?? '-' }}</td><td>{{ $d->parameter?->stock_code ?? '-' }}</td><td>{{ $d->quantity }}</td><td>{{ $d->parameter?->unit ?? '-' }}</td></tr>@empty<tr><td colspan="4">Fiziksel reçete bulunamadı</td></tr>@endforelse</tbody></table>
  <h6>Planlanan fiziksel malzeme miktarları</h6><table class="table table-sm table-bordered"><thead><tr><th>Malzeme</th><th>Tanım</th><th>Hesaplanan ihtiyaç</th></tr></thead><tbody>@forelse($f->calculated_materials ?? [] as $m)<tr><td>{{ data_get($m,'parameter','-') }}</td><td>{{ data_get($m,'label','-') }}</td><td>{{ data_get($m,'calculated_quantity','-') }} <span class="text-muted">(birim stok kartından doğrulanmalı)</span></td></tr>@empty<tr><td colspan="3">Hesaplanmış malzeme yok</td></tr>@endforelse</tbody></table>
  <h6>Üretim logları</h6><ul class="list-group">@forelse($f->productionOrder?->logs ?? [] as $log)<li class="list-group-item"><strong>{{ $log->event }}</strong> — {{ $log->description }} <small>{{ $log->created_at?->format('d.m.Y H:i') }}</small></li>@empty<li class="list-group-item">Log kaydı yok</li>@endforelse</ul>
 </div></div></div></div>
 @endforeach
</div>
@endsection
