<div class="mb-3"><label class="form-label">Teklif Referansı (isteğe bağlı)</label><input name="offer_reference" class="form-control" maxlength="120" value="{{ old('offer_reference',isset($request)?$request->offer_reference:'') }}" placeholder="Teklif no / referans"><small class="text-muted">Bu alan teklif modülünün veri tabanı ilişkisi doğrulanana kadar referans olarak tutulur.</small></div>
@php $rows=old('items',isset($request)?$request->items->map(fn($x)=>$x->only(['inventory_id','quantity','unit','description','supplier_id']))->toArray():[['inventory_id'=>'','quantity'=>1,'unit'=>'adet','description'=>'','supplier_id'=>'']]); @endphp
<div class="form-check mb-3"><input type="checkbox" class="form-check-input" name="gm_approval_required" value="1" id="gm" @checked(old('gm_approval_required',isset($request)?$request->gm_approval_required:false))><label class="form-check-label" for="gm">Genel Müdür onayı al (isteğe bağlı)</label></div>
<div id="purchase-items">
@foreach($rows as $i=>$row)
 <div class="card mb-2 purchase-row"><div class="card-body row g-2">
  <div class="col-md-4"><label>Malzeme</label><select class="form-control" name="items[{{ $i }}][inventory_id]" required><option value="">Seçiniz</option>@foreach($inventories as $inv)<option value="{{ $inv->id }}" @selected((string)($row['inventory_id']??'')===(string)$inv->id)>{{ $inv->product_code }} - {{ $inv->product_name }}</option>@endforeach</select></div>
  <div class="col-md-2"><label>Miktar</label><input type="number" step="0.001" min="0.001" class="form-control" name="items[{{ $i }}][quantity]" value="{{ $row['quantity']??1 }}" required></div>
  <div class="col-md-2"><label>Birim</label><select class="form-control" name="items[{{ $i }}][unit]">@foreach(['adet','kg','lt'] as $unit)<option @selected(($row['unit']??'adet')===$unit)>{{ $unit }}</option>@endforeach</select></div>
  <div class="col-md-4"><label>Tedarikçi</label><select class="form-control" name="items[{{ $i }}][supplier_id]"><option value="">Seçiniz</option>@foreach($suppliers as $sup)<option value="{{ $sup->id }}" @selected((string)($row['supplier_id']??'')===(string)$sup->id)>{{ $sup->name }}</option>@endforeach</select></div>
  <div class="col-md-11"><label>Açıklama</label><input class="form-control" maxlength="2000" name="items[{{ $i }}][description]" value="{{ $row['description']??'' }}"></div>
  <div class="col-md-1 align-self-end"><button type="button" class="btn btn-outline-danger remove-row">Sil</button></div>
 </div></div>
@endforeach
</div>
<button type="button" class="btn btn-outline-secondary mb-3" id="add-purchase-row">+ Malzeme Ekle</button>
<script>
(()=>{const root=document.getElementById('purchase-items'),btn=document.getElementById('add-purchase-row');let next={{ count($rows) }};
 btn.addEventListener('click',()=>{if(root.children.length>=50)return;const row=root.firstElementChild.cloneNode(true);row.querySelectorAll('input,select').forEach(el=>{el.name=el.name.replace(/items\[\d+\]/,'items['+(next)+']');if(el.tagName==='SELECT')el.selectedIndex=0;else el.value=el.name.includes('quantity')?'1':''});root.append(row);next++;updateDuplicateInfo();});
 root.addEventListener('click',e=>{if(!e.target.classList.contains('remove-row'))return;if(root.children.length>1)e.target.closest('.purchase-row').remove();updateDuplicateInfo();});
 const info=document.createElement('div');info.className='alert alert-warning mt-2 d-none';info.setAttribute('role','status');info.textContent='Ayni malzeme birden fazla satirda secildi. Satirlar ayri ayri kaydedilir; miktar ve tedarikciyi kontrol edin.';root.after(info);
 function updateDuplicateInfo(){const ids=[...root.querySelectorAll('select[name$="[inventory_id]"]')].map(x=>x.value).filter(Boolean); info.classList.toggle('d-none',new Set(ids).size===ids.length);}
 root.addEventListener('change',updateDuplicateInfo); updateDuplicateInfo();
})();
</script>
