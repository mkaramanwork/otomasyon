@extends('qdms._top')
@section('qdms_content')
@php($edit=$system->exists)
<h5>{{ $edit?'KYS Düzenle':'Yeni KYS Oluştur' }}</h5>
<form method="post" enctype="multipart/form-data" action="{{ $edit?route('qdms.systems.update',$system):route('qdms.systems.store') }}" class="card"><div class="card-body">
 @csrf @if($edit)@method('PUT')@endif
 <div class="row g-3">
  <div class="col-md-4"><label class="form-label">KYS Kodu</label><input required maxlength="40" name="code" class="form-control" value="{{old('code',$system->code)}}" placeholder="KYS-001"></div>
  <div class="col-md-8"><label class="form-label">KYS Adı</label><input required name="name" class="form-control" value="{{old('name',$system->name)}}"></div>
  <div class="col-12"><label class="form-label">Kapsam</label><textarea name="scope" class="form-control" rows="4">{{old('scope',$system->scope)}}</textarea></div>
  <div class="col-md-6"><label class="form-label">Logo (PNG / JPG / WEBP; max. 2 MB)</label><input name="logo" type="file" accept=".png,.jpg,.jpeg,.webp" class="form-control"></div>
  <div class="col-12"><label class="form-label">Uygulanacak standartlar</label><div class="d-flex gap-3 flex-wrap">@forelse($standards as $std)<label class="form-check"><input type="checkbox" class="form-check-input" name="standard_ids[]" value="{{$std->id}}" @checked(in_array($std->id,old('standard_ids',$selected)))><span class="form-check-label">{{$std->code}}:{{$std->edition}}</span></label>@empty<p class="text-muted">Standart eklemek için önce Standartlar ekranını açın.</p>@endforelse</div></div>
 </div></div><div class="card-footer"><button class="btn btn-primary">Kaydet</button></div></form>
@endsection
