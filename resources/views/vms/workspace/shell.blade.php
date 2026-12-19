@extends('layouts.admin')
@section('title','ANKA | MK VMS Studio')
@section('css') @include('vms.style') @endsection
@section('content')
<div class="vms-ui container-fluid py-2">
@include('vms.page-heading')
@include('vms.messages')
@yield('workspace')
</div>
@endsection
