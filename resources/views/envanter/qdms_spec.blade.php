@extends('layouts.admin')
@section('content')
<div class="container">
  <h4>Envanter / QDMS Teknik Şartname Seçimi</h4>
  <p><strong>{{ $inventory->product_code }}</strong> — {{ $inventory->product_name }}</p>
  @if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
  @endif
  <div class="card"><div class="card-body">
    <p class="text-muted">Yalnızca yayınlı ve bütünlüğü doğrulanmış teknik şartnameler listelenir. Şartname QDMS'de yönetilir.</p>
    <form method="POST" action="{{ route('inventories.qdms-spec.update', $inventory->id) }}">
      @csrf @method('PUT')
      <label for="qdms-search" class="form-label">@ ile doküman numarası veya adı ara</label>
      <input class="form-control mb-3" id="qdms-search" type="search" placeholder="@TS-001 veya şartname adı">
      <label for="qdms-select" class="form-label">Yayınlı QDMS şartnamesi</label>
      <select id="qdms-select" class="form-select" required>
        <option value="">Şartname seçiniz</option>
        @foreach($options as $option)
          <option value="{{ $option->document_id }}" data-system="{{ $option->system_id }}" data-search="{{ mb_strtolower($option->system_name.' '.$option->doc_no.' '.$option->title) }}" {{ ((int)$inventory->qdms_document_id === (int)$option->document_id && (int)$inventory->qdms_system_id === (int)$option->system_id) ? 'selected' : '' }}>{{ $option->system_name }} / {{ $option->doc_no }} — {{ $option->title }} (R{{ str_pad((string)$option->revision, 2, '0', STR_PAD_LEFT) }})</option>
        @endforeach
      </select>
      <input type="hidden" name="qdms_document_id" id="qdms-document-id" value="{{ $inventory->qdms_document_id }}">
      <input type="hidden" name="qdms_system_id" id="qdms-system-id" value="{{ $inventory->qdms_system_id }}">
      <div class="small text-muted mt-2" id="qdms-ref-text"></div>
      <button class="btn btn-primary mt-3" type="submit">QDMS Şartnamesini Bağla</button>
      <a href="{{ route('inventories.show', $inventory->id) }}" class="btn btn-secondary mt-3">İptal</a>
    </form>
    @if($inventory->qdms_document_id)
      <form class="mt-3" method="POST" action="{{ route('inventories.qdms-spec.destroy', $inventory->id) }}" onsubmit="return confirm('Sadece Envanter bağlantısı kaldırılsın mı?');">
        @csrf @method('DELETE')
        <button class="btn btn-outline-danger" type="submit">Bağlantıyı Kaldır</button>
      </form>
    @endif
  </div></div>
</div>
<script>
(function(){
 const search=document.getElementById('qdms-search'), sel=document.getElementById('qdms-select');
 const doc=document.getElementById('qdms-document-id'),system=document.getElementById('qdms-system-id'),ref=document.getElementById('qdms-ref-text');
 function sync(){const o=sel.selectedOptions[0]; doc.value=o?.value||'';system.value=o?.dataset.system||'';ref.textContent=o?.value?'QDMS referansı: @{'+o.value+'}':'';}
 function filter(){const q=search.value.toLocaleLowerCase('tr-TR').replace(/^@/,'').trim();
   [...sel.options].forEach((o,i)=>{if(i===0)return;o.hidden=!!q && !(o.dataset.search||'').includes(q);});
   if(q && sel.selectedOptions[0]?.hidden){sel.value='';sync();}
 }
 sel.addEventListener('change',sync);search.addEventListener('input',filter);sync();
})();
</script>
@endsection
