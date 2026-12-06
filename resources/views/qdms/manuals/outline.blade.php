@extends('qdms._top')
@section('qdms_content')
<?php
    // Keep Blade control directives out of dense, inline HTML. The former inline
    // compact Blade conditions generated invalid compiled PHP in the previous version.
    $editing = (bool) $manual;
    $selectedType = old('manual_type', $cfg['manual_type'] ?? 'laboratory');
    $manualTypes = [
        'laboratory' => 'Laboratuvar El Kitabı (LEK)',
        'quality' => 'Kalite El Kitabı (KEK)',
        'environment' => 'Çevre El Kitabı',
        'ohs' => 'İSG El Kitabı',
    ];
    $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS;
    $initialOutline = old('outline_json');
    $initialOutline = is_string($initialOutline) ? json_decode($initialOutline, true) : ($cfg['outline'] ?? []);
    $initialOutline = is_array($initialOutline) ? $initialOutline : [];
    $sourceCatalog = $sources->map(fn ($d) => ['id' => $d->id, 'no' => $d->doc_no, 'title' => $d->title])->values();
?>
<div class="d-flex justify-content-between flex-wrap align-items-center gap-2 mb-3">
  <div>
    <h4 class="mb-1"><?= $editing ? 'El Kitabı Madde Ağacını Düzenle' : 'Yeni El Kitabı - Madde Tasarımcısı' ?></h4>
    <div class="text-muted small">Madde numarası ve başlığı kullanıcı tarafından belirlenir. Kaynak prosedürler yayınlı sürümleriyle bağlanır.</div>
  </div>
  <a href="<?= e(route('qdms.manuals.index', $system)) ?>" class="btn btn-outline-secondary">El Kitaplarına dön</a>
</div>
<?php if ($errors->any()): ?>
  <div class="alert alert-danger">
    <?php foreach ($errors->all() as $error): ?>
      <div><?= e($error) ?></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<div class="row g-3">
  <div class="col-xl-7">
    <form id="qdms-v23-manual-form" method="post"
      action="<?= e($editing ? route('qdms.manuals.outline.update', [$system, $manual->id]) : route('qdms.manuals.outline.store', $system)) ?>"
      class="card">
      <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
      <?php if ($editing): ?>
        <input type="hidden" name="_method" value="PUT">
      <?php endif; ?>
      <div class="card-header"><strong>El Kitabı Tanımı</strong></div>
      <div class="card-body">
        <div class="row g-2 mb-3">
          <div class="col-md-4">
            <label class="form-label">Tür</label>
            <select class="form-select" name="manual_type" required>
              <?php foreach ($manualTypes as $typeKey => $typeName): ?>
                <option value="<?= e($typeKey) ?>" <?= $selectedType === $typeKey ? 'selected' : '' ?>><?= e($typeName) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Doküman No</label>
            <input class="form-control" name="doc_no" value="<?= e(old('doc_no', $cfg['doc_no'] ?? '')) ?>" required maxlength="100" <?= $editing ? 'readonly' : '' ?>>
          </div>
          <div class="col-md-4">
            <label class="form-label">Başlık</label>
            <input class="form-control" name="name" value="<?= e(old('name', $cfg['name'] ?? '')) ?>" required maxlength="255">
          </div>
        </div>
        <label class="form-label">Giriş / Kapsam</label>
        <textarea class="form-control mb-3" rows="3" name="intro" maxlength="4000"><?= e(old('intro', $cfg['intro'] ?? '')) ?></textarea>
        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-2">
          <strong>Standart Maddeleri ve Başlıkları</strong>
          <div class="d-flex gap-2 flex-wrap">
            <button type="button" class="btn btn-outline-primary btn-sm" id="qdms-v23-add-clause">+ Madde Ekle</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="qdms-v24-add-subclause">+ Alt Madde Ekle</button>
          </div>
        </div>
        <div class="alert alert-light border small">Örnek: <strong>8.3 Dokümanların Kontrolü</strong>, <strong>8.3.1 Genel Esaslar</strong>. Kaynak prosedür sağ panelde görüntülenir. <kbd>@</kbd> ile kayıtlı doküman referansı eklenebilir.</div>
        <div id="qdms-v23-clauses" class="vstack gap-2"></div>
        <input type="hidden" name="outline_json" id="qdms-v23-outline-json">
        <button class="btn btn-primary mt-4" type="submit"><?= $editing ? 'Taslağı Güncelle' : 'El Kitabı Taslağı Oluştur' ?></button>
      </div>
    </form>
  </div>
  <div class="col-xl-5">
    <div class="card mb-3" style="position:sticky;top:1rem">
      <div class="card-header"><strong>Kaynak Prosedür - Yan Panel</strong></div>
      <div class="card-body">
        <p class="small text-muted">Solda ilgili madde için prosedür seçip "Kaynağı Önizle"ye bas. Metni seçip maddeye aktarabilirsin.</p>
        <div id="qdms-v23-source-title" class="fw-semibold small mb-2">Henüz kaynak seçilmedi</div>
        <div id="qdms-v23-source-preview" style="white-space:pre-wrap;max-height:45vh;overflow:auto;border:1px solid #c6d0dc;border-radius:5px;padding:12px;background:#fff;font-size:13px;line-height:1.55" tabindex="0"></div>
        <div class="d-flex gap-2 flex-wrap mt-2">
          <button class="btn btn-sm btn-outline-primary" type="button" id="qdms-v23-copy-selection">Seçili Metni Maddeye Aktar</button>
          <button class="btn btn-sm btn-outline-secondary" type="button" id="qdms-v23-insert-ref">@ Doküman Bağlantısı Ekle</button>
        </div>
        <hr>
        <label class="form-label small">Word / Excel / TXT / PDF'den ilk madde taslağını çıkar (isteğe bağlı)</label>
        <input type="file" id="qdms-v23-import-file" class="form-control form-control-sm mb-2" accept=".docx,.xlsx,.txt,.csv,.pdf">
        <button type="button" class="btn btn-sm btn-outline-primary" id="qdms-v23-import-button">İçe Aktar ve Maddeleri Önizle</button>
        <div id="qdms-v23-import-message" class="small mt-2 text-muted" aria-live="polite">İçe aktarılan maddeler taslaktır. Kontrolden önce yayınlanmaz.</div>
      </div>
    </div>
  </div>
</div>
<script type="application/json" id="qdms-v23-manual-initial"><?= json_encode($initialOutline, $jsonFlags) ?></script>
<script type="application/json" id="qdms-v23-manual-sources"><?= json_encode($sourceCatalog, $jsonFlags) ?></script>
<div id="qdms-v23-manual-config"
  data-source-pattern="<?= e(route('qdms.manuals.source_preview', [$system, '__DOC__'])) ?>"
  data-import-url="<?= e(route('qdms.manuals.outline.import', $system)) ?>"></div>
@endsection
@section('js')
<script src="<?= e(asset('assets/qdms/qdms-v23-manual.js')) ?>?v=245"></script>
@endsection
