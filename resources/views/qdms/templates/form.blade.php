@extends('qdms._top')
@section('title','MK QDMS Studio | Şablon Tasarımcısı')
@section('css')
<link href="{{ asset('assets/qdms/qdms-professional-v421.css') }}?v=40301" rel="stylesheet">
<link href="{{ asset('assets/qdms/studio-v12.css') }}" rel="stylesheet">
<link href="{{ asset('assets/qdms/studio-v15.css') }}" rel="stylesheet">
<link href="{{ asset('assets/qdms/studio-v31.css') }}" rel="stylesheet">
<style>
.qdms-paper{overflow-x:auto;max-width:100%;}
#qdms-paper-content{box-sizing:border-box;width:var(--qdms-page-width,210mm);max-width:none;}
#qdms-paper-content .qdms-fit-table{width:100%;min-width:0;table-layout:fixed;overflow-wrap:anywhere;}
#qdms-properties .qdms-v32-table-wrap{overflow-x:auto;max-width:100%;}
</style>
<style>
.qd402-block{position:relative;outline:1px solid transparent;min-height:8px}.qd402-block:hover{outline:1px dashed #8ba9cf}.qd402-handle{position:absolute;right:0;top:0;z-index:2;border:1px solid #bdcce0;background:#fff;color:#345b85;cursor:grab;opacity:0;padding:0 5px}.qd402-block:hover>.qd402-handle,.qd402-handle:focus{opacity:1}.qd402-drop{outline:2px dashed #0d6efd}.qd402-fields{display:flex;flex-wrap:wrap;gap:4px;max-height:180px;overflow:auto;margin-top:6px}.qd402-fields button,[id="qdms-v23-source-columns"] label{cursor:grab}.qd402-toolbar{display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:8px}.qd402-focus{position:fixed!important;inset:10px!important;z-index:1050;background:white;padding:12px;overflow:auto;max-width:none!important;max-height:none!important;box-shadow:0 0 0 100vmax #0005}@media print{.qd402-handle,.qd402-toolbar,.qd402-palette{display:none!important}.qd402-block{outline:none!important}}
</style>
@endsection
@section('qdms_content')
@php
    $edit = $template->exists;
    $initialSchema = old('schema_json') ? json_decode(old('schema_json'), true) : $schema;
@endphp
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div><h5 class="mb-1">{{ $system->name }} / {{ $edit?'Şablon Düzenle':'Yeni Dinamik Şablon' }}</h5><div class="text-muted small">Sürükle-bırak bloklar, otomatik bölüm numarası ve dinamik alanlar</div></div>
  <a href="{{ route('qdms.templates.index',$system) }}" class="btn btn-outline-secondary btn-sm">← Şablon Listesi</a>
</div>
<div class="alert alert-info small">Şablon bloklarını, 1–4 seviyeli başlıkları, listeleri ve alanları ekleyip canlı önizlemede anında görebilirsin. Gerçek sayfa sayısı PDF oluşturma aşamasında hesaplanır.</div>
<form id="qdms-template-form" data-v33-url="{{ route('qdms.templates.create',$system) }}" @if(($system->settings['logo_asset_id']??null)) data-logo-url="{{ route('qdms.systems.logo',$system) }}" @endif action="{{ $edit ? route('qdms.templates.update',[$system,$template]) : route('qdms.templates.store',$system) }}" method="post">
  @csrf @if($edit) @method('PUT') @endif
  <div class="card mb-3"><div class="card-body"><div class="row g-3">
    <div class="col-md-3"><label class="form-label" for="qdms-code">Şablon kodu</label><input id="qdms-code" name="code" required maxlength="80" class="form-control" value="{{ old('code',$template->code) }}"></div>
    <div class="col-md-5"><label class="form-label" for="qdms-name">Şablon adı</label><input id="qdms-name" name="name" required maxlength="255" class="form-control" value="{{ old('name',$template->name) }}"></div>
    <div class="col-md-4"><label class="form-label" for="qdms-type">Doküman türü</label><select id="qdms-type" name="type_id" class="form-select" required><option value="">Seçiniz</option>@foreach($types as $t)<option value="{{ $t->id }}" @selected(old('type_id',$template->type_id)==$t->id)>{{ $t->name }}</option>@endforeach</select></div>
  </div></div></div>
  <div class="card mb-3 border-primary-subtle" id="qdms-v332-context-panel">
    <div class="card-body py-3">
      <div class="fw-semibold mb-2">Ana veri kaynağı ve canlı veri önizlemesi</div>
      <div class="row g-2 align-items-end">
        <div class="col-lg-4"><label class="form-label small" for="qdms-context-source">1. Ana veri kaynağı</label><select class="form-select form-select-sm" id="qdms-context-source"><option value="">Kaynak seç</option></select></div>
        <div class="col-lg-2"><label class="form-label small" for="qdms-context-key">2. Kayıt kimliği alanı</label><select class="form-select form-select-sm" id="qdms-context-key"><option value="">Alan seç</option></select></div>
        <div class="col-lg-2"><label class="form-label small" for="qdms-context-label">3. Listede gösterilecek alan</label><select class="form-select form-select-sm" id="qdms-context-label"><option value="">Alan seç</option></select></div>
        <div class="col-lg-4"><label class="form-label small" for="qdms-v332-active-request">4. Önizlenecek kayıt</label><select class="form-select form-select-sm" id="qdms-v332-active-request"><option value="">Önce kaynak seç</option></select></div>
      </div>
      <div class="form-text mt-2">Ana kaynak ve kimlik tanımını kaydedebilirsin. Örnek kayıt yalnızca önizleme içindir, şablona sabitlenmez. Bağlı bloklarda aynı kayıt kimliği kullanılır.</div>
      <div class="small text-muted mt-1" id="qdms-v332-context-status" role="status">Kaynaklar yükleniyor...</div>
    </div>
  </div>
  <div class="qdms-studio-grid">
    <section class="qdms-studio-panel" aria-label="Blok araçları">
      <h6>Blok ekle</h6>
      <div class="qdms-tool-grid">
        <button type="button" data-add="heading" class="btn btn-outline-primary btn-sm">Başlık</button>
        <button type="button" data-add="paragraph" class="btn btn-outline-primary btn-sm">Paragraf</button>
        <button type="button" data-add="bullet_list" class="btn btn-outline-primary btn-sm">• Liste</button>
        <button type="button" data-add="ordered_list" class="btn btn-outline-primary btn-sm">1. Liste</button>
        <button type="button" data-add="table" class="btn btn-outline-primary btn-sm">Tablo</button>
        <button type="button" data-add="field" class="btn btn-outline-primary btn-sm">Dinamik Alan</button>
        <button type="button" data-add="image" class="btn btn-outline-primary btn-sm">Görsel</button>
        <button type="button" data-add="flowchart" class="btn btn-outline-primary btn-sm">İş Akış Şeması</button>
        <button type="button" data-add="revision_history" class="btn btn-outline-success btn-sm">Revizyon Geçmişi</button>
        <button type="button" data-add="divider" class="btn btn-outline-secondary btn-sm">Ayraç</button>
        <button type="button" data-add="page_break" class="btn btn-outline-secondary btn-sm">Sayfa Sonu</button>
      </div>
      <hr>
      <h6>Üstbilgi</h6>
      @foreach(['logo'=>'Logo','title'=>'Doküman adı','document_no'=>'Doküman numarası','revision'=>'Revizyon','publish_date'=>'Yayın tarihi'] as $key=>$label)
        <label class="form-check mb-2"><input type="checkbox" class="form-check-input" data-layout="header.{{ $key }}"><span class="form-check-label">{{ $label }}</span></label>
      @endforeach
      <h6 class="mt-3">Altbilgi</h6>
      @foreach(['page_number'=>'Sayfa X / Y','approvals'=>'Hazırlayan / kontrol / onay'] as $key=>$label)
        <label class="form-check mb-2"><input type="checkbox" class="form-check-input" data-layout="footer.{{ $key }}"><span class="form-check-label">{{ $label }}</span></label>
      @endforeach
      <hr>
      <label class="form-label" for="qdms-page-size">Kağıt boyutu</label><select id="qdms-page-size" class="form-select form-select-sm" data-layout="page.size"><option>A4</option><option>A3</option></select>
      <label class="form-label mt-2" for="qdms-orientation">Yön</label><select id="qdms-orientation" class="form-select form-select-sm" data-layout="page.orientation"><option value="portrait">Dikey</option><option value="landscape">Yatay</option></select>
      <p class="text-muted small mt-3 mb-0">Blokları tutup sürükleyebilir veya ↑ ↓ tuşlarını kullanabilirsin. Liste içindeki alt seviyeler için iki boşluk kullan. Görsel bloğunda yüklenen resim şablon içinde saklanır ve önizlemede anında görünür.</p>
    </section>
    <section class="qdms-studio-panel" aria-label="Şablon blokları">
      <div class="d-flex justify-content-between align-items-center gap-2"><h6 class="mb-0">İçerik blokları</h6><span id="qdms-count" class="text-muted small"></span></div><div class="d-flex gap-2 mt-2 mb-2"><button id="qdms-undo" type="button" class="btn btn-sm btn-outline-secondary">↶ Geri al</button><button id="qdms-redo" type="button" class="btn btn-sm btn-outline-secondary">↷ İleri al</button></div>
      <div id="qdms-block-list" class="qdms-block-list mt-3" aria-live="polite"></div>
      <div class="mt-3 d-grid"><button type="button" data-add="paragraph" class="btn btn-outline-secondary btn-sm">+ En alta paragraf ekle</button></div>
    </section>
    <section class="qdms-studio-panel" aria-label="Blok düzenleme ve önizleme">
      <h6>Seçili blok özellikleri</h6>
      <div id="qdms-properties"><p class="text-muted small">Düzenlemek için orta bölümden bir blok seç.</p></div>
      <hr>
      <h6>Canlı Şablon Önizlemesi</h6>
      <div class="qdms-paper"><div id="qdms-paper-content"></div></div>
    </section>
  </div>
  <input type="hidden" name="schema_json" id="qdms-schema-json">
  <div class="d-flex gap-2 justify-content-end align-items-center my-4">
    <span id="qdms-message" class="small text-muted" role="status"></span>
    <button id="qdms-save" class="btn btn-primary" type="submit">{{ $edit?'Yeni taslak sürümünü kaydet':'Şablonu kaydet' }}</button>
  </div>
</form>
<script type="application/json" id="qdms-initial-schema">{!! json_encode($initialSchema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@endsection

@section('js')
<script type="application/json" id="qdms-form-modules">{!! json_encode(\App\Support\QdmsFormModules::options(),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
<script src="{{ asset('assets/qdms/template-designer-v12.js') }}?v=40301"></script>
<script src="{{ asset('assets/qdms/qdms-professional-v402.js') }}?v=42501"></script>
@endsection
