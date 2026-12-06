@extends('qdms._top')
@section('title','MK QDMS Studio | Doküman Hazırla')
@section('css')
<link href="{{ asset('assets/qdms/qdms-professional-v421.css') }}?v=40301" rel="stylesheet">
<link href="{{ asset('assets/qdms/studio-v12.css') }}" rel="stylesheet">
<link href="{{ asset('assets/qdms/studio-v13.css') }}" rel="stylesheet">
<link href="{{ asset('assets/qdms/studio-v15.css') }}" rel="stylesheet">
<link href="{{ asset('assets/qdms/studio-v21-editor.css') }}" rel="stylesheet">
<style>
.qdms-paper-scroll{max-width:100%;overflow-x:auto;}
#qdms-live-paper{box-sizing:border-box;width:var(--qdms-page-width,210mm);max-width:none;}
#qdms-live-paper .qdms-fit-table{width:100%;table-layout:fixed;overflow-wrap:anywhere;}
#qdms-document-content .table-responsive{overflow-x:auto;max-width:100%;}
</style>
<style>
.qd402-block{position:relative;outline:1px solid transparent;min-height:8px}.qd402-block:hover{outline:1px dashed #8ba9cf}.qd402-handle{position:absolute;right:0;top:0;z-index:2;border:1px solid #bdcce0;background:#fff;color:#345b85;cursor:grab;opacity:0;padding:0 5px}.qd402-block:hover>.qd402-handle,.qd402-handle:focus{opacity:1}.qd402-drop{outline:2px dashed #0d6efd}.qd402-fields{display:flex;flex-wrap:wrap;gap:4px;max-height:180px;overflow:auto;margin-top:6px}.qd402-fields button,[id="qdms-v23-source-columns"] label{cursor:grab}.qd402-toolbar{display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:8px}.qd402-focus{position:fixed!important;inset:10px!important;z-index:1050;background:white;padding:12px;overflow:auto;max-width:none!important;max-height:none!important;box-shadow:0 0 0 100vmax #0005}@media print{.qd402-handle,.qd402-toolbar,.qd402-palette,.qd402-remove-history{display:none!important}.qd402-block{outline:none!important}}
</style>
@endsection
@section('qdms_content')
@php
    $edit=$document->exists;
    $isLegacy=$edit && ($content['format']??'') !== 'blocks_v1';
    $hasOldInput=session()->hasOldInput();
    $manualRevision=$hasOldInput ? (bool) old('revision_manual', false) : (bool) ($metaForm['revision_manual'] ?? false);
    $dateFields=\App\Support\QdmsDocumentMetadata::DATES;
@endphp
<div class="d-flex align-items-center justify-content-between gap-2 mb-3 flex-wrap">
    <h5 class="m-0">{{ $system->name }} / {{ $edit?'Doküman Taslağını Düzenle':'Şablondan Doküman Hazırla' }}</h5>
    <a href="{{ route('qdms.documents.index',$system) }}" class="btn btn-outline-secondary btn-sm">← Dokümanlar</a>
</div>
@if($errors->any())
<div class="alert alert-danger" role="alert"><strong>Doküman kaydedilemedi:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<div class="alert alert-light border small py-2">Başlık ekleyebilir, metni biçimlendirebilir, @ ile doküman bağlayabilir ve sağdaki canlı önizlemeden sonucu kontrol edebilirsin.</div>
<form id="qdms-document-form" method="post" action="{{ $edit?route('qdms.documents.update',[$system,$document]):route('qdms.documents.store',$system) }}" data-schema-pattern="{{ route('qdms.templates.schema',[$system,'__TEMPLATE__']) }}" data-lookup-url="{{ route('qdms.documents.lookup',$system) }}" data-current-document-id="{{ $edit ? $document->id : '' }}" data-edit="{{ $edit?'1':'0' }}" data-legacy="{{ $isLegacy?'1':'0' }}" @if(($system->settings['logo_asset_id']??null)) data-logo-url="{{ route('qdms.systems.logo',$system) }}" @endif>
    @csrf @if($edit) @method('PUT') <input type="hidden" name="expected_iteration" value="{{ $iteration }}"> @endif
    <div class="card mb-3"><div class="card-body"><div class="row g-3">
      <div class="col-md-3"><label class="form-label">Doküman No</label><input class="form-control" name="doc_no" maxlength="100" required value="{{ old('doc_no',$document->doc_no) }}"></div>
      <div class="col-md-5"><label class="form-label">Doküman Adı</label><input class="form-control" name="title" maxlength="255" required value="{{ old('title',$document->title) }}"></div>
      <div class="col-md-4"><label class="form-label">Şablon</label><select id="qdms-document-template" name="template_id" class="form-select" required @disabled($edit)><option value="">Şablon seçiniz</option>@foreach($templates as $t)<option value="{{ $t->id }}" @selected((int)old('template_id',$selectedTemplateId)===$t->id)>{{ $t->name }} ({{ $t->code }})</option>@endforeach</select></div>
    </div></div></div>
    <div class="card mb-3 border-primary-subtle">
      <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <strong><i class="bi bi-file-earmark-text"></i> Doküman Kimliği ve Tarih Bilgileri</strong>
        <span class="badge text-bg-light border">Taslak metadata</span>
      </div>
      <div class="card-body">
        <div class="alert alert-info small py-2">
          <strong>Önemli:</strong> Buraya girilen yayın tarihi taslak üzerinde gösterilmek üzere planlanan tarihtir.
          Gerçek yayın ve onay işlemi henüz yapılmaz. Yapılan elle değişiklikler gerekçesiyle kayıt altına alınır.
        </div>
        <div class="row g-3">
          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold" for="qdms-revision-number">Revizyon No</label>
            <div class="input-group">
              <input type="number" id="qdms-revision-number" class="form-control" name="revision_no"
                     min="0" max="9999" value="{{ old('revision_no',$metaForm['revision_no'] ?? 0) }}"
                     data-meta-input @disabled(!$manualRevision)>
              <span class="input-group-text">
                <label class="form-check-label small d-flex align-items-center gap-2" for="qdms-revision-manual">
                  <input type="checkbox" class="form-check-input mt-0" id="qdms-revision-manual"
                         name="revision_manual" value="1" data-meta-toggle="qdms-revision-number"
                         @checked($manualRevision)>
                  Elle belirle
                </label>
              </span>
            </div>
            <div class="form-text">Otomatikte ilk taslak R00, sonraki taslakta önceki revizyon korunur.</div>
          </div>
          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold" for="qdms-department">Sorumlu birim / departman</label>
            <input type="text" id="qdms-department" class="form-control" name="department" maxlength="150"
                   placeholder="Ör. Kalite Güvence" value="{{ old('department',$metaForm['department'] ?? '') }}">
          </div>
          @foreach($dateFields as $field=>$label)
            @php
              $manual = $hasOldInput ? (bool) old($field.'_manual', false) : (bool) ($metaForm[$field.'_manual'] ?? false);
            @endphp
            <div class="col-lg-4 col-md-6">
              <label class="form-label fw-semibold" for="qdms-{{ $field }}">{{ $label }}</label>
              <div class="input-group">
                <input type="date" id="qdms-{{ $field }}" name="{{ $field }}" class="form-control"
                       value="{{ old($field,$metaForm[$field] ?? '') }}" data-meta-input @disabled(!$manual)>
                <span class="input-group-text">
                  <label class="form-check-label small d-flex align-items-center gap-2" for="qdms-{{ $field }}-manual">
                    <input type="checkbox" class="form-check-input mt-0" id="qdms-{{ $field }}-manual"
                           name="{{ $field }}_manual" value="1" data-meta-toggle="qdms-{{ $field }}"
                           @checked($manual)>
                    Elle
                  </label>
                </span>
              </div>
            </div>
          @endforeach
          <div class="col-12">
            <label class="form-label fw-semibold" for="qdms-metadata-reason">Elle değişiklik gerekçesi</label>
            <textarea id="qdms-metadata-reason" class="form-control" rows="2" name="metadata_change_reason" maxlength="1000"
                      placeholder="Örn. Eski kontrollü doküman R03 olarak sisteme aktarıldı.">{{ old('metadata_change_reason','') }}</textarea>
            <div class="form-text">İlk kayıtta elle revizyon/tarih belirliyorsan veya mevcut taslakta kimlik ve metadata alanlarını değiştiriyorsan gerekçe zorunludur. Kullanıcı ve tarih denetim kaydına yazılır.</div>
          </div>
        </div>
      </div>
    </div>
    <input type="hidden" name="template_version_id" id="qdms-template-version-id">
    <input type="hidden" name="content_json" id="qdms-content-json">
    @if($isLegacy)
      <div class="row g-3 mb-3"><div class="col-lg-7"><div class="card h-100"><div class="card-header">Eski Düz Metin Taslağı</div><div class="card-body"><textarea id="qdms-legacy-body" rows="18" class="form-control font-monospace" name="body">{{ old('body',$body) }}</textarea></div></div></div>
      <div class="col-lg-5"><div class="card"><div class="card-header">Canlı Önizleme</div><div class="card-body"><div id="qdms-legacy-preview" class="qdms-v15-paper" style="white-space:pre-wrap"></div></div></div></div></div>
    @else
      <div class="row g-3 mb-3">
        <div class="col-xl-7"><div id="qdms-document-fields" class="card h-100"><div class="card-header"><strong>İçerik ve Ek Bölümler</strong></div><div class="card-body">
          <div class="qdms-v15-toolbar border rounded p-3 mb-3">
            <label for="qdms-insert-after" class="form-label fw-semibold">Yeni bölümü nereye ekleyelim?</label>
            <select id="qdms-insert-after" class="form-select form-select-sm mb-2"><option value="">Belgenin en sonuna</option></select>
            <div class="d-flex flex-wrap gap-1">
              <button type="button" data-qdms-add-document="heading" data-level="1" class="btn btn-sm btn-outline-primary">+ Ana başlık (1)</button>
              <button type="button" data-qdms-add-document="heading" data-level="2" class="btn btn-sm btn-outline-primary">+ Alt başlık (1.1)</button>
              <button type="button" data-qdms-add-document="heading" data-level="3" class="btn btn-sm btn-outline-primary">+ Alt-alt başlık (1.1.1)</button>
              <button type="button" data-qdms-add-document="paragraph" class="btn btn-sm btn-outline-secondary">+ Paragraf</button>
              <button type="button" data-qdms-add-document="bullet_list" class="btn btn-sm btn-outline-secondary">+ • Liste</button>
              <button type="button" data-qdms-add-document="ordered_list" class="btn btn-sm btn-outline-secondary">+ 1. Liste</button>
              <button type="button" data-qdms-add-document="table" class="btn btn-sm btn-outline-secondary">+ Tablo</button>
              <button type="button" data-qdms-add-document="image" class="btn btn-sm btn-outline-secondary">+ Görsel</button>
              <button type="button" data-qdms-add-document="flowchart" class="btn btn-sm btn-outline-secondary">+ İş Akışı</button>
              <button type="button" data-qdms-add-document="revision_history" class="btn btn-sm btn-outline-secondary">+ Revizyon Geçmişi</button>
              <button type="button" data-qdms-add-document="field" class="btn btn-sm btn-outline-success">+ Form Alanı</button>
            </div>
            <div class="form-text">Blok üzerinde “Sonraki bölümle yan yana” seçilirse canlı doküman önizlemesinde iki bölüm yan yana görünür. Form Alanı; metin, sayı, tarih, seçim veya onay kutusu gibi kullanıcı tarafından doldurulan alanı ifade eder.</div><div class="form-text">Başlık seviyeleri numaralandırma içindir: 1 → 1.1 → 1.1.1. Ek bölümler yalnızca bu dokümana kaydedilir.</div>
          </div>
          <div class="card border-info mb-3" id="qdms-v23-source-panel" data-source-url="{{route('qdms.documents.data_sources',$system)}}">
            <div class="card-body py-2">
              <strong class="small">Sistemden veri ekle</strong>
              <p class="small text-muted mb-2">Yayınlı dokümanlar, KYS personeli veya tanımlı liste/plan kayıtlarından seç. Sütunları işaretle ve belgeye sürükle-bırak veya Ekle'ye bas. Kayıt sırasında güncel veri sabitlenir.</p>
              <div class="d-flex gap-2 flex-wrap align-items-center mb-2">
                <select class="form-select form-select-sm" id="qdms-v23-source" style="max-width:330px"><option value="">Veri kaynağı yükleniyor…</option></select>
                <button type="button" class="btn btn-sm btn-outline-primary" id="qdms-v23-source-add" draggable="true">↕ Veriyi belgeye ekle</button>
              </div>
              <div class="row g-2 mb-2 mt-1" id="qdms-v36-filter-panel">
                <div class="col-sm-5"><label class="small" for="qdms-v36-filter-field">Tekil kayıt filtresi (isteğe bağlı)</label><select class="form-select form-select-sm" id="qdms-v36-filter-field"><option value="">Tüm kayıtlar</option></select></div>
                <div class="col-sm-7"><label class="small" for="qdms-v36-filter-value">Eşleşecek değer (cihaz/personel/talep ID)</label><input class="form-control form-control-sm" id="qdms-v36-filter-value" placeholder="Seçilen alanın tam değeri" autocomplete="off"></div>
                <div class="col-sm-4"><label class="small" for="qdms-v337-record-search">Kayıt ara</label><input class="form-control form-control-sm" id="qdms-v337-record-search" placeholder="Cihaz / personel / talep ara" autocomplete="off"></div>
                <div class="col-sm-8"><label class="small" for="qdms-v337-record-select">Listeden kayıt seç</label><select class="form-select form-select-sm" id="qdms-v337-record-select" disabled><option value="">Önce kaynak seçin</option></select><div class="form-text" id="qdms-v337-record-info" aria-live="polite"></div></div>
                <div class="col-12 small text-muted">Seçili kimliğe bağlı bütün eşleşen satırlar belgeye düzenlenebilir anlık kopya olarak eklenir. Mevcut manuel ID girişi de çalışır. Kaynak veritabanı değiştirilmez.</div>
              </div>
              <div id="qdms-v23-source-columns" class="d-flex flex-wrap gap-2 small"></div>
              <div id="qdms-v23-source-info" class="form-text" aria-live="polite"></div>
            </div>
          </div>
          <div id="qdms-document-loading" class="text-muted">Şablon seçtiğinde alanlar burada açılacak.</div><div id="qdms-document-content"></div>
        </div></div></div>
        <div class="col-xl-5"><div class="card qdms-v15-preview-sticky"><div class="card-header"><strong>Canlı Doküman Önizlemesi</strong><span class="small text-muted"> · Kesintisiz canlı önizleme, kaydetme gerekmez</span></div><div class="card-body"><div class="row g-2 mb-2"><div class="col"><label for="qdms-doc-page-size" class="form-label small">Kağıt</label><select id="qdms-doc-page-size" class="form-select form-select-sm"><option>A4</option><option>A3</option></select></div><div class="col"><label for="qdms-doc-page-orientation" class="form-label small">Yön</label><select id="qdms-doc-page-orientation" class="form-select form-select-sm"><option value="portrait">Dikey</option><option value="landscape">Yatay</option></select></div></div><div class="qdms-paper-scroll"><div id="qdms-live-paper" class="qdms-v15-paper"></div></div></div></div></div>
      </div>
    @endif
    <div class="d-flex justify-content-end gap-2 align-items-center"><span id="qdms-document-message" class="small text-muted"></span><button type="submit" class="btn btn-primary">Taslak Kaydet</button></div>
</form>
<style>
.qdms-doc-pair{display:grid;grid-template-columns:minmax(0,var(--qdms-first-width,50%)) minmax(0,1fr);gap:12px;align-items:start;}
.qdms-doc-pair-cell{min-width:0;overflow-wrap:anywhere;}
.qdms-doc-pair-cell img,.qdms-doc-pair-cell table{max-width:100%;}
@media(max-width:500px){.qdms-doc-pair{display:block}.qdms-doc-pair-cell{margin-bottom:12px}}
</style>
@php
  // Reference labels are presentation-only. The stored @{id} linkage is unchanged.
  $qdmsReferenceLabels = [];
  if ($edit && !$isLegacy) {
      $qdmsLatestVersion = $document->versions()->orderByDesc('id')->first();
      if ($qdmsLatestVersion) {
          $qdmsReferenceLabels = \App\Support\QdmsDocumentReferences::forVersion($system, $qdmsLatestVersion);
      }
  }
@endphp
<script type="application/json" id="qdms-document-reference-labels">{!! json_encode($qdmsReferenceLabels,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
<script type="application/json" id="qdms-document-initial">{!! json_encode($content,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
@endsection

@section('js')
<script type="application/json" id="qdms-form-modules">{!! json_encode(\App\Support\QdmsFormModules::options(),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
<script src="{{ asset('assets/qdms/document-fill-v36.js') }}?v=40301"></script>
<script src="{{ asset('assets/qdms/qdms-professional-v402.js') }}?v=42501"></script>
<script src="{{ asset('assets/qdms/qdms-v36-sources.js') }}?v=40301"></script>
<script src="{{ asset('assets/qdms/document-metadata-v14.js') }}"></script>
<script>
(()=>{
 const form=document.getElementById('qdms-document-form');
 if(form) form.addEventListener('submit',event=>{
  const manual=form.querySelector('[name="revision_manual"]');
  const reason=form.querySelector('[name="metadata_change_reason"]');
  if(manual?.checked && reason && reason.value.trim().length<5){
   event.preventDefault();reason.focus();reason.setCustomValidity('Elle revizyon için en az 5 karakterlik gerekçe gereklidir.');reason.reportValidity();
  }
 });
 form?.querySelector('[name="metadata_change_reason"]')?.addEventListener('input',e=>e.target.setCustomValidity(''));
})();
(()=>{const t=document.getElementById('qdms-legacy-body'),p=document.getElementById('qdms-legacy-preview');if(!t||!p)return;const draw=()=>p.textContent=t.value;t.addEventListener('input',draw);draw();})();
</script>
@endsection
