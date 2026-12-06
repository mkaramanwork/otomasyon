@extends('layouts.admin')
@section('title', 'Sipariş / Teklif Düzenle')
@section('content')
<div class="container-fluid py-2">
    <h4 class="mb-1">{{ $order->tracking_code }} · Sipariş Düzenle</h4>
    <p class="text-muted mb-3">Siparişe ait satır kimlikleri korunarak güncelleme yapılır.</p>
    @include('orders._form', ['order' => $order])
</div>
@endsection
