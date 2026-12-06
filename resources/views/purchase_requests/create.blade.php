@extends('layouts.admin')
@section('content')
<div class="container"><h3>Satın Alma Talebi Oluştur</h3>
<p class="text-muted">Talep kaydedildiğinde önce Kontrol Eden'e, ardından Laboratuvar Müdürüne yönlendirilir. GM onayı yalnızca kutu seçilirse istenir.</p>
@if($errors->any())<div class="alert alert-danger" role="alert"><strong>Talep kaydedilemedi. Lütfen aşağıdaki alanları kontrol edin:</strong><ul class="mb-2">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
@if($errors->has('settings')||$errors->has('gm_approval_required'))<div class="small">Eksik sorumlu ataması varsa yönetici <a href="{{ route('purchase-settings.index') }}">Satın Alma Yetki Ayarları</a> ekranından düzeltebilir (bu ekran yalnızca yöneticiye açıktır).</div>@endif</div>@endif
<form method="POST" action="{{ route('purchase-requests.store') }}">@csrf @include('purchase_requests._fields')<button class="btn btn-primary">Talebi Oluştur ve Kontrole Gönder</button></form></div>
@endsection
