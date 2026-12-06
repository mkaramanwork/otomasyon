@extends('layouts.admin')
@section('title', $card->exists ? 'Stok Kartını Düzenle' : 'Yeni Stok Kartı')
@section('content')
<div class="container-fluid py-3" style="max-width:1100px">
  <div class="d-flex justify-content-between align-items-center mb-3"><h4>{{ $card->exists ? 'Stok Kartını Düzenle' : 'Yeni Stok Kartı' }}</h4><a href="{{ route('stock-cards.index') }}" class="btn btn-outline-secondary">Geri</a></div>
  @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  <form method="POST" action="{{ $card->exists ? route('stock-cards.update',$card) : route('stock-cards.store') }}">
    @csrf
    @if($card->exists) @method('PUT') @endif
    <div class="card mb-3"><div class="card-header fw-semibold">Ürün ve stok kimliği</div><div class="card-body row g-3">
      <div class="col-md-12">
        <label class="form-label" for="lookup-product">Mevcut ürün <span class="text-danger">*</span></label>
        <input id="lookup-product" type="search" class="form-control" data-lookup="product" placeholder="En az 2 karakter: ürün kodu veya adı" autocomplete="off" aria-label="Ürün arama">
        <input type="hidden" name="product_id" id="selected-product" value="{{ old('product_id', $card->product_id) }}">
        <div class="list-group mt-1" id="results-product" role="listbox"></div>
        <div class="small mt-1 text-muted">Seçili: <strong id="label-product">{{ $product ? ($product->code.' — '.$product->name) : 'Ürün seçilmedi' }}</strong></div>
        <button type="button" class="btn btn-sm btn-outline-secondary mt-1" data-clear="product">Seçimi temizle</button>
      </div>
      <div class="col-md-5"><label for="stock_code" class="form-label">Üretim stok kodu <span class="text-danger">*</span></label><input id="stock_code" class="form-control" name="stock_code" value="{{ old('stock_code',$card->stock_code) }}" maxlength="80" required autocomplete="off"><div id="code-feedback" class="form-text">Kaydetmeden önce benzersizlik kontrolü yapılır.</div></div>
      <div class="col-md-7"><label class="form-label">Stok adı <span class="text-danger">*</span></label><input name="stock_name" class="form-control" value="{{ old('stock_name',$card->stock_name) }}" maxlength="255" required></div>
      <div class="col-md-4"><label class="form-label">Ana birim <span class="text-danger">*</span></label><select name="base_unit" class="form-select" id="base_unit" required>@foreach(['L'=>'Litre (L)','KG'=>'Kilogram (kg)','ADET'=>'Adet'] as $value=>$label)<option value="{{ $value }}" @selected(old('base_unit',$card->base_unit ?: 'L')===$value)>{{ $label }}</option>@endforeach</select></div>
      <div class="col-md-4"><label class="form-label">Yoğunluk (kg/L)</label><input id="density" name="density_kg_l" class="form-control" type="number" min="0.000001" step="0.000001" value="{{ old('density_kg_l',$card->density_kg_l) }}"><small class="text-muted">L ↔ kg dönüşümü için gerekir.</small></div>
      <div class="col-md-4"><label class="form-label">Ambalaj hacmi (L)</label><input name="packaging_liters" class="form-control" type="number" min="0.001" step="0.001" value="{{ old('packaging_liters',$card->packaging_liters) }}" placeholder="Ör. 5"></div>
      <div class="col-md-6"><label class="form-label">GTİP no</label><input name="gtip" class="form-control" value="{{ old('gtip',$card->gtip) }}" maxlength="32"></div>
      <div class="col-md-3"><label class="form-label">Para birimi</label><select name="currency" class="form-select">@foreach(['TRY'=>'₺ TRY','USD'=>'$ USD','EUR'=>'€ EUR','GBP'=>'£ GBP'] as $value=>$label)<option value="{{ $value }}" @selected(old('currency',$card->currency ?: 'TRY')===$value)>{{ $label }}</option>@endforeach</select></div>
      <div class="col-md-3"><label class="form-label">Birim fiyat</label><input name="unit_price" class="form-control" type="number" min="0" step="0.0001" value="{{ old('unit_price',$card->unit_price ?? 0) }}" required></div>
      <div class="col-md-12"><label class="form-label">Açıklama</label><textarea name="description" rows="2" class="form-control">{{ old('description',$card->description) }}</textarea></div>
      <div class="col-md-12"><label><input type="checkbox" name="is_active" value="1" @checked((bool)old('is_active',$card->exists ? $card->is_active : true))> Aktif stok kartı</label></div>
    </div></div>
    <div class="card mb-3">
      <div class="card-header fw-semibold">Reçete bağlantıları — sunucu tarafında arama</div>
      <div class="card-body row g-3">
        <div class="col-md-6">
          <label for="lookup-chemical" class="form-label">Kimyasal reçete</label>
          <input type="search" id="lookup-chemical" data-lookup="chemical" class="form-control" autocomplete="off" placeholder="Kod veya reçete adı (en az 2 karakter)">
          <input type="hidden" name="chemical_formula_id" id="selected-chemical" value="{{ old('chemical_formula_id', $card->chemical_formula_id) }}">
          <div class="list-group mt-1" id="results-chemical" role="listbox"></div>
          <div class="small mt-1 text-muted">Seçili: <strong id="label-chemical">{{ $chemical ? (($chemical->recipe_code ?: '#'.$chemical->id).' — '.$chemical->name.' (Rev. '.$chemical->revision.')') : 'Bağlanmadı' }}</strong></div>
          <div class="mt-1"><button type="button" class="btn btn-sm btn-outline-secondary" data-clear="chemical">Temizle</button> <button type="button" class="btn btn-sm btn-outline-primary" data-preview="chemical">Reçeteyi önizle</button></div>
        </div>
        <div class="col-md-6">
          <label for="lookup-physical" class="form-label">Fiziksel reçete</label>
          <input type="search" id="lookup-physical" data-lookup="physical" class="form-control" autocomplete="off" placeholder="Kod veya reçete adı (en az 2 karakter)">
          <input type="hidden" name="physical_formula_id" id="selected-physical" value="{{ old('physical_formula_id', $card->physical_formula_id) }}">
          <div class="list-group mt-1" id="results-physical" role="listbox"></div>
          <div class="small mt-1 text-muted">Seçili: <strong id="label-physical">{{ $physical ? (($physical->recipe_code ?: '#'.$physical->id).' — '.($physical->formula_name ?: ($physical->product_name ?: 'Fiziksel reçete')).' (Rev. '.$physical->revision.')') : 'Bağlanmadı' }}</strong></div>
          <div class="mt-1"><button type="button" class="btn btn-sm btn-outline-secondary" data-clear="physical">Temizle</button> <button type="button" class="btn btn-sm btn-outline-primary" data-preview="physical">Reçeteyi önizle</button></div>
        </div>
        <div class="col-12"><small class="text-muted">Yalnızca aktif reçeteler arama sonuçlarında gösterilir. Kimyasal reçete başka ürüne bağlıysa kayıt sırasında engellenir. Önizleme stok kartını kaydetmez.</small></div>
      </div>
    </div>
    <div class="card mb-3"><div class="card-header fw-semibold">Litre / kg hesaplama önizlemesi (kayıt oluşturmaz)</div><div class="card-body row g-3 align-items-end"><div class="col-md-4"><label class="form-label">Miktar</label><input id="conversion_amount" type="number" min="0" step="0.001" value="1000" class="form-control"></div><div class="col-md-3"><label class="form-label">Girilen birim</label><select id="conversion_unit" class="form-select"><option value="L">Litre</option><option value="KG">Kilogram</option></select></div><div class="col-md-5"><strong id="conversion_result">Yoğunluk girildiğinde hesaplanır</strong></div></div></div>
    <div class="d-flex gap-2 justify-content-end mb-4"><a class="btn btn-secondary" href="{{ route('stock-cards.index') }}">İptal</a><button id="save-button" class="btn btn-success" type="submit">{{ $card->exists ? 'Değişiklikleri Kaydet' : 'Stok Kartını Kaydet' }}</button></div>
  </form>
</div>

<dialog id="recipe-preview-dialog" style="width:min(900px,95vw);max-height:85vh;border:0;border-radius:12px;padding:0;box-shadow:0 18px 70px #0005;">
  <div style="padding:18px 22px;border-bottom:1px solid #ddd;display:flex;align-items:center;justify-content:space-between;gap:12px">
    <h5 id="preview-title" class="mb-0">Reçete önizlemesi</h5>
    <button type="button" id="preview-close" class="btn btn-outline-secondary btn-sm">Kapat</button>
  </div>
  <div style="padding:20px;overflow:auto;max-height:67vh">
    <div id="preview-meta" class="mb-3"></div>
    <div id="preview-error" class="text-danger mb-2" role="alert"></div>
    <table class="table table-sm table-bordered table-striped"><thead><tr><th>Stok kodu</th><th>Malzeme</th><th>Miktar</th><th>Birim</th></tr></thead><tbody id="preview-rows"></tbody></table>
  </div>
</dialog>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const code = document.getElementById('stock_code');
  const feedback = document.getElementById('code-feedback');
  const save = document.getElementById('save-button');
  const density = document.getElementById('density');
  const amount = document.getElementById('conversion_amount');
  const unit = document.getElementById('conversion_unit');
  const result = document.getElementById('conversion_result');
  const checkBase = @json(route('stock-cards.check'));
  const ignoredId = @json($card->id);
  let requestId = 0;
  code.addEventListener('blur', async () => {
    const current = ++requestId;
    if (!code.value.trim()) return;
    const params = new URLSearchParams({code: code.value.trim()});
    if (ignoredId) params.set('ignore_id', ignoredId);
    feedback.textContent = 'Kod kontrol ediliyor...';
    try {
      const response = await fetch(checkBase + '?' + params.toString(), {credentials: 'same-origin', headers: {'Accept':'application/json'}});
      if (!response.ok) throw new Error('Kontrol hizmeti yanıt vermedi');
      const data = await response.json();
      if (current !== requestId) return;
      feedback.textContent = data.available ? '✓ Bu stok kodu kullanılabilir.' : '✕ Kod kayıtlı: ' + data.existing.stock_name;
      feedback.className = data.available ? 'form-text text-success' : 'form-text text-danger';
      save.disabled = !data.available;
    } catch(e) { if (current === requestId) { feedback.textContent = 'Anlık kontrol yapılamadı; kayıt sırasında tekrar doğrulanacak.'; save.disabled = false; } }
  });
  code.addEventListener('input', () => {++requestId; save.disabled = false; feedback.textContent = 'Kod kaydedilirken benzersizlik kontrolünden geçecek.'; feedback.className = 'form-text';});

  const lookupUrl = @json(route('stock-cards.lookup'));
  const previewUrl = @json(route('stock-cards.preview'));
  // Kullanıcının yazdığı metin sunucuda sorgulanır; sayfa açılırken tüm reçeteler yüklenmez.
  document.querySelectorAll('input[data-lookup]').forEach(input => {
    const kind = input.dataset.lookup;
    const hidden = document.getElementById('selected-'+kind);
    const label = document.getElementById('label-'+kind);
    const list = document.getElementById('results-'+kind);
    let timer, activeController, generation = 0;
    input.addEventListener('input', () => {
      clearTimeout(timer);
      if(activeController) activeController.abort();
      const serial = ++generation;
      const q = input.value.trim();
      list.replaceChildren();
      if(q.length < 2) return;
      const info = document.createElement('div');
      info.className='list-group-item text-muted small'; info.textContent='Aranıyor...'; list.appendChild(info);
      timer = setTimeout(async () => {
        activeController = new AbortController();
        try {
          const url = new URL(lookupUrl, window.location.href);
          url.searchParams.set('kind',kind);url.searchParams.set('q',q);
          const response = await fetch(url, {headers:{'Accept':'application/json'}, credentials:'same-origin',signal:activeController.signal});
          if(!response.ok) throw new Error('Arama hizmeti yanıt vermedi ('+response.status+')');
          const payload = await response.json();
          if(serial !== generation) return;
          list.replaceChildren();
          if (!payload.items.length) {
            const empty=document.createElement('div');empty.className='list-group-item text-muted small';empty.textContent='Eşleşme bulunamadı.';list.appendChild(empty);
          }
          payload.items.forEach(item=>{
            const btn=document.createElement('button');btn.type='button';btn.className='list-group-item list-group-item-action text-start';
            btn.textContent=item.text;
            btn.addEventListener('click',()=>{hidden.value=item.id;label.textContent=item.text;input.value='';list.replaceChildren();});
            list.appendChild(btn);
          });
          const hint=document.createElement('div');hint.className='small text-muted px-2 py-1';hint.textContent=payload.hint||'';list.appendChild(hint);
        } catch(e) {
          if(e.name==='AbortError' || serial!==generation)return;
          list.replaceChildren();const error=document.createElement('div');error.className='list-group-item text-danger small';error.textContent='Arama başarısız: '+e.message;list.appendChild(error);
        }
      },300);
    });
  });
  document.querySelectorAll('[data-clear]').forEach(button=>button.addEventListener('click',()=>{
    const kind=button.dataset.clear;
    document.getElementById('selected-'+kind).value='';
    document.getElementById('label-'+kind).textContent=kind==='product'?'Ürün seçilmedi':'Bağlanmadı';
    document.getElementById('lookup-'+kind).value='';
    document.getElementById('results-'+kind).replaceChildren();
  }));
  const dialog=document.getElementById('recipe-preview-dialog');
  document.getElementById('preview-close').addEventListener('click',()=>dialog.close());
  dialog.addEventListener('click', e=>{if(e.target===dialog)dialog.close();});
  document.querySelectorAll('[data-preview]').forEach(button=>button.addEventListener('click',async()=>{
    const kind=button.dataset.preview;
    const id=document.getElementById('selected-'+kind).value;
    const title=document.getElementById('preview-title');
    const meta=document.getElementById('preview-meta');
    const rows=document.getElementById('preview-rows');
    const error=document.getElementById('preview-error');
    meta.replaceChildren();rows.replaceChildren();error.textContent='';
    title.textContent=kind==='chemical'?'Kimyasal reçete önizlemesi':'Fiziksel reçete önizlemesi';
    if(!dialog.open)dialog.showModal();
    if(!id){error.textContent='Önizlemek için önce bir reçete seçin.';return;}
    meta.textContent='Reçete yükleniyor...';
    try {
      const url=new URL(previewUrl,window.location.href);url.searchParams.set('kind',kind);url.searchParams.set('id',id);
      const response=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'}});
      if(!response.ok)throw new Error('Reçete getirilemedi ('+response.status+')');
      const data=await response.json();
      meta.textContent=data.code+' — '+data.name+' | Revizyon: '+data.revision+' | '+(data.active?'Aktif':'Pasif')+(data.description?' | '+data.description:'');
      data.items.forEach(item=>{
        const tr=document.createElement('tr');
        [item.code,item.name,item.quantity,item.unit].forEach(value=>{const td=document.createElement('td');td.textContent=String(value??'');tr.appendChild(td);});
        rows.appendChild(tr);
      });
      if(data.truncated)error.textContent='Önizleme ilk 500 malzemeyle sınırlandırıldı.';
      if(!data.items.length)error.textContent='Bu reçetede henüz malzeme yok.';
    } catch(e) {meta.textContent='';error.textContent=e.message;}
  }));

  function convert() {
    const d = Number(density.value), a = Number(amount.value);
    if (!(d > 0) || !Number.isFinite(a) || a < 0) {result.textContent = 'L ↔ kg dönüşümü için geçerli yoğunluk giriniz.'; return;}
    const other = unit.value === 'L' ? a*d : a/d;
    result.textContent = a.toLocaleString('tr-TR')+' '+unit.value+' = '+other.toLocaleString('tr-TR',{maximumFractionDigits:3})+' '+(unit.value === 'L' ? 'kg' : 'L');
  }
  [density,amount,unit].forEach(el=>el.addEventListener('input',convert)); convert();
});
</script>
@endsection
