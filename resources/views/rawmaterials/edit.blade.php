@extends('layouts.admin')

@section('title', 'Ham Madde Düzenle')

@section('content')
<div class="row">
    <div class="col-md-8 offset-md-2">
        <div class="card">
            <div class="card-header bg-warning text-white">
                <h5 class="mb-0">Ham Maddeyi Düzenle</h5>
            </div>
            <div class="card-body">
                @if($errors->any())
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form action="{{ route('raw-materials.update', $rawMaterial->id) }}" method="POST" enctype="multipart/form-data">
                    @csrf @method('PUT')
<div class="row g-3 mb-3">
  <div class="col-md-6"><label class="form-label">Stok Kodu *</label><input class="form-control text-uppercase" name="stock_code" maxlength="80" required value="{{ old('stock_code', $rawMaterial->stock_code) }}" placeholder="RM-000001 / AMB-000001"></div>
  <div class="col-md-3"><label class="form-label">Revizyon *</label><input class="form-control" name="revision" maxlength="20" required value="{{ old('revision', $rawMaterial->revision) }}"></div>
  <div class="col-md-3"><label class="form-label">Durum *</label><select class="form-select" name="is_active"><option value="1" {{ old('is_active', $rawMaterial->is_active ?? 1) == 1 ? 'selected' : '' }}>Aktif</option><option value="0" {{ old('is_active', $rawMaterial->is_active ?? 1) == 0 ? 'selected' : '' }}>Pasif</option></select></div>
</div>
<div class="mb-3"><label class="form-label">Açıklama</label><textarea class="form-control" name="description" rows="2">{{ old('description', $rawMaterial->description) }}</textarea></div>
<div class="mb-3"><label class="form-label">Yoğunluk (kg/L)</label><input type="number" min="0.000001" max="5" step="0.000001" name="density_kg_l" class="form-control" value="{{ old('density_kg_l', $rawMaterial->density_kg_l) }}"><small class="text-muted">Litre/kg dönüşümünde kullanılacak; boş bırakılabilir.</small></div>


                    <div class="form-group">
                        <label for="name">Ad</label>
                        <input type="text" name="name" id="name" class="form-control"
                               value="{{ old('name', $rawMaterial->name) }}" required>
                    </div>

                    <div class="form-group">
                        <label for="unit">Birim</label>
                        <input type="text" name="unit" id="unit" class="form-control"
                               value="{{ old('unit', $rawMaterial->unit) }}">
                    </div>

                    <div class="form-group">
                        <label for="stock_kg">Stok (kg)</label>
                        <input type="number" step="0.01" name="stock_kg" id="stock_kg" class="form-control"
                               value="{{ old('stock_kg', $rawMaterial->stock_kg) }}">
                    </div>

                    <hr>
                    <h5>Fiyat Bilgileri</h5>

                    <div class="form-group">
                        <label for="unit_price_tl">Fiyat (TL)</label>
                        <input type="number" step="0.01" name="unit_price_tl" id="unit_price_tl" class="form-control"
                               value="{{ old('unit_price_tl', $rawMaterial->unit_price_tl) }}">
                    </div>

                    <div class="form-group">
                        <label for="unit_price_usd">Fiyat (USD)</label>
                        <input type="number" step="0.01" name="unit_price_usd" id="unit_price_usd" class="form-control"
                               value="{{ old('unit_price_usd', $rawMaterial->unit_price_usd) }}">
                    </div>

                    <div class="form-group">
                        <label for="unit_price_eur">Fiyat (EUR)</label>
                        <input type="number" step="0.01" name="unit_price_eur" id="unit_price_eur" class="form-control"
                               value="{{ old('unit_price_eur', $rawMaterial->unit_price_eur) }}">
                    </div>

                    <div class="form-group">
                        <label for="currency">Aktif Para Birimi</label>
                        <select name="currency" id="currency" class="form-control">
                            <option value="TL" {{ old('currency', $rawMaterial->currency) == 'TL' ? 'selected' : '' }}>TL</option>
                            <option value="USD" {{ old('currency', $rawMaterial->currency) == 'USD' ? 'selected' : '' }}>USD</option>
                            <option value="EUR" {{ old('currency', $rawMaterial->currency) == 'EUR' ? 'selected' : '' }}>EUR</option>
                        </select>
                    </div>

                    <hr>
                    <h5>Yarı Mamul Bilgileri</h5>

                    <div class="form-group">
                        <label for="semi_doc">Katkı Dokümanı (PDF)</label>
                        @if($rawMaterial->semi_doc)
                            <p>Mevcut: <a href="{{ asset('storage/'.$rawMaterial->semi_doc) }}" target="_blank" class="btn btn-sm btn-info">PDF Görüntüle</a></p>
                        @endif
                        <input type="file" name="semi_doc" id="semi_doc" class="form-control" accept="application/pdf">
                    </div>

                    <div class="form-group">
                        <label for="usage_rate">Kullanım Oranı (%)</label>
                        <input type="number" step="0.01" name="usage_rate" id="usage_rate" class="form-control"
                               value="{{ old('usage_rate', $rawMaterial->usage_rate) }}">
                    </div>

                    <div class="form-group">
                        <label for="performance_level">Performans Seviyesi</label>
                        <textarea name="performance_level" id="performance_level" class="form-control">{{ old('performance_level', $rawMaterial->performance_level) }}</textarea>
                    </div>

                    <div class="form-group">
                        <label for="competitor_product">Rakip Ürün</label>
                        <input type="text" name="competitor_product" id="competitor_product" class="form-control"
                               value="{{ old('competitor_product', $rawMaterial->competitor_product) }}">
                    </div>

                    <div class="d-flex justify-content-between">
                        <a href="{{ route('raw-materials.index') }}" class="btn btn-secondary">Geri</a>
                        <button type="submit" class="btn btn-primary">Güncelle</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
