@extends('layouts.tv')

@section('title', 'Üretim Takip Paneli')

@section('content')
<div class="container-fluid">
  <h2 class="text-center my-4">Üretim Durumları</h2>

  <div class="table-responsive">
    <table class="table table-bordered table-striped table-hover text-center align-middle">
      <thead class="table-dark">
        <tr>
          <th>Batch No</th>
          <th>Ürün</th>
          <th>Müşteri</th>
          <th>Üretim Hattı</th>
          <th>Dolum Hattı</th>
          <th>Dolum Miktarı</th>
          <th>Plan</th>
          <th>Miktar</th>
          <th>Durum</th>
          <th>Güncelleme</th>
        </tr>
      </thead>
      <tbody>
        @forelse($orders as $order)
          <tr>
            <td>{{ $order->batch_number ?? 'Tanımsız' }}</td>
            <td>{{ $order->product?->name ?? '-' }}</td>
            <td>{{ $order->customer?->name ?? '-' }}</td>
            <td>{{ $order->productionLine?->name ?? '-' }}</td>
            <td>
              {{ $order->filling?->fillingLine?->name ?? '-' }}
            </td>
            <td>
              @php $fillingKg = $order->filling?->total_kg; @endphp
              {{ $fillingKg !== null ? number_format((float) $fillingKg, 2, ',', '.') . ' kg' : '-' }}
            </td>
            <td>{{ $order->planned_at ? \Carbon\Carbon::parse($order->planned_at)->format('d.m.Y H:i') : '-' }}</td>
            <td>{{ $order->quantity_kg !== null ? number_format((float) $order->quantity_kg, 2, ',', '.') . ' kg' : '-' }}</td>
            <td>
              @if($order->status === 'planned')
                <span class="badge bg-secondary">Planlandı</span>
              @elseif($order->status === 'in_production')
                <span class="badge bg-warning text-dark">Üretimde</span>
              @elseif($order->status === 'in_filling')
                <span class="badge bg-info text-dark">Dolumda</span>
              @elseif($order->status === 'produced')
                <span class="badge bg-success">Tamamlandı</span>
              @elseif($order->status === 'filled')
                <span class="badge bg-primary">Dolum Tamamlandı</span>
              @elseif($order->status === 'cancelled')
                <span class="badge bg-danger">İptal</span>
              @else
                <span class="badge bg-secondary">{{ $order->status ?? 'Tanımsız' }}</span>
              @endif
            </td>
            <td>{{ $order->updated_at?->diffForHumans() ?? '-' }}</td>
          </tr>
        @empty
          <tr><td colspan="10" class="text-muted py-4">Gösterilecek üretim kaydı bulunamadı.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
