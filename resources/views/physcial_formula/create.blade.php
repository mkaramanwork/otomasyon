@extends('layouts.admin')
@section('title','Yeni Fiziksel Reçete')
@section('content')
<div class="container-fluid">
 <h4 class="mb-3">Yeni Fiziksel Reçete</h4>
 @if($errors->any())
  <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
 @endif
 <form method="POST" action="{{ route('physcial_formula.store') }}" id="physicalRecipeForm">
  @csrf
  <div class="card mb-3"><div class="card-body">
   <div class="row">
    <div class="col-md-6 form-group"><label>Reçete Kodu *</label>
     <input type="text" name="recipe_code" class="form-control" maxlength="80" required value="{{ old('recipe_code') }}" placeholder="FIZ-0001">
    </div>
    <div class="col-md-6 form-group"><label>Formülasyon Adı *</label>
     <input type="text" name="formula_name" class="form-control" maxlength="255" required value="{{ old('formula_name') }}" placeholder="5 L Ambalaj Reçetesi">
    </div>
    <div class="col-md-3 form-group"><label>Revizyon *</label><input name="revision" class="form-control" required value="{{ old('revision','00') }}"></div>
    <div class="col-md-3 form-group"><label>Durum</label>
     <select name="is_active" class="form-control"><option value="1" @selected((string)old('is_active','1')==='1')>Aktif</option><option value="0" @selected((string)old('is_active')==='0')>Pasif</option></select>
    </div>
    <div class="col-md-12 form-group"><label>Açıklama</label><textarea name="description" rows="2" class="form-control">{{ old('description') }}</textarea></div>
   </div>
  </div></div>
  <div class="card"><div class="card-header d-flex justify-content-between align-items-center">
   <strong>1 Ürün İçin Fiziksel Malzemeler</strong>
   <button type="button" class="btn btn-sm btn-primary" id="addPhysicalMaterial">+ Malzeme Ekle</button>
  </div><div class="card-body">
   <div class="table-responsive"><table class="table table-bordered" id="physicalMaterialsTable">
    <thead><tr><th>Fiziksel Malzeme / Stok Kodu</th><th style="width:180px">1 Ürün İçin Miktar</th><th style="width:95px">İşlem</th></tr></thead>
    <tbody id="physicalMaterialRows"></tbody>
   </table></div>
   <div class="text-muted small">Baz miktar: 1 bitmiş ürün. Örneğin 1 bidon + 1 kapak + 1 etiket + 0,25 koli. Miktarların toplamı 1 olmak zorunda değildir.</div>
   <p class="mt-2 mb-0"><strong>Malzeme satırı:</strong> <span id="rowCount">0</span></p>
  </div><div class="card-footer text-right">
   <a class="btn btn-secondary" href="{{ route('physcial_formula.index') }}">Geri</a>
   <button class="btn btn-success" type="submit">Reçeteyi ve Malzemeleri Kaydet</button>
  </div></div>
 </form>
</div>
<template id="physicalMaterialTemplate">
 <tr class="physical-material-row">
  <td><select class="form-control material-select" required>
   <option value="">Stok kodu - malzeme seçiniz</option>
   @foreach($parameters as $param)
    <option value="{{ $param->id }}">{{ $param->stock_code }} - {{ $param->name }} ({{ $param->group }}, {{ $param->unit ?? 'adet' }})</option>
   @endforeach
  </select></td>
  <td><input type="number" class="form-control material-qty" required min="0.000001" step="any" value="1"></td>
  <td><button type="button" class="btn btn-sm btn-outline-danger remove-material">Sil</button></td>
 </tr>
</template>
<script>
(function(){
 const form=document.getElementById('physicalRecipeForm');
 const tbody=document.getElementById('physicalMaterialRows');
 const template=document.getElementById('physicalMaterialTemplate');
 const initial=@json(old('materials', [['physical_parameter_id'=>'','quantity'=>1]]));
 function reindex(){
  tbody.querySelectorAll('tr').forEach((tr,i)=>{
   tr.querySelector('.material-select').name=`materials[${i}][physical_parameter_id]`;
   tr.querySelector('.material-qty').name=`materials[${i}][quantity]`;
  });
  document.getElementById('rowCount').textContent=tbody.querySelectorAll('tr').length;
 }
 function addRow(id='',quantity=1){
  const row=template.content.firstElementChild.cloneNode(true);
  row.querySelector('.material-select').value=String(id??'');
  row.querySelector('.material-qty').value=quantity;
  tbody.appendChild(row);reindex();
 }
 document.getElementById('addPhysicalMaterial').addEventListener('click',()=>addRow());
 tbody.addEventListener('click',e=>{
  if(e.target.closest('.remove-material')){
   e.target.closest('tr').remove();reindex();
  }
 });
 form.addEventListener('submit',e=>{
  const selects=[...tbody.querySelectorAll('.material-select')];
  const ids=selects.map(s=>s.value);
  if(!ids.length){e.preventDefault();alert('En az bir fiziksel malzeme ekleyin.');return;}
  if(ids.some(id=>!id)){e.preventDefault();alert('Tüm malzemeleri seçin.');return;}
  if(new Set(ids).size!==ids.length){e.preventDefault();alert('Aynı malzeme iki kez eklenemez.');return;}
  if([...tbody.querySelectorAll('.material-qty')].some(q=>!(Number(q.value)>0))){
   e.preventDefault();alert('Malzeme miktarları sıfırdan büyük olmalı.');
  }
 });
 if(Array.isArray(initial)&&initial.length){initial.forEach(m=>addRow(m.physical_parameter_id,m.quantity));}
 else addRow();
})();
</script>
@endsection
