@extends('layouts.admin')
@section('title','MK QDMS Studio')
@section('content')
<div class="container-fluid py-3">
 <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
  <h3 class="m-0"><i class="bi bi-diagram-3"></i> MK QDMS Studio</h3>
  <a href="{{ route('qdms.systems.index') }}" class="btn btn-outline-secondary btn-sm">KYS Listesi</a>
 </div>
 @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
 @if($errors->any())<div class="alert alert-danger"><strong>Kontrol edilecek alanlar:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
 @yield('qdms_content')
</div>
@endsection
