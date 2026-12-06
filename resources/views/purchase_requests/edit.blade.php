@extends('layouts.admin')
@section('content')
<div class="container"><h3>Talebi Düzenle – {{ $request->request_code }}</h3>
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('purchase-requests.update',$request->id) }}">@csrf @include('purchase_requests._fields')<button class="btn btn-primary">Değişiklikleri Kaydet</button></form></div>
@endsection
