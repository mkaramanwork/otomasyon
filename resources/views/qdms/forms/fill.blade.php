@extends('qdms._top')
@section('qdms_content')
<?php
    // Deliberately use PHP conditionals instead of compact inline Blade directives.
    $revision = str_pad((string) $version->revision_no, 2, '0', STR_PAD_LEFT);
?>
<div class="d-flex justify-content-between mb-3 align-items-center flex-wrap gap-2">
  <div>
    <h4><?= e($document->title) ?></h4>
    <div class="small text-muted">Form doldurma · <?= e($document->doc_no) ?> · Yayınlı revizyon R<?= e($revision) ?></div>
  </div>
  <a class="btn btn-outline-secondary" href="<?= e(route('qdms.form_records.index', [$system, $document])) ?>">Form kayıtlarına dön</a>
</div>
<?php if ($errors->any()): ?>
  <div class="alert alert-danger">
    <?php foreach ($errors->all() as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
  </div>
<?php endif; ?>
<?php if (!empty($dynamic)): ?>
  <div class="card mb-3"><div class="card-body">
    <form method="get" action="<?= e(route('qdms.form_records.create', [$system,$document])) ?>" class="d-flex gap-2 align-items-end flex-wrap">
      <input type="hidden" name="qdms_dynamic" value="1">
      <div><label class="form-label">Ana kayıt kimliği</label><?php if(!empty($ctx)): ?><select name="qdms_record_id" class="form-select" required><option value="">Kayit sec</option><?php foreach($choices as $choice): ?><option value="<?= e($choice['id']) ?>" <?= (string)($record??'')===(string)$choice['id']?'selected':'' ?>><?= e($choice['label'].' ('.$choice['id'].')'.(!empty($choice['label2'])?' — '.$choice['label2']:'')) ?></option><?php endforeach; ?></select><?php else: ?><input name="qdms_record_id" maxlength="120" class="form-control" value="<?= e($record??'') ?>" <?= !empty($needsRecord)?'required':'' ?>><?php endif; ?></div>
      <button class="btn btn-outline-primary">Verileri getir</button>
    </form>
    <?php if (!empty($instance)): ?>
      <div class="small text-muted mt-2">Bağlantılı veriler getirildi. Kayıt sırasında kaynaklar sunucuda yeniden okunur.</div>
      <a class="btn btn-sm btn-outline-primary mt-2" target="_blank" rel="noopener" href="<?= e(route('qdms.documents.export.pdf',[$system,$document,$version,'qdms_dynamic'=>1,'qdms_record_id'=>$record,'inline'=>1])) ?>">Anlık PDF önizleme</a>
      <?php foreach ($instance['content']['blocks']??[] as $db): ?>
        <?php if (!isset($instance['results'][$db['id']??'']) || ($db['type']??'')==='field') continue; ?>
        <?php if (($db['type']??'')==='table'): ?>
          @include('qdms.forms.related-table',['db'=>$db,'value'=>(string)($instance['content']['values'][$db['id']]??'')])
        <?php else: ?><p class="mt-2" style="white-space:pre-wrap"><?= e($instance['content']['values'][$db['id']]??'') ?></p><?php endif; ?>
      <?php endforeach; ?>
    <?php else: ?><div class="form-text">Modülden gelen kayıt kimliği ile verileri getirin.</div><?php endif; ?>
  </div></div>
<?php endif; ?>
<?php if(!empty($ctx)&&!empty($choices)): ?>
<form method="post" action="<?= e(route('qdms.form_records.store',[$system,$document])) ?>" class="card card-body mb-3">
<input type="hidden" name="_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="expected_version_id" value="<?= e($version->id) ?>"><input type="hidden" name="qdms_dynamic" value="1">
<div class="fw-semibold">Toplu form kaydi</div><div class="small text-muted">Modul: <?= e($ctx['module']??'') ?>. En fazla 200 ana kayit. Zorunlu manuel alanlar varsa tekil doldurun. Kayitlar ayri ayri saklanir. Tumunu olustur her ana kayit icin yeni kayit acar; mevcut kayitlari guncellemez.</div>
<select multiple name="batch_ids[]" class="form-select my-2" size="5"><?php foreach($choices as $choice): ?><option value="<?= e($choice['id']) ?>"><?= e($choice['label'].' ('.$choice['id'].')'.(!empty($choice['label2'])?' — '.$choice['label2']:'')) ?></option><?php endforeach; ?></select>
<div class="d-flex gap-2"><button name="batch_mode" value="selected" class="btn btn-outline-primary">Secilenleri olustur</button><button name="batch_mode" value="all" class="btn btn-outline-primary" onclick="return confirm('Tum kayitlar icin yeni form kaydi olusturulsun mu?')">Tumunu olustur</button></div></form>
<?php endif; ?>
<?php if (empty($dynamic) || !empty($instance)): ?>
<form method="post" action="<?= e(route('qdms.form_records.store', [$system, $document])) ?>" class="card">
  <div class="card-body">
    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="expected_version_id" value="<?= e($version->id) ?>">
    <?php if (!empty($dynamic)): ?><input type="hidden" name="qdms_dynamic" value="1"><input type="hidden" name="qdms_record_id" value="<?= e($record??'') ?>"><?php endif; ?>
    <?php foreach ($blocks as $b): ?>
      <?php
        $fieldId = (string) ($b['id'] ?? '');
        $inputName = 'values[' . $fieldId . ']';
        $label = $b['label'] ?? $b['key'] ?? 'Alan';
        $required = !empty($b['required']);
        $kind = $b['field_type'] ?? 'text';
        $value = old('values.' . $fieldId, '');
        $bound = !empty($instance) && array_key_exists($fieldId,$instance['fields']);
        if ($bound) $value=$instance['fields'][$fieldId];
      ?>
      <div class="mb-3">
        <label class="form-label fw-semibold"><?= e($label) ?><?= $required ? ' *' : '' ?></label>
        <?php if ($bound): ?><div class="form-control bg-light"><?= e(is_bool($value)?($value?'Evet':'Hayır'):$value) ?></div><div class="form-text">Sistemden otomatik dolduruldu.</div>
        <?php elseif ($kind === 'textarea'): ?>
          <textarea name="<?= e($inputName) ?>" rows="3" class="form-control" <?= $required ? 'required' : '' ?>><?= e($value) ?></textarea>
        <?php elseif ($kind === 'select'): ?>
          <select name="<?= e($inputName) ?>" class="form-select" <?= $required ? 'required' : '' ?>>
            <option value="">Seçiniz</option>
            <?php foreach ($b['options'] ?? [] as $opt): ?>
              <option value="<?= e($opt) ?>" <?= (string) $value === (string) $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
            <?php endforeach; ?>
          </select>
        <?php elseif ($kind === 'checkbox'): ?>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="<?= e($inputName) ?>" value="1" <?= old('values.' . $fieldId) ? 'checked' : '' ?> <?= $required ? 'required' : '' ?>>
            <span class="small">Evet / Onaylandı</span>
          </div>
        <?php else: ?>
          <?php $inputType = in_array($kind, ['number', 'date'], true) ? $kind : 'text'; ?>
          <input class="form-control" type="<?= e($inputType) ?>" name="<?= e($inputName) ?>" value="<?= e($value) ?>" <?= $required ? 'required' : '' ?>>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <div class="alert alert-light border small">Her doldurma, yayınlı form sürümüne bağlı ayrı bir kayıt oluşturur. Form şablonu değişse bile eski kayıtlar korunur.</div>
    <button class="btn btn-primary" type="submit">Formu kaydet</button>
  </div>
</form>
<?php endif; ?>
@endsection
