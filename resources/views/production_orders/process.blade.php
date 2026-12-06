@extends('layouts.admin')

@section('title', 'Üretimdeki İş Emirleri')

@section('content')
<div class="row">
  <div class="col-md-12">
    <div class="d-flex justify-content-between align-items-center mb-3"><h4 class="mb-0">Operatör · Aktif Üretim Süreci</h4><a class="btn btn-outline-secondary btn-sm" href="{{ route('production_orders.index') }}">İş Emirleri</a></div>
    <div class="alert alert-info">Üretime Başla işlemiyle durumu <strong>in_production</strong> olan iş emirleri burada görünür. Reçete adımlarını iş emri detayından veya adım ekranlarından tamamlayabilirsiniz.</div>

    @if($orders->isEmpty())
      <div class="alert alert-info">Şu anda üretimde olan iş emri bulunmamaktadır.</div>
    @else
      <table class="table table-bordered table-striped">
        <thead class="table-dark">
          <tr>
            <th>İş Emri No</th>
            <th>Cari / Sipariş</th>
            <th>Ürün</th>
            <th>Hat</th>
            <th>Planlanan</th>
            <th>Miktar</th>
            <th>Formül</th>
            <th>İşlem</th>
          </tr>
        </thead>
        <tbody>
          @foreach($orders as $order)
            <tr>
              <td><strong>{{ $order->batch_number }}</strong></td>
              <td>{{ $order->productionCustomer?->name ?? $order->customer?->name ?? "-" }}<br><small>{{ $order->orderItem?->order?->tracking_code ?? "-" }}</small></td>
              <td>{{ $order->stockCard?->stock_name ?? $order->product?->name ?? "-" }}</td>
              <td>{{ $order->line?->name ?? "-" }}</td>
              <td>{{ \Carbon\Carbon::parse($order->planned_at)->format('d.m.Y H:i') }}</td>
              <td>{{ number_format($order->quantity_kg, 2) }} kg</td>
              <td>{{ $order->formula?->name ?? "-" }}</td>
              <td class="d-flex gap-2">
                {{-- Görüntüle --}}
                <a href="{{ route('production_orders.show', $order->id) }}" 
                   class="btn btn-sm btn-outline-info">
                  Görüntüle
                </a>

                <a href="{{ route('production_orders.print',$order) }}" target="_blank" class="btn btn-sm btn-outline-dark">Yazdır</a>
                <span class="badge bg-info align-self-center">{{ $order->steps->where('status', 'tamamlandı')->count() }}/{{ $order->steps->count() }} adım</span>
                {{-- İlave Ver --}}
                <form action="{{ route('production_orders.addition', $order->id) }}" 
                      method="POST" 
                      onsubmit="return confirm('İlave olduğuna emin misin?');">
                  @csrf
                  <button class="btn btn-sm btn-warning">İlave Ver</button>
                </form>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif
  </div>
</div>
@endsection
