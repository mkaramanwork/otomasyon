@extends('layouts.admin')
@section('content')
<div class="container py-3">
 <div class="d-flex justify-content-between flex-wrap align-items-center gap-2 mb-3">
  <div><h3 class="mb-1">Satın Alma – QDMS Doküman Bağlantısı</h3>
   <div class="text-muted">QDMS'de erişebildiğiniz yayımlanmış dokümanlardan istediğinizi satın alma formu olarak seçebilirsiniz. Sabit form kodu veya türü şartı yoktur.</div></div>
  <a class="btn btn-outline-secondary" href="{{ route('purchase-requests.index') }}">Satın Almaya Dön</a>
 </div>
 @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
 @if($errors->any())<div class="alert alert-danger"><strong>İşlem tamamlanamadı:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
 <div class="card mb-3"><div class="card-body">
  <h5 class="mb-2">Kayıtlı Form Seçimi</h5>
  <p class="mb-1"><strong>Aktif doküman:</strong> {{ $currentLabel ?: 'Henüz doküman bağlanmadı.' }}</p>
  <small class="text-muted">Bu seçim daha sonra onaylanacak taleplerde kullanılır. Geçmiş onaylı taleplerin form sürümü değişmez.</small>
 </div></div>
 <div class="card"><div class="card-body">
  <form method="POST" action="{{ route('purchase-form-settings.save') }}">@csrf
   <div class="mb-3"><label class="form-label" for="qdms_document_search">QDMS dokümanlarında ara</label>
    <input type="search" id="qdms_document_search" class="form-control" autocomplete="off" placeholder="Doküman no, adı, türü veya sistem adı ile ara...">
    <small class="text-muted"><span id="qdms_match_count">{{ count($options) }}</span> yayımlanmış, erişilebilir doküman listeleniyor.</small>
   </div>
   <div class="mb-3"><label class="form-label" for="version_id">Satın alma çıktısına bağlanacak QDMS dokümanı</label>
    <select id="version_id" class="form-control @error('version_id') is-invalid @enderror" name="version_id" required size="8" style="min-height:230px">
     <option value="" data-filter="">— Doküman seçin —</option>
     @foreach($options as $option)
      <option value="{{ $option['id'] }}" data-filter="{{ mb_strtolower($option['title'].' '.$option['type'].' '.$option['system']) }}" @selected((string)old('version_id',$current->qdms_document_version_id??'')===(string)$option['id'])>{{ $option['title'] }} | {{ $option['type'] }} | {{ $option['system'] }}</option>
     @endforeach
    </select>
    <small class="text-muted">Yalnızca yayımlanmış sürümler listelenir. Taslaklar gösterilmez. Liste çok uzunsa yukarıdaki aramayı kullanın.</small>
   </div>
   <div class="mb-3"><label class="form-label" for="reason">Seçim / değişiklik gerekçesi</label>
    <input class="form-control" id="reason" name="reason" value="{{ old('reason') }}" required minlength="5" maxlength="1000" placeholder="Örnek: Satın alma formu için yeni QDMS dokümanı seçildi">
   </div>
   <button type="submit" class="btn btn-primary">Seçili Dokümanı Kaydet ve Bağla</button>
  </form>
  @if(!count($options))<div class="alert alert-warning mt-3">Erişebildiğiniz yayımlanmış QDMS dokümanı bulunamadı. QDMS yayın durumunu ve kullanıcı erişim yetkilerini kontrol edin.</div>@endif
 </div></div>
</div>
<script>
document.addEventListener('DOMContentLoaded',function(){
 const input=document.getElementById('qdms_document_search');
 const select=document.getElementById('version_id');
 const count=document.getElementById('qdms_match_count');
 if(!input||!select)return;
 const options=Array.from(select.options).filter(o=>o.value);
 input.addEventListener('input',function(){
  const term=this.value.toLocaleLowerCase('tr-TR').trim();let visible=0;
  options.forEach(function(option){
   const show=!term || (option.dataset.filter||option.textContent).toLocaleLowerCase('tr-TR').includes(term);
   option.hidden=!show;option.disabled=!show;
   if(show)visible++;
  });
  count.textContent=String(visible);
 });
});
</script>
@endsection
