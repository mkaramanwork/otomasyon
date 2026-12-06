@extends('layouts.admin')
@section('title', 'Stok Kartları')
@section('content')
<div class="container-fluid py-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div><h4 class="mb-1">Stok Kartları</h4><div class="text-muted">Mevcut ürünlere bağlı üretim stok kodları</div></div>
    @if(auth()->user()?->hasRole('admin'))<a class="btn btn-primary" href="{{ route('stock-cards.create') }}"><i class="bi bi-plus-circle me-1"></i> Yeni Stok Kartı</a>@endif
  </div>
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  <div class="card mb-3"><div class="card-body">
    <form method="GET" action="{{ route('stock-cards.index') }}" class="row g-2 align-items-end">
      <div class="col-md-8"><label class="form-label" for="q">Stok kodu veya stok adı ara</label><input class="form-control" id="q" name="q" value="{{ request('q') }}" placeholder="Ör. 152-FRY veya FREYA"></div>
      <div class="col-md-4"><button class="btn btn-outline-primary" type="submit">Ara</button> <a href="{{ route('stock-cards.index') }}" class="btn btn-outline-secondary">Temizle</a></div>
    </form>
  </div></div>
  <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr><th>Stok kodu</th><th>Stok adı</th><th>Mevcut ürün</th><th>Birim</th><th>Yoğunluk kg/L</th><th>GTİP</th><th>Fiyat</th><th>Kimyasal Reçete</th><th>Fiziksel Reçete</th><th>Durum</th><th>İşlem</th></tr></thead>
    <tbody>
    @forelse($cards as $card)
      <tr><td class="fw-semibold">{{ $card->stock_code }}</td><td>{{ $card->stock_name }}</td><td>{{ $card->product?->name ?? '-' }}</td><td>{{ $card->base_unit }}</td><td>{{ $card->density_kg_l ?? '-' }}</td><td>{{ $card->gtip ?? '-' }}</td><td>{{ number_format($card->unit_price, 2, ',', '.') }} {{ ['TRY'=>'₺','USD'=>'$','EUR'=>'€','GBP'=>'£'][$card->currency] ?? $card->currency }}</td><td>{{ $card->chemicalFormula?->recipe_code ?? "—" }}</td><td>{{ $card->physicalFormula?->recipe_code ?? "—" }}</td><td><span class="badge {{ $card->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $card->is_active ? 'Aktif' : 'Pasif' }}</span></td><td class="text-nowrap">
          <a class="btn btn-sm btn-outline-info me-1" href="{{ route('stock-cards.show', $card) }}"><i class="bi bi-eye me-1"></i> Görüntüle</a>
          @if(auth()->user()?->hasRole('admin'))
            <a class="btn btn-sm btn-outline-primary" href="{{ route('stock-cards.edit', $card) }}">Düzenle</a>
          @endif
        </td></tr>
    @empty <tr><td colspan="11" class="text-center text-muted py-4">Henüz stok kartı yok.</td></tr>
    @endforelse
    </tbody>
  </table></div><div class="card-footer">{{ $cards->links() }}</div></div>
</div>
@endsection
