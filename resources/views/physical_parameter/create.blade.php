@extends('layouts.admin')
@section('title', 'Yeni Fiziksel Parametre')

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
  <h4 class="mb-4">Yeni Fiziksel Parametre Ekle</h4>

  <form method="POST" action="{{ route('physical_parameter.store') }}">
    @csrf
<div class="row g-3 mb-3">
  <div class="col-md-6"><label class="form-label">Stok Kodu *</label><input class="form-control text-uppercase" name="stock_code" maxlength="80" required value="{{ old('stock_code', '') }}" placeholder="RM-000001 / AMB-000001"></div>
  <div class="col-md-3"><label class="form-label">Revizyon *</label><input class="form-control" name="revision" maxlength="20" required value="{{ old('revision', '00') }}"></div>
  <div class="col-md-3"><label class="form-label">Durum *</label><select class="form-select" name="is_active"><option value="1" {{ old('is_active', 1) == 1 ? 'selected' : '' }}>Aktif</option><option value="0" {{ old('is_active', 1) == 0 ? 'selected' : '' }}>Pasif</option></select></div>
</div>
<div class="mb-3"><label class="form-label">Ölçü birimi *</label><select name="unit" class="form-select" required><option value="adet" {{ old('unit', 'adet') == 'adet' ? 'selected' : '' }}>adet</option><option value="kg" {{ old('unit', 'adet') == 'kg' ? 'selected' : '' }}>kg</option><option value="L" {{ old('unit', 'adet') == 'L' ? 'selected' : '' }}>L</option><option value="m2" {{ old('unit', 'adet') == 'm2' ? 'selected' : '' }}>m2</option></select></div>

    <div class="mb-3">
      <label for="name" class="form-label">Parametre Adı</label>
      <input type="text" name="name" id="name" class="form-control" value="{{ old('name') }}" required>
    </div>

    <div class="mb-3">
      <label for="group" class="form-label">Grup</label>
      <select name="group" id="group" class="form-select" required>
        <option value="" disabled {{ old('group') ? '' : 'selected' }}>Grup seçiniz...</option>
        <option value="Bidon" {{ old('group') === 'Bidon' ? 'selected' : '' }}>Bidon</option>
        <option value="Koli" {{ old('group') === 'Koli' ? 'selected' : '' }}>Koli</option>
        <option value="Kapak" {{ old('group') === 'Kapak' ? 'selected' : '' }}>Kapak</option>
        <option value="Etiket" {{ old('group') === 'Etiket' ? 'selected' : '' }}>Etiket</option>
        <option value="Palet" {{ old('group') === 'Palet' ? 'selected' : '' }}>Palet</option>
        <option value="Streç" {{ old('group') === 'Streç' ? 'selected' : '' }}>Streç</option>
        <option value="Varil" {{ old('group') === 'Varil' ? 'selected' : '' }}>Varil</option>
        <option value="IBC" {{ old('group') === 'IBC' ? 'selected' : '' }}>IBC</option>
        <option value="Köşebent" {{ old('group') === 'Köşebent' ? 'selected' : '' }}>Köşebent</option>
        <option value="İşçilik" {{ old('group') === 'İşçilik' ? 'selected' : '' }}>İşçilik</option>
        <option value="Ara Karton" {{ old('group') === 'Ara Karton' ? 'selected' : '' }}>Ara Karton</option>
      </select>
    </div>

    <div class="mb-3">
      <label for="description" class="form-label">Açıklama</label>
      <textarea name="description" id="description" class="form-control" rows="3">{{ old('description') }}</textarea>
    </div>

    <button type="submit" class="btn btn-success">Kaydet</button>
    <a href="{{ route('physical_parameter.index') }}" class="btn btn-secondary">Geri</a>
  </form>
</div>
@endsection