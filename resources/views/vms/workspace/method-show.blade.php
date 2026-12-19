@extends('vms.workspace.shell')
@section('workspace')
<div class="card"><div class="card-body"><div class="d-flex flex-wrap justify-content-between gap-2"><div><h2 class="h4">{{ $method->code }} — {{ $method->name }}</h2><p>Revizyon {{ $method->revision }} · {{ $method->status==='released'?'Yayında':'Taslak' }}</p><div>{{ $method->details['matrix']??'' }} · {{ $method->details['kind']??'' }} · {{ $method->details['range']??'' }}</div></div><div class="d-flex flex-wrap gap-2 align-items-start">
@if($manage && $method->status==='draft')<a class="btn btn-outline-primary" href="{{ route('vms.methods.edit',$method) }}">Düzenle</a>@endif
@if($method->status==='draft' && $canRelease)<form method="POST" action="{{ route('vms.methods.release',$method) }}" onsubmit="return confirm('Revizyon kilitlenecek. Devam?')">@csrf<button class="btn btn-primary">Yayına al</button></form>@endif
@if($manage && $method->status==='released')<form method="POST" action="{{ route('vms.methods.revise',$method) }}">@csrf<button class="btn btn-outline-secondary">Yeni revizyon</button></form><a class="btn btn-primary" href="{{ route('vms.studies.create',['method_id'=>$method->id]) }}">Yeni çalışma</a>@endif
</div></div><p class="mt-3 mb-0">{{ $method->details['notes']??'' }}</p></div></div>
@php $details=$method->details; @endphp @include('vms.workspace.snapshot')
@endsection
