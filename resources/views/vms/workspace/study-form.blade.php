@extends('vms.workspace.shell')
@section('workspace')
<h2 class="h4 mb-3">{{ $study?'Çalışma düzenle':'Yeni çalışma' }}</h2>
@if(!$study)<form method="GET" action="{{ route('vms.studies.create') }}" class="card card-body mb-3"><label class="form-label">Yayındaki metot revizyonu</label><div class="d-flex gap-2"><select name="method_id" class="form-select" required><option value="">Seçiniz</option>@foreach($methods as $m)<option value="{{ $m->id }}" @selected($selected?->id===$m->id)>{{ $m->code }} — {{ $m->name }} / Rev. {{ $m->revision }}</option>@endforeach</select><button class="btn btn-outline-primary">Metodu yükle</button></div></form>@endif
@if($study)
<div class="alert alert-info py-2">Taslak çalışma her zaman düzenlenebilir. Teknik kapsam değişirse eski ölçümler ve sonuçlar geçmişte korunur; yeni kapsam için boş veri formu açılır. Profil eşleştirmeleri korunur.</div>
@endif
@if($selected)
<form method="POST" action="{{ $study?route('vms.studies.update',$study):route('vms.studies.store') }}">@csrf @if($study) @method('PUT') @endif
<input type="hidden" name="method_id" value="{{ $selected->id }}">
@php $details=$study?->details??$selected->details; @endphp
<div class="card"><div class="card-body"><p class="text-secondary">{{ $selected->code }} — {{ $selected->name }} / Rev. {{ $selected->revision }}</p><div class="row g-3 mb-3"><div class="col-md-8"><label class="form-label">Çalışma adı</label><input class="form-control" name="title" required value="{{ old('title',$study?->title??$selected->name) }}"></div><div class="col-md-4"><label class="form-label">Çalışma türü</label><select name="type" class="form-select">@foreach(config('vms_workspace.study_types') as $key=>$label)<option value="{{ $key }}" @selected(old('type',$study?->type)===$key)>{{ $label }}</option>@endforeach</select></div></div>@include('vms.workspace.fields')</div><div class="card-footer"><button class="btn btn-primary">Çalışmayı kaydet</button></div></div></form>
@else <div class="alert alert-light">Önce yayına alınmış bir metot seçin.</div> @endif
@endsection
