@extends('layouts.admin')
@section('title', 'Yeni Sipariş / Teklif')
@section('content')
<div class="container-fluid py-2">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div><h4 class="mb-1">Yeni Sipariş / Teklif</h4><p class="text-muted mb-0">Ürün fiyatları otomatik gelir, yalnızca bu sipariş için değiştirilebilir.</p></div>
        <a href="{{ route('orders.import') }}" class="btn btn-outline-danger">Excel'den Aktar</a>
    </div>
    @include('orders._form', ['order' => null])
</div>
@endsection
