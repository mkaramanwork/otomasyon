@extends('layouts.admin')
@section('title', 'Parametre Düzenle')

@section('content')
<div class="container">
  @if($errors->any())
    <div class="alert alert-danger" role="alert">
      <strong>İşlem tamamlanamadı:</strong>
      <ul class="mb-0">
        @foreach($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </div>
  @endif
  <h4 class="mb-4">Parametreyi Düzenle</h4>

  <form method="POST" action="{{ route('physical_parameter.update', $physicalParameter->id) }}">
    @csrf
    @csrf
<div class="row g-3 mb-3">
  <div class="col-md-6"><label class="form-label">Stok Kodu *</label><input class="form-control text-uppercase" name="stock_code" maxlength="80" required value="{{ old('stock_code', $physicalParameter->stock_code) }}" placeholder="RM-000001 / AMB-000001"></div>
  <div class="col-md-3"><label class="form-label">Revizyon *</label><input class="form-control" name="revision" maxlength="20" required value="{{ old('revision', $physicalParameter->revision) }}"></div>
  <div class="col-md-3"><label class="form-label">Durum *</label><select class="form-select" name="is_active"><option value="1" {{ old('is_active', $physicalParameter->is_active ?? 1) == 1 ? 'selected' : '' }}>Aktif</option><option value="0" {{ old('is_active', $physicalParameter->is_active ?? 1) == 0 ? 'selected' : '' }}>Pasif</option></select></div>
</div>
<div class="mb-3"><label class="form-label">Ölçü birimi *</label><select name="unit" class="form-select" required><option value="adet" {{ old('unit', $physicalParameter->unit ?? 'adet') == 'adet' ? 'selected' : '' }}>adet</option><option value="kg" {{ old('unit', $physicalParameter->unit ?? 'adet') == 'kg' ? 'selected' : '' }}>kg</option><option value="L" {{ old('unit', $physicalParameter->unit ?? 'adet') == 'L' ? 'selected' : '' }}>L</option><option value="m2" {{ old('unit', $physicalParameter->unit ?? 'adet') == 'm2' ? 'selected' : '' }}>m2</option></select></div>
    @method('PUT')

    <div class="mb-3">
      <label for="name" class="form-label">Parametre Adı</label>
      <input type="text" name="name" id="name" class="form-control" value="{{ old('name', $physicalParameter->name) }}" required>
    </div>

    <div class="mb-3">
      <label for="group" class="form-label">Grup</label>
      <select name="group" id="group" class="form-select" required>
        <option value="" disabled>Grup seçiniz...</option>
        @foreach(['Bidon','Koli','Kapak','Etiket','Palet','Streç','Varil','IBC','Köşebent','İşçilik','Ara Karton'] as $group)
          <option value="{{ $group }}" @if(old('group', $physicalParameter->group) === $group) selected @endif>{{ $group }}</option>
        @endforeach
      </select>
    </div>

    <div class="mb-3">
      <label for="description" class="form-label">Açıklama</label>
      <textarea name="description" id="description" class="form-control" rows="3">{{ old('description', $physicalParameter->description) }}</textarea>
    </div>

    <button type="submit" class="btn btn-success">Güncelle</button>
    <a href="{{ route('physical_parameter.index') }}" class="btn btn-secondary">Geri</a>
  </form>
</div>
@endsection