@extends('layouts.admin')
@section('title', 'Siparişler ve Teklifler')
@section('content')
<div class="container-fluid py-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="mb-1">Siparişler ve Teklifler</h4>
            <p class="mb-0 text-muted">Her kayıt sabit MKWeP sipariş ID'siyle takip edilir.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('orders.template') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-spreadsheet me-1"></i> Excel Şablonu</a>
            <a href="{{ route('orders.import') }}" class="btn btn-outline-danger btn-sm">Excel'den Sipariş Al</a>
            <a href="{{ route('production-customers.index') }}" class="btn btn-outline-primary btn-sm">Cari Kartları</a>
            <a href="{{ route('orders.create') }}" class="btn btn-danger btn-sm">+ Yeni Sipariş</a>
        </div>
    </div>
    @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
    @if(session('error')) <div class="alert alert-danger">{{ session('error') }}</div> @endif
    <div class="row g-3 mb-3">
        <div class="col-md-4"><div class="card shadow-sm"><div class="card-body"><small class="text-muted">Sipariş / Teklif</small><div class="fs-4 fw-bold">{{ $orders->count() }}</div></div></div></div>
        <div class="col-md-4"><div class="card shadow-sm"><div class="card-body"><small class="text-muted">Onaylanan</small><div class="fs-4 fw-bold">{{ $orders->where('status','approved')->count() }}</div></div></div></div>
        <div class="col-md-4"><div class="card shadow-sm"><div class="card-body"><small class="text-muted">Bekleyen</small><div class="fs-4 fw-bold">{{ $orders->where('status','pending')->count() }}</div></div></div></div>
    </div>
    <div class="card shadow-sm">
        <div class="card-body table-responsive">
            <form method="GET" action="{{ route('orders.index') }}" class="d-flex flex-wrap gap-2 mb-3">
                <input class="form-control" style="max-width:360px" name="q" value="{{ request('q') }}" placeholder="Cari kodu, sipariş no, stok kodu, müşteri...">
                <select class="form-select" name="status" style="max-width:160px"><option value="">Tüm Durumlar</option>@foreach(['pending'=>'Beklemede','approved'=>'Onaylandı','rejected'=>'Reddedildi'] as $key=>$val)<option value="{{ $key }}" @selected(request('status')===$key)>{{ $val }}</option>@endforeach</select>
                <button class="btn btn-primary">Sorgula</button><a class="btn btn-outline-secondary" href="{{ route('orders.index') }}">Temizle</a>
            </form>
            <table class="table table-sm table-hover align-middle" id="mk-order-table">
                <thead class="table-light">
                <tr><th>MK ID</th><th>Müşteri / Referans</th><th>Tip / Durum</th><th>Termin</th><th>Satır İlerlemesi</th><th class="text-end">TL / USD</th><th>İşlemler</th></tr>
                </thead>
                <tbody>
                @forelse($orders as $order)
                <tr class="mk-order-entry">
                    <td><strong>{{ $order->tracking_code }}</strong><br><small class="text-muted">#{{ $order->id }}</small></td>
                    <td>@if($order->productionCustomer)<a href="{{ route('production-customers.show',$order->productionCustomer) }}">{{ $order->productionCustomer->customer_code }}</a><br>@endif{{ $order->customer_name }}<br><small class="text-muted">{{ $order->customer_reference ?: 'Referans yok' }}</small></td>
                    <td>
                        <span class="badge text-bg-light border">{{ $order->type }}</span>
                        <span class="badge text-bg-{{ ['approved'=>'success','rejected'=>'danger','pending'=>'warning'][$order->status] ?? 'secondary' }}">{{ ['approved'=>'Onaylandı','rejected'=>'Reddedildi','pending'=>'Beklemede'][$order->status] ?? $order->status }}</span>
                    </td>
                    <td>{{ $order->delivery_date?->format('d.m.Y') ?? '—' }}</td>
                    <td>{{ $order->items->where('status', 'tamamlandı')->count() }} / {{ $order->items->count() }} <small class="text-muted">satır</small></td>
                    <td class="text-end">{{ number_format($order->total_price, 2, ',', '.') }} ₺<br><small class="text-muted">{{ number_format($order->total_price_usd, 2, ',', '.') }} $</small></td>
                    <td>
                        <div class="d-flex flex-wrap gap-1">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#orderModal{{ $order->id }}">Detay</button>
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('orders.edit', $order) }}">Düzenle</a>
                            <a class="btn btn-sm btn-outline-success" href="{{ route('orders.export', $order) }}">Excel</a>
                            <form method="POST" action="{{ route('orders.destroy', $order) }}" onsubmit="return confirm('Bu siparişi silmek istediğinize emin misiniz?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger">Sil</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-muted text-center py-4">Henüz sipariş kaydı bulunmuyor.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@foreach($orders as $order)
<div class="modal fade" id="orderModal{{ $order->id }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">{{ $order->tracking_code }} · {{ $order->customer_name }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="row g-2 mb-3">
                <div class="col-md-4"><strong>Müşteri sipariş no:</strong> {{ $order->customer_reference ?: '—' }}</div>
                <div class="col-md-4"><strong>Termin:</strong> {{ $order->delivery_date?->format('d.m.Y') ?? '—' }}</div>
                <div class="col-md-4"><strong>Genel iskonto:</strong> %{{ number_format($order->global_discount ?? 0, 2, ',', '.') }}</div>
            </div>
            <div class="table-responsive"><table class="table table-sm align-middle">
                <thead class="table-light"><tr><th>Satır ID</th><th>Ürün</th><th>Adet</th><th>TL / adet</th><th>USD / adet</th><th>İskonto</th><th>Satır TL</th><th>Durum</th></tr></thead>
                <tbody>
                @foreach($order->items as $item)
                    <tr>
                        <td>#{{ $item->id }}</td><td>{{ $item->stockCard ? ($item->stockCard->stock_code . ' — ' . $item->stockCard->stock_name) : ($item->product?->name ?? 'Ürün kaydı yok') }}</td><td>{{ $item->quantity }}</td>
                        <td>{{ number_format($item->unit_price, 4, ',', '.') }}</td>
                        <td>{{ $item->unit_price_usd !== null ? number_format($item->unit_price_usd, 4, ',', '.') : 'Eski kayıt / fiyat yok' }}</td>
                        <td>%{{ number_format($item->discount, 2, ',', '.') }}</td>
                        <td>{{ number_format($item->total_price, 2, ',', '.') }}</td>
                        <td>
                        @if($item->status === 'beklemede')
                            <span class="badge text-bg-warning">Beklemede</span>
                            <form class="d-inline" method="POST" action="{{ route('orders.items.complete', $item) }}">@csrf <button type="submit" class="btn btn-sm btn-outline-success">Tamamlandı İşaretle</button></form>
                        @else <span class="badge text-bg-success">Tamamlandı</span> @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </div>
        <div class="modal-footer"><button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Kapat</button></div>
    </div></div>
</div>
@endforeach
<script>
document.addEventListener('DOMContentLoaded', function () {
    const box = document.getElementById('mk-order-search');
    if (!box) return;
    box.addEventListener('input', function () {
        const text = this.value.toLocaleLowerCase('tr-TR');
        document.querySelectorAll('#mk-order-table .mk-order-entry').forEach(tr => {
            tr.style.display = tr.textContent.toLocaleLowerCase('tr-TR').includes(text) ? '' : 'none';
        });
    });
});
</script>
@endsection
