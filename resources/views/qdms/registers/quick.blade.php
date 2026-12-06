@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between gap-2 flex-wrap align-items-center mb-3">
  <div><h4 class="mb-1">Kolay Liste / Plan Oluştur</h4><div class="small text-muted">Başlığını yaz, hazır düzen seç, sütun ve satırları aynı ekranda düzenle.</div></div>
  <a class="btn btn-outline-secondary" href="{{ route('qdms.registers.index',$system) }}">Liste ve Planlara dön</a>
</div>
@if($errors->any())<div class="alert alert-danger"><strong>Kaydedilemedi</strong>@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div id="qdms-v243-script-warning" class="alert alert-warning small">Tablo tasarımcısı yükleniyor. Editör görünmezse bile başlık ve tür girerek boş liste/plan oluşturabilirsin; satırları sonraki ekranda eklersin.</div>
<div class="row g-3">
  <div class="col-xl-8">
    <form id="qdms-v24-quick-form" class="card" method="post" action="{{route('qdms.registers.quick.store',$system)}}">
      @csrf
      <div class="card-body">
        <div class="row g-2">
          <div class="col-md-3"><label class="form-label fw-semibold">Tür</label><select class="form-select" name="type_code" id="qdms-v24-kind"><option value="LS" @selected($type==='LS')>Liste</option><option value="PL" @selected($type==='PL')>Plan</option></select></div>
          <div class="col-md-5"><label class="form-label fw-semibold">Başlık</label><input class="form-control" name="title" id="qdms-v24-title" maxlength="255" required placeholder="Örnek: Cihaz Kalibrasyon Planı" value="{{old('title')}}"></div>
          <div class="col-md-4"><label class="form-label fw-semibold">Hazır düzen</label><select class="form-select" id="qdms-v24-preset" name="preset_key" aria-label="Hazır düzen"></select></div>
        </div>
        <div class="d-flex flex-wrap gap-2 my-3 align-items-center"><span class="small text-muted">Veri:</span>
          <label class="form-check form-check-inline mb-0"><input class="form-check-input" type="radio" name="source_key" value="manual" id="qdms-v24-manual" checked> <span class="form-check-label">Elle düzenle</span></label>
          <label class="form-check form-check-inline mb-0"><input class="form-check-input" type="radio" name="source_key" value="qdms_documents" id="qdms-v24-documents"> <span class="form-check-label">Yayınlı dokümanları otomatik getir (Liste)</span></label>
        </div>
        <div class="border rounded p-2 mb-3" id="qdms-v24-column-panel">
          <div class="d-flex justify-content-between gap-2 align-items-center mb-2"><strong class="small">Sütunlar</strong><button class="btn btn-sm btn-outline-primary" id="qdms-v24-add-col" type="button">+ Sütun</button></div>
          <div class="small text-muted mb-2">Sütun adını değiştir, ↑ ↓ ile sırala veya sürükle. Mevcut satırlar sütunlarıyla birlikte taşınır.</div>
          <div id="qdms-v24-column-list" class="d-flex flex-wrap gap-2" aria-label="Sütun listesi"></div>
        </div>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2"><strong>Satırları Doldur</strong><button id="qdms-v24-add-row" type="button" class="btn btn-sm btn-outline-primary">+ Satır ekle</button></div>
        <div class="table-responsive border rounded"><table class="table table-bordered table-sm align-middle mb-0" id="qdms-v24-table"><thead></thead><tbody></tbody></table></div>
        <div id="qdms-v24-auto-note" class="alert alert-info mt-3 small d-none">Bu liste QDMS'deki yayınlı dokümanları kayıttan alır. Satırlar manuel değiştirilemez, daha sonra “Dokümanlardan Yenile” kullanılabilir.</div>
        <input type="hidden" name="grid_loaded" id="qdms-v243-grid-loaded" value="0">
        <input type="hidden" name="columns_json" id="qdms-v24-columns-json">
        <input type="hidden" name="rows_json" id="qdms-v24-rows-json">
        <div class="d-flex gap-2 flex-wrap justify-content-end mt-3"><a href="{{route('qdms.documents.index',$system)}}" class="btn btn-outline-secondary">Vazgeç</a><button type="submit" class="btn btn-primary">Liste / Planı Kaydet</button></div>
      </div>
    </form>
  </div>
  <div class="col-xl-4"><div class="card"><div class="card-header fw-semibold">Nasıl kullanılır?</div><div class="card-body small">
    <p><strong>1.</strong> Liste veya Plan seçip başlık yaz.</p><p><strong>2.</strong> Hazır düzeni seç; sütunları ve satırları buradan değiştir.</p><p><strong>3.</strong> Kaydet. Aynı ekranın devamında günlük verileri düzenleyebilir ve istersen kontrollü doküman taslağı oluşturabilirsin.</p>
    <hr><strong>Kontrollü doküman ile günlük veri farklıdır.</strong><p class="mb-0 text-muted">Günlük satırlar güncellenebilir. Yayınlı doküman ise değişmez; yeni yayın için revizyon kullanılır. Bu kayıt yalnızca bulunduğun KYS'ye aittir.</p>
  </div></div></div>
</div>
<script src="{{asset('assets/qdms/qdms-v24-quick.js')}}?v=243"></script>
@endsection
