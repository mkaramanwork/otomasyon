@extends('layouts.admin')
@section('title','Fiziksel Reçete Düzenle')
@section('content')
<div class="container"><h4>Fiziksel Reçete Düzenle</h4>
@if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('physcial_formula.update',['physcial_formula'=>$physcial_formula->id]) }}">@csrf @method('PUT')
<div class="form-group"><label>Fiziksel Reçete Kodu *</label><input name="recipe_code" class="form-control" required value="{{ old('recipe_code',$physcial_formula->recipe_code) }}"></div>
<div class="form-group"><label>Formülasyon Adı *</label><input name="formula_name" class="form-control" maxlength="255" required value="{{ old('formula_name',$physcial_formula->formula_name ?: $physcial_formula->product_name) }}"></div>
<div class="row"><div class="col-md-6 form-group"><label>Revizyon</label><input name="revision" class="form-control" required value="{{ old('revision',$physcial_formula->revision ?? '00') }}"></div><div class="col-md-6 form-group"><label>Durum</label><select name="is_active" class="form-control"><option value="1" {{ (string)old('is_active',(int)$physcial_formula->is_active)==='1'?'selected':'' }}>Aktif</option><option value="0" {{ (string)old('is_active',(int)$physcial_formula->is_active)==='0'?'selected':'' }}>Pasif</option></select></div></div>
<div class="form-group"><label>Birim</label><input name="unit" class="form-control" value="{{ old('unit',$physcial_formula->unit) }}"></div>
<div class="form-group"><label>Açıklama</label><textarea name="description" class="form-control">{{ old('description',$physcial_formula->description) }}</textarea></div>
<button class="btn btn-success">Güncelle</button> <a class="btn btn-secondary" href="{{ route('physcial_formula.index') }}">Geri</a>
</form></div>
@endsection
