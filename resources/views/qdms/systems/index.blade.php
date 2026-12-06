@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between mb-3"><h5>KYS / Yönetim Sistemleri</h5><div><a href="{{route('qdms.standards.index')}}" class="btn btn-outline-primary">Standartlar</a> <a href="{{route('qdms.systems.create')}}" class="btn btn-primary">+ Yeni KYS</a></div></div>
<div class="row g-3">@forelse($systems as $s)<div class="col-md-4"><div class="card h-100"><div class="card-body"><span class="badge bg-secondary">{{ $s->code }}</span><h5 class="mt-2">{{ $s->name }}</h5><p class="text-muted">{{ \Illuminate\Support\Str::limit($s->scope,120) }}</p><p>{{ $s->templates_count }} şablon · {{ $s->documents_count }} doküman</p><a href="{{route('qdms.systems.show',$s)}}" class="btn btn-outline-primary btn-sm">Aç</a></div></div></div>@empty<div class="col-12"><div class="alert alert-info">Henüz KYS tanımlı değil. İlk KYS'yi oluşturun.</div></div>@endforelse</div>
@if($archivedSystems->isNotEmpty())<details class="card mt-4"><summary class="card-header">Arşivlenen KYS'ler ({{$archivedSystems->count()}})</summary><div class="card-body">
@foreach($archivedSystems as $archived)<div class="d-flex justify-content-between align-items-center py-2 border-bottom"><span>{{$archived->code}} — {{$archived->name}}</span>
<form action="{{route('qdms.systems.restore',$archived->id)}}" method="post">@csrf<input type="hidden" name="confirmed" value="1"><button class="btn btn-sm btn-outline-success">Geri yükle</button></form></div>@endforeach
</div></details>@endif
@endsection
