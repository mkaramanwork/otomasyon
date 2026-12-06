@extends('layouts.admin')
@section('content')
<div class="container py-3">@php($inventory = new \App\Models\Inventory())
  <h4>Yeni Envanter Kaydı</h4>
  @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  <form action="{{ route('inventories.store') }}" method="POST" class="card card-body">@csrf 
    <div class="row g-3">
  <div class="col-md-4"><label class="form-label">Ürün kodu *</label><input name="product_code" class="form-control" maxlength="255" value="{{ old('product_code', $inventory->product_code ?? '') }}" required></div>
  <div class="col-md-8"><label class="form-label">Ürün adı *</label><input name="product_name" class="form-control" maxlength="255" value="{{ old('product_name', $inventory->product_name ?? '') }}" required></div>
  <div class="col-md-6"><label class="form-label">Malzeme türü *</label><select name="type" class="form-select" required>@foreach(['Kimyasal','CRM','Cihaz','Sarf Malzeme','Diğer'] as $type)<option value="{{ $type }}" @selected(old('type', $inventory->type ?? 'Kimyasal')===$type)>{{ $type }}</option>@endforeach</select></div>
  <div class="col-md-6"><label class="form-label">Diğer tür açıklaması</label><input name="type_other" class="form-control" value="{{ old('type_other', $inventory->type_other ?? '') }}"></div>
  <div class="col-12"><label class="form-label">Açıklama</label><textarea name="description" class="form-control" rows="3">{{ old('description', $inventory->description ?? '') }}</textarea></div>
  <div class="col-md-4"><label class="form-label">Stok birimi</label><select name="stock_unit" class="form-select"><option value="">Belirtilmedi</option>@foreach(['kg','L','adet','g','mL','m','kutu','paket','set'] as $unit)<option value="{{ $unit }}" @selected(old('stock_unit', $inventory->stock_unit ?? '')===$unit)>{{ $unit }}</option>@endforeach</select></div>
  <div class="col-md-4"><label class="form-label">Planlama miktarı</label><input name="planning_stock_quantity" type="number" min="0" step="0.001" class="form-control" value="{{ old('planning_stock_quantity', $inventory->planning_stock_quantity ?? '') }}"></div>
  <div class="col-md-4"><label class="form-label">Kritik alt limit</label><input name="minimum_stock_quantity" type="number" min="0" step="0.001" class="form-control" value="{{ old('minimum_stock_quantity', $inventory->minimum_stock_quantity ?? '') }}"></div>
  <div class="col-12"><div class="alert alert-light border mb-0">Bu miktarlar <strong>stok planlaması için manuel alanlardır</strong>. Fiziksel depo/kalite stok kayıtlarına otomatik bağlanmaz. Teknik şartname bağlantısı Envanter Detayı &gt; QDMS bölümünden yönetilir.</div></div>
</div>
    <div class="mt-3"><button class="btn btn-primary">Kaydet</button> <a class="btn btn-outline-secondary" href="{{ route('inventories.index') }}">Vazgeç</a></div>
  </form>
</div>
@endsection
