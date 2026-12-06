@extends('layouts.admin')
@section('title', 'Kalite Kontrol ve Stok Girişi')
@section('content')
<div class="container mt-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h4>Kalite Kontrol / Stok Girişi</h4>
    <a href="{{ route('quality-checks.index') }}" class="btn btn-outline-secondary">Listeye Dön</a>
  </div>
  @if($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
  @endif
  <form action="{{ route('quality-checks.store') }}" method="POST" class="card p-4 shadow-sm">
    @csrf
    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label" for="material_kind">Malzeme Türü</label>
        <select class="form-select" name="material_kind" id="material_kind">
          <option value="raw" @selected(old('material_kind','raw')==='raw')>Kimyasal Ham Madde</option>
          <option value="physical" @selected(old('material_kind')==='physical')>Fiziksel Malzeme</option>
        </select>
      </div>
      <div class="col-md-8" id="raw_selection">
        <label class="form-label" for="raw_material_id">Ham Madde (Stok Kodu / Ad)</label>
        <select name="raw_material_id" id="raw_material_id" class="form-select js-material-select" data-kind="raw">
          <option value="">Stok kodu veya ad ile arayın...</option>
        </select>
      </div>
      <div class="col-md-8 d-none" id="physical_selection">
        <label class="form-label" for="physical_parameter_id">Fiziksel Malzeme (Stok Kodu / Ad)</label>
        <select name="physical_parameter_id" id="physical_parameter_id" class="form-select js-material-select" data-kind="physical" disabled>
          <option value="">Stok kodu veya ad ile arayın...</option>
        </select>
      </div>
      <div class="col-md-4" id="raw_category">
        <label class="form-label">Kategori</label>
        <select name="kategori" id="kategori" class="form-select">
          @foreach(['katık'=>'Katık','baz yağ'=>'Baz Yağ','meg'=>'MEG'] as $val=>$label)
            <option value="{{ $val }}" @selected(old('kategori')===$val)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label">Batch No</label><input class="form-control" name="batch_number" value="{{ old('batch_number') }}">
      </div>
      <div class="col-md-4">
        <label class="form-label">İrsaliye No</label><input class="form-control" name="delivery_note_number" value="{{ old('delivery_note_number') }}">
      </div>
      <div class="col-md-4">
        <label class="form-label">Geliş Tarihi</label><input type="date" class="form-control" name="received_at" value="{{ old('received_at', date('Y-m-d')) }}" required>
      </div>
      <div class="col-md-6">
        <label class="form-label">Tedarikçi</label><input class="form-control" name="supplier_name" value="{{ old('supplier_name') }}">
      </div>
      <div class="col-md-3">
        <label class="form-label">Miktar</label><input type="number" min="0.0001" step="any" class="form-control" name="amount" value="{{ old('amount') }}" required>
      </div>
      <div class="col-md-3">
        <label class="form-label">Birim (Stok Kartından)</label><input id="unit_display" class="form-control" readonly>
        <input type="hidden" name="unit" id="unit" value="{{ old('unit') }}">
      </div>
      <div class="col-md-6">
        <label class="form-label">Kalite Durumu</label>
        <select name="status" class="form-select" required>
          <option value="bekliyor" @selected(old('status','bekliyor')==='bekliyor')>Bekliyor — stok girişi yapılmaz</option>
          <option value="onaylandı" @selected(old('status')==='onaylandı')>Onaylandı — stok girişi yapılır</option>
          <option value="reddedildi" @selected(old('status')==='reddedildi')>Reddedildi — stok girişi yapılmaz</option>
        </select>
      </div>
      <div class="col-12">
        <label class="form-label">Kontrol Notları</label><textarea name="notes" class="form-control" rows="3">{{ old('notes') }}</textarea>
      </div>
    </div>
    <div class="alert alert-info mt-3">Her kayıt kalite kontrol listesine eklenir. Yalnızca <strong>Onaylandı</strong> durumundaki girişler kullanılabilir stoğa eklenir. Bekleyen veya reddedilen kayıtlar ayrıca izlenir.</div>
    <button class="btn btn-primary" type="submit">Kaydet</button>
  </form>
</div>
{{-- AJAX aramali select: CSS ve JS bu Blade icine gomuludur. --}}
<style>
.mkwep-combo{position:relative}.mkwep-combo-native{position:absolute!important;opacity:0!important;pointer-events:none!important;width:1px!important;height:1px!important}.mkwep-combo-opener{text-align:left;min-height:38px}.mkwep-combo-panel{position:absolute;z-index:1050;top:100%;left:0;right:0;border:1px solid #ced4da;background:#fff;padding:8px;box-shadow:0 8px 18px #0002;border-radius:6px}.mkwep-combo-results{max-height:220px;overflow-y:auto;margin-top:5px}.mkwep-combo-result{display:block;width:100%;background:white;color:#212529;border:0;text-align:left;padding:8px 10px;border-bottom:1px solid #eee}.mkwep-combo-result:hover,.mkwep-combo-result:focus{background:#e9f2ff;outline:2px solid #86b7fe}.mkwep-combo-panel[hidden]{display:none}
</style>
<script>
/* MKWeP: lightweight, accessible AJAX search-select, no external dependency. */
window.mkwepSearchSelect = function(select, config){
  const wrap=document.createElement('div'); wrap.className='mkwep-combo';
  const opener=document.createElement('button'); opener.type='button'; opener.className='form-select mkwep-combo-opener'; opener.textContent='Stok kodu veya ad ile seçiniz';
  const panel=document.createElement('div'); panel.className='mkwep-combo-panel'; panel.hidden=true;
  const search=document.createElement('input'); search.type='search'; search.className='form-control'; search.placeholder='Stok kodu veya ad yazın'; search.autocomplete='off';
  const list=document.createElement('div'); list.className='mkwep-combo-results'; list.setAttribute('role','listbox');
  panel.append(search,list); wrap.append(opener,panel); select.parentNode.insertBefore(wrap,select); wrap.append(select); select.classList.add('mkwep-combo-native');
  let seq=0, timer=null;
  function close(){panel.hidden=true; opener.setAttribute('aria-expanded','false');}
  async function load(){
    const n=++seq; list.textContent='Aranıyor...';
    try {
      const u=new URL(config.endpoint,window.location.href); u.searchParams.set('kind',config.kind); u.searchParams.set('q',search.value);
      const res=await fetch(u,{headers:{Accept:'application/json'},credentials:'same-origin'});
      if(!res.ok)throw Error('HTTP '+res.status);
      const data=await res.json(); if(n!==seq)return;
      list.replaceChildren();
      if(!data.results?.length){list.textContent='Kayıt bulunamadı';return;}
      data.results.forEach(item=>{
        const btn=document.createElement('button');btn.type='button'; btn.className='mkwep-combo-result'; btn.setAttribute('role','option');btn.textContent=item.text;
        btn.addEventListener('click',()=>{
          select.replaceChildren(new Option(item.text,String(item.id),true,true)); select.options[0].dataset.unit=item.unit;
          opener.textContent=item.text;select.dispatchEvent(new Event('change',{bubbles:true}));config.onChange?.();close();
        });list.append(btn);
      });
    }catch(e){if(n===seq)list.textContent='Arama başarısız: bağlantıyı kontrol edin';}
  }
  opener.addEventListener('click',()=>{if(select.disabled)return;panel.hidden=!panel.hidden;opener.setAttribute('aria-expanded',String(!panel.hidden));if(!panel.hidden){search.focus();load();}});
  search.addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(load,250);});
  search.addEventListener('keydown',e=>{if(e.key==='Escape'){close();opener.focus();}if(e.key==='Enter'){e.preventDefault();list.querySelector('button')?.click();}});
  document.addEventListener('pointerdown',e=>{if(!wrap.contains(e.target))close();});
  select.addEventListener('change',()=>{if(select.value)opener.textContent=select.selectedOptions[0]?.textContent||'Seçiniz';else opener.textContent='Stok kodu veya ad ile seçiniz';});
};

</script>
<script>
(function(){
  const kind = document.getElementById('material_kind');
  const raw = document.getElementById('raw_material_id');
  const physical = document.getElementById('physical_parameter_id');
  const unit = document.getElementById('unit');
  const display = document.getElementById('unit_display');
  const category = document.getElementById('raw_category');
  const categorySelect = document.getElementById('kategori');
  const endpoint = @json(route('quality-checks.material-search'));

  function sync(){
    const isPhysical = kind.value === 'physical';
    document.getElementById('raw_selection').classList.toggle('d-none', isPhysical);
    document.getElementById('physical_selection').classList.toggle('d-none', !isPhysical);
    category.classList.toggle('d-none', isPhysical);
    raw.disabled = isPhysical;
    physical.disabled = !isPhysical;
    categorySelect.disabled = isPhysical;
    const selected=(isPhysical?physical:raw).selectedOptions[0];
    const u=selected?.dataset?.unit || '';
    unit.value = u;
    display.value = u || 'Malzeme seciniz';
  }

  document.querySelectorAll('.js-material-select').forEach(el => {
    window.mkwepSearchSelect(el, {endpoint, kind:el.dataset.kind, onChange:sync});
  });
  kind.addEventListener('change',sync); sync();
})();
</script>
@endsection
