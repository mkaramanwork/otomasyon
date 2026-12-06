@extends('layouts.admin')
@section('title', 'İş Emirleri | Üretim Takibi')
@section('content')
@php
    $groups = [
        'all' => ['Tümü', $counts->sum()],
        'planned' => ['Planlandı', $counts['planned'] ?? 0],
        'in_production' => ['Üretimde', ($counts['in_production'] ?? 0) + ($counts['addition'] ?? 0)],
        'produced' => ['Laboratuvar / Dolum Bekliyor', $counts['produced'] ?? 0],
        'in_filling' => ['Dolumda', $counts['in_filling'] ?? 0],
        'conditional' => ['Yonetici Karari Bekliyor', $conditionalCount ?? 0],
        'filled' => ['Bitti', $counts['filled'] ?? 0],
        'cancelled' => ['İptal', $counts['cancelled'] ?? 0],
    ];
    $statusLabels = ['planned'=>'Planlandı','in_production'=>'Üretimde','addition'=>'İlave Revizyonu','produced'=>'Harmanlama Tamam / Dolum Bekliyor','in_filling'=>'Dolumda','filled'=>'Bitti','cancelled'=>'İptal'];
    $statusColors = ['planned'=>'secondary','in_production'=>'primary','addition'=>'warning','produced'=>'info','in_filling'=>'warning','filled'=>'success','cancelled'=>'danger'];
@endphp
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div><h4 class="mb-1">İş Emirleri · Üretim Takibi</h4><small class="text-muted">Planlama → Üretim yöneticisi onayı → Operatör → Dolum</small></div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('production_orders.planning.index') }}" class="btn btn-outline-success">Siparişten Planla</a>
            <a href="{{ route('production_orders.process') }}" class="btn btn-outline-primary">Aktif Üretimler</a>
        </div>
    </div>
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach($groups as $code => $group)
            <a class="btn btn-sm {{ $statusGroup === $code ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('production_orders.index', array_filter(['status_group'=>$code, 'q'=>$searchTerm])) }}">
                {{ $group[0] }} <span class="badge text-bg-light ms-1">{{ $group[1] }}</span>
            </a>
        @endforeach
    </div>
    <form action="{{ route('production_orders.index') }}" method="GET" class="row g-2 mb-3">
        <input type="hidden" name="status_group" value="{{ $statusGroup }}">
        <div class="col-md-9"><input name="q" type="search" class="form-control" value="{{ $searchTerm }}" maxlength="120" placeholder="İş emri no, sipariş no, stok kodu, ürün, müşteri ara..."></div>
        <div class="col-md-3 d-flex gap-2"><button type="submit" class="btn btn-primary">Ara</button><a class="btn btn-outline-secondary" href="{{ route('production_orders.index') }}">Temizle</a></div>
    </form>
    <div class="alert alert-light border small">İş emrini yalnız yetkili <strong>üretim yöneticisi</strong> Üretime Al işlemiyle başlatabilir. Başlatılan işler operatörün <strong>Aktif Üretimler</strong> ekranına otomatik düşer. Harmanlama bitmiş, doluma henüz geçmemiş işler ayrı izlenir.</div>
    <div class="table-responsive"><table class="table table-sm table-bordered table-hover align-middle">
        <thead class="table-light"><tr><th>İş Emri</th><th>Sipariş No / Cari</th><th>Stok Kodu / Ürün</th><th>Hat</th><th>Planlanan Tarih</th><th>Miktar</th><th>Durum</th><th>İşlemler</th></tr></thead>
        <tbody>
        @forelse($orders as $order)
            @php
                $varianceLog = $order->logs->first();
                $variance = $varianceLog && $varianceLog->event === 'Dolum Sapma Bildirimi' ? json_decode((string)$varianceLog->description, true) : null;
                $awaitsConditional = $order->status === 'in_filling' && is_array($variance) && !empty($variance['reason']);
            @endphp
            <tr>
                <td><strong>{{ $order->batch_number }}</strong></td>
                <td><strong>{{ $order->orderItem?->order?->tracking_code ?? 'Bağımsız' }}</strong><br><small class="text-muted">{{ $order->productionCustomer?->name ?? $order->customer?->name ?? '-' }}</small></td>
                <td><small>{{ $order->stockCard?->stock_code ?? '-' }}</small><br>{{ $order->stockCard?->stock_name ?? $order->product?->name ?? '-' }}</td>
                <td>{{ $order->line?->name ?? '-' }}</td>
                <td>{{ $order->planned_at?->format('d.m.Y H:i') ?? '-' }}</td>
                <td>{{ number_format((float)$order->quantity_kg,2,',','.') }} kg @if($order->planned_quantity)<br><small>{{ $order->planned_quantity }} adet</small>@endif</td>
                <td>@if($awaitsConditional)<span class="badge bg-danger">Yonetici Karari Bekliyor</span>@else<span class="badge text-bg-{{ $statusColors[$order->status] ?? 'secondary' }}">{{ $statusLabels[$order->status] ?? $order->status }}</span>@endif</td>
                <td><div class="d-flex gap-1 flex-wrap">
                    <a href="{{ route('production_orders.show',$order) }}" class="btn btn-sm btn-outline-info">Detay</a>
                    <a target="_blank" href="{{ route('production_orders.print',$order) }}" class="btn btn-sm btn-outline-dark">Yazdır</a>
                    @if($order->status === 'planned')
                        <a class="btn btn-sm btn-outline-info" href="{{ route('production_orders.filling-plan.show',$order) }}">Dolum Plani</a>
                        <a href="{{ $order->order_item_id ? route('production_orders.planning.edit',$order) : route('production_orders.edit',$order) }}" class="btn btn-sm btn-outline-primary">Düzenle</a>
                        @if($canStartProduction)
                        <form action="{{ route('production_orders.start',$order) }}" method="POST" onsubmit="return confirm('Bu iş emrini üretime alıp operatör ekranına göndermek istiyor musunuz?');">@csrf<button class="btn btn-sm btn-success" type="submit">Üretime Al</button></form>
                        @endif
                    @elseif($order->status === 'produced')
                        <a href="{{ route('production_orders.filling-plan.show', $order) }}" class="btn btn-sm btn-warning">Dolum Planini Yonet</a>
                    @elseif($order->status === 'in_filling')
                        @if($awaitsConditional)
                          <div class="border rounded p-2 bg-light">
                            <div><strong>Plan:</strong> {{ $variance['planned'] ?? '-' }} adet, <strong>Gerceklesen:</strong> {{ $variance['actual'] ?? '-' }} adet</div>
                            <div><strong>Fark:</strong> {{ $variance['difference'] ?? '-' }} adet</div>
                            <div><strong>Onceki turlar:</strong> {{ $variance['previous_actual'] ?? 0 }} adet</div>
                            <div><strong>Gerekce:</strong> {{ $variance['reason'] ?? '-' }}</div>
                            <small class="text-muted">Bildiren: {{ $varianceLog->user?->name ?? 'Kullanici' }} · {{ $varianceLog->logged_at ? \Carbon\Carbon::parse($varianceLog->logged_at)->format('d.m.Y H:i') : '-' }}</small>
                            @if($canStartProduction)
                            @if((int)($variance['difference'] ?? 0) < 0)
                            <form action="{{ route('production_orders.dispatch-remaining',$order) }}" method="POST" onsubmit="return confirm('Kalan {{ abs((int)($variance['difference'] ?? 0)) }} adet doluma yeniden gonderilsin mi?');">@csrf
                              <button type="submit" class="btn btn-sm btn-primary mt-2">Kalan {{ abs((int)($variance['difference'] ?? 0)) }} Adedi Yeniden Gonder</button>
                            </form>
                            @endif
                            <form action="{{ route('production_orders.conditional-close',$order) }}" method="POST" onsubmit="return confirm('Gerceklesen adet ve gerekceyi kontrol ettiniz mi? Bu is emri sartli olarak kapatilacak.');">@csrf
                              <button type="submit" class="btn btn-sm btn-warning mt-2">Gerekceli Sartli Kapat</button>
                            </form>
                            @endif
                          </div>
                        @else
                          <a href="{{ route('production_orders.filling') }}" class="btn btn-sm btn-outline-success">Dolum Takibi</a>
                        @endif
                    @elseif($order->status === 'in_production')
                        <a class="btn btn-sm btn-outline-success" href="{{ route('production_orders.process') }}">Operatör Ekranı</a>
                        <a class="btn btn-sm btn-outline-info" href="{{ route('production_orders.filling-plan.show',$order) }}">Dolum Plani</a>
                    @endif
                </div></td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center text-muted py-4">Bu filtreye uygun iş emri bulunamadı.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="mt-3">{{ $orders->links() }}</div>
</div>
@endsection
