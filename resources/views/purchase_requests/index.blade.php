@extends('layouts.admin')
@section('content')
@php
$names=['pending_control'=>'Kontrol Bekliyor','pending_lab'=>'Laboratuvar Müdürü Onayı Bekliyor','pending_gm'=>'Genel Müdür Onayı Bekliyor','approved'=>'Onaylandı / Satın Alma Bekliyor','procurement'=>'Satın Alma İşleminde','ordered'=>'Sipariş Verildi / Mal Kabul Bekliyor','inspection'=>'Mal Kabul Kontrolünde','accepted'=>'Kabul Edildi','draft'=>'Düzeltme Taslağı','rejected'=>'Reddedildi'];
@endphp
<div class="container">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><h3>Satın Alma Talepleri</h3>
@if(\App\Support\MkwepPurchaseAccess::can('request'))<a href="{{ route('purchase-requests.create') }}" class="btn btn-primary">+ Yeni Talep</a>@endif</div>
@if(\App\Support\MkwepPurchaseAccess::manager())<a href="{{ route('purchase-settings.index') }}" class="btn btn-outline-secondary btn-sm my-2">Satın Alma Yetki Ayarları</a>@endif
@if(session('success'))<div class="alert alert-success mt-2">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger mt-2">{{ session('error') }}</div>@endif
@if($errors->any())<div class="alert alert-danger mt-2"><strong>İşlem tamamlanamadı:</strong><ul class="mb-0">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
<div class="d-flex flex-wrap gap-2 my-3" role="group" aria-label="Talep filtreleri">
<a class="btn {{ $filter==='all'?'btn-primary':'btn-outline-primary' }}" href="{{ route('purchase-requests.index') }}">Tüm Talepler</a>
<a class="btn {{ $filter==='pending'?'btn-primary':'btn-outline-primary' }}" href="{{ route('purchase-requests.index',['filter'=>'pending']) }}">Benim İşlemimi Bekleyenler <span class="badge bg-light text-dark">{{ $pendingCount }}</span></a>
<a class="btn {{ $filter==='mine'?'btn-primary':'btn-outline-primary' }}" href="{{ route('purchase-requests.index',['filter'=>'mine']) }}">Oluşturduğum Talepler</a>
</div>
<div class="card shadow-sm"><div class="card-body p-0"><div class="table-responsive">
<table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th class="ps-3">Talep No</th><th>Kalem</th><th>Durum / İşlem Sırası</th><th>GM Onayı</th><th class="text-end pe-3">İşlemler</th></tr></thead><tbody>
@forelse($requests as $pr)
<tr><td class="ps-3 fw-semibold">{{ $pr->request_code }}</td><td>{{ $pr->items_count }}</td>
<td><span class="badge {{ in_array($pr->status,['approved','accepted'])?'bg-success':(in_array($pr->status,['rejected'])?'bg-danger':'bg-secondary') }}">{{ $names[$pr->status]??$pr->status }}</span></td>
<td>{{ $pr->gm_approval_required?'Gerekli':'İstenmedi' }}</td>
<td class="text-end pe-3"><div class="d-inline-flex flex-wrap justify-content-end gap-2">
<a class="btn btn-sm btn-outline-primary" href="{{ route('purchase-requests.show',$pr->id) }}">Detay / İşlemler</a>
@if(in_array($pr->status,['draft','pending_control']) && ((int)$pr->requested_by===(int)auth()->id() || \App\Support\MkwepPurchaseAccess::manager()))
<a class="btn btn-sm btn-outline-warning" href="{{ route('purchase-requests.edit',$pr->id) }}">Düzenle</a>@endif
@if($pr->approved_at)<a class="btn btn-sm btn-outline-dark" target="_blank" rel="noopener noreferrer" href="{{ route('purchase-requests.form',$pr->id) }}">QDMS Form / Yazdır</a>@endif
</div></td></tr>
@empty<tr><td colspan="5" class="text-center text-muted py-4">Bu filtrede talep bulunamadı.</td></tr>@endforelse
</tbody></table></div></div></div>
<div class="mt-3">{{ $requests->links() }}</div>
<p class="text-muted small mt-3">Yetkili kişi, kendisine atanmış kayıtları “Benim İşlemimi Bekleyenler” sekmesinde görür. Onay butonu yalnızca ilgili talebin detayında ve yetkili kişiye görünür.</p>
</div>
@endsection
