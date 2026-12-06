@extends('qdms._top')
@section('qdms_content')
<style>
.qdms-dynamic-picker .source-field{display:flex;align-items:center;justify-content:space-between;gap:.6rem;border:1px solid #dde4ea;border-radius:8px;margin:.4rem 0;padding:.45rem .6rem;background:#fff;cursor:grab}
.qdms-dynamic-picker .source-field .field-type{font-size:.74rem;color:#687889}
.qdms-dynamic-picker .source-field.is-locked{opacity:.55;background:#f3f5f6;cursor:not-allowed}
.qdms-dynamic-picker .target-field{display:flex;align-items:center;gap:.6rem;border:1px solid #bad2e4;background:#f8fbfd;border-radius:8px;padding:.55rem;margin-bottom:.4rem;cursor:move}
.qdms-dynamic-picker .target-field.drag-target{border:2px dashed #2a6ca1}
.qdms-dynamic-picker .dropzone{min-height:145px;border:2px dashed #9bb6cb;background:#f7fbfd;border-radius:10px;padding:.7rem}
.qdms-dynamic-picker .field-name{overflow-wrap:anywhere;flex:1}
.qdms-dynamic-picker .field-name strong{display:block}
.qdms-dynamic-picker .drop-helper{min-height:35px;color:#60798f;font-size:.85rem}
.qdms-dynamic-picker .field-search{margin-bottom:.5rem}
.qdms-dynamic-picker .source-fields{max-height:390px;overflow:auto;padding-right:.3rem}
.qdms-dynamic-picker input.rename{max-width:200px}
.qdms-dynamic-picker .table-responsive{max-height:310px}
</style>
<div class="qdms-dynamic-picker" id="qdms-dynamic-root"
     data-selected-register="{{ $selectedRegister }}"
     data-preview-url="{{ route('qdms.dynamic_lists.preview', $system) }}"
     data-csrf="{{ csrf_token() }}"
     data-source="{{ $sourceKey }}">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div><h4 class="mb-1">Veritabanı Alan Eşleştirici</h4>
      <p class="small text-muted mb-0">Tabloları keşfet · sütunları sürükle bırak · tek sefer eşleştir · gerektiğinde yenile</p></div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary btn-sm" href="{{route('qdms.registers.index',$system)}}">Canlı Liste / Planlar</a>
      <a class="btn btn-outline-primary btn-sm" href="{{route('qdms.templates.index',$system)}}">Doküman Şablonları</a>
    </div>
  </div>
  <?php if(session('success')): ?><div class="alert alert-success">{{session('success')}}</div><?php endif; ?>
  <?php if($errors->any()): ?><div class="alert alert-danger"><strong>İşlem tamamlanamadı:</strong>
    <?php foreach($errors->all() as $message): ?><div>{{ $message }}</div><?php endforeach; ?>
  </div><?php endif; ?>
  <div class="alert alert-light border small">
    Veritabanı erişimi sunucuda yönetilir; bağlantı bilgileri kullanıcıya gösterilmez. <strong>Aktif veritabanı:</strong> {{ $dbName }} ({{ $dbDriver }}). Kaynaklara yalnızca okuma yapılır.
    Kilitli sistem tabloları ve hassas alanlar listeye aktarılmaz. <strong>KYS alanı bulunmayan modül tabloları ortak veri sayılır:</strong>
    aktaracağın bilgilerin ilgili KYS kullanıcılarına görünmesinin uygun olduğunu kontrol et.
  </div>
  <div class="card mb-3">
    <div class="card-header fw-semibold">Çoklu tablo ilişkili kaynak oluştur (JOIN zinciri)</div>
    <div class="card-body">
      <p class="small text-muted">Ana tabloyu seç, istediğin kadar ilişki ekle. Her yeni ilişkiyi ana tabloya veya daha önce eklediğin bir tabloya bağlayabilirsin. Aynı fiziksel tablo farklı takma adlarla tekrar bağlanabilir. LEFT JOIN ana satırı korur.</p>
      <form method="post" action="{{ route('qdms.dynamic_lists.join.store',$system) }}" id="qdms-join-form">
        @csrf
        <div class="row g-2 mb-3">
          <div class="col-md-6"><label class="form-label">Kaynak adı</label><input class="form-control" name="name" required maxlength="200" placeholder="Ekipman - Kalibrasyon - Sorumlu" /></div>
          <div class="col-md-6"><label class="form-label">Ana tablo</label><select class="form-select" name="base_table" id="qdms-join-base" data-api="{{ route('qdms.dynamic_lists.table_columns',$system) }}" required><option value="">Tablo seç</option>@foreach($joinTables as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select></div>
        </div>
        <div id="qdms-join-steps" class="d-grid gap-2 mb-2"></div>
        <input type="hidden" name="joins_json" id="qdms-joins-json" />
        <div class="d-flex flex-wrap gap-2 align-items-center">
          <button type="button" class="btn btn-outline-secondary" id="qdms-add-join">+ İlişki Ekle</button>
          <button type="submit" class="btn btn-primary">İlişkili Kaynağı Oluştur</button>
        </div>
        <div id="qdms-join-error" class="small text-danger mt-2" role="alert"></div>
      </form>
      <script type="application/json" id="qdms-join-table-names">@json($joinTables)</script>
      <div class="small text-muted mt-2">Kayıt edilen kaynak aşağıdaki listeden seçilerek sütunları LS/PL listesine sürüklenebilir. Büyük JOIN zincirlerinde sorgu süresi ve satır çoğalması artabilir.</div>
    </div>
  </div>
  <script defer src="{{asset('assets/qdms/qdms-join-chain-v252.js')}}"></script>
  {{-- Optional third source builder. Existing JOIN-chain and single-source mapping are untouched. --}}
  <div class="card mb-3" id="qdms-context-builder">
    <div class="card-header fw-semibold">3. Tekil kayıt ve ilişkili veri merkezi (YENİ)</div>
    <div class="card-body">
      <p class="small text-muted">Tekil ana kaydı seç, ilişkileri ana kayda veya önceki ilişkiye bağla. Tüm bağlantılar TEK kaynak adı altında kaydedilir. Soru-cevap gibi alt ilişkiler de aynı kaynağın içinde görünür; ana kayıt çoğaltılmaz.</p>
      <form action="{{ route('qdms.dynamic_lists.join.store',$system) }}" method="post" id="qdms-context-form">
        @csrf
        <input type="hidden" name="source_mode" value="context">
        <input type="hidden" name="context_groups_json" id="qdms-context-groups-json" value="[]">
        <div class="row g-2 mb-3">
          <div class="col-md-5"><label class="form-label">Kaynak / grup adı</label><input class="form-control" name="context_name" required maxlength="160" placeholder="Laboratuvar Cihazı / Geçmiş Kayıtlar"></div>
          <div class="col-md-4"><label class="form-label">Ana kayıt tablosu</label><select class="form-select" name="context_table" id="qdms-context-table" required><option value="">Ana tablo seç</option>@foreach($joinTables as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select></div>
          <div class="col-md-3"><label class="form-label">Tekil kayıt anahtarı</label><select class="form-select" name="context_key" id="qdms-context-key" required><option value="">Önce tabloyu seç</option></select></div>
        </div>
        <div id="qdms-context-groups" class="d-grid gap-2 mb-3"></div>
        <div class="d-flex flex-wrap gap-2">
          <button type="button" id="qdms-context-add" class="btn btn-outline-secondary">+ İlişkili Veri Grubu Ekle</button>
          <button type="submit" class="btn btn-primary">Tek Kaynağı Kaydet ve Alanları Göster</button>
        </div>
        <div id="qdms-context-error" class="small text-danger mt-2" role="alert"></div>
      </form>
      <div class="small text-muted mt-2">Örnek: suppliers.id → supplier_evaluations.supplier_id → supplier_evaluation_answers.supplier_evaluation_id. Tek kaynak seçilir; ana kayıt tek satırdır. İlişkili alanlar çoklu değer olarak gösterilir. Seçili firma için filtre <code>t0.id</code> kullanılabilir.</div>
    </div>
  </div>
  <script defer src="{{asset('assets/qdms/qdms-context-v355.js')}}"></script>
  <div class="card mb-3">
    <div class="card-header fw-semibold">1. Veritabanı tablosunu veya QDMS kaynağını seç</div>
    <div class="card-body">
      <form method="get" action="{{route('qdms.dynamic_lists.create',$system)}}" class="row g-2 align-items-end">
        <div class="col-lg-8">
          <label for="qdms-source" class="form-label">Kaynak seçimi</label>
          <select class="form-select" name="source" id="qdms-source">
            <?php $group = null; foreach($sources as $item): ?>
              <?php if ($group !== $item['group']): ?>
                <?php if ($group !== null): ?></optgroup><?php endif; ?>
                <optgroup label="{{ $item['group'] }}"><?php $group = $item['group']; ?>
              <?php endif; ?>
              <option value="{{ $item['key'] }}" <?php if($item['key']===$sourceKey): ?>selected<?php endif; ?>
                  <?php if($item['locked']): ?>disabled<?php endif; ?>>{{ $item['name'] }}<?php if($item['locked']): ?> (korunuyor)<?php endif; ?></option>
            <?php endforeach; if($group!==null): ?></optgroup><?php endif; ?>
          </select>
        </div>
        <div class="col-lg-4"><button type="submit" class="btn btn-outline-primary w-100">Alanları Görüntüle</button></div>
      </form>
      <div class="small text-muted mt-2">
        <strong>Seçili:</strong> {{ $source['name'] }} · {{ count($source['columns']) }} sütun
        <?php if($source['global']): ?> · <span class="text-warning-emphasis">KYS filtresi yok: ortak modül verisi</span><?php else: ?> · KYS kapsamlı kaynak<?php endif; ?>
      </div>
    </div>
  </div>
  <form method="post" action="{{route('qdms.dynamic_lists.store',$system)}}" id="qdms-mapping-form">
    @csrf
    <input type="hidden" name="source_key" value="{{ $sourceKey }}">
    <input type="hidden" name="mapping_json" id="qdms-mapping-json" value="">
    <script type="application/json" id="qdms-existing-mapping">{!! json_encode($existingMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <div class="card mb-3">
      <div class="card-header fw-semibold">2. Sütunları sürükle ve listeye eşleştir</div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-lg-5">
            <label for="qdms-field-search" class="form-label fw-semibold">Veritabanı alanları</label>
            <input id="qdms-field-search" class="form-control field-search" type="search" placeholder="Alan ara (ör. calibration, status, name)">
            <div class="source-fields" id="qdms-field-palette">
              <?php foreach ($source['columns'] as $column): ?>
                <div class="source-field <?php if($column['locked']): ?>is-locked<?php endif; ?>"
                     data-key="{{ $column['key'] }}" data-label="{{ $column['label'] }}"
                     <?php if(!$column['locked']): ?>draggable="true"<?php endif; ?>>
                  <div class="field-name"><strong>{{ $column['label'] }}</strong>
                    <span class="field-type">{{ $column['type'] }}<?php if($column['locked']): ?> · Korunan alan<?php endif; ?></span>
                  </div>
                  <?php if(!$column['locked']): ?>
                  <button class="btn btn-outline-primary btn-sm add-field" type="button" data-key="{{ $column['key'] }}">Ekle</button>
                  <?php else: ?><span class="small text-muted">Kilitli</span><?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="col-lg-7">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
              <span class="fw-semibold">Canlı liste / plan sütunları</span>
              <span class="small text-muted" id="qdms-field-count">0 seçili</span>
            </div>
            <div id="qdms-field-drop" class="dropzone" aria-label="Eşleştirilmiş liste sütunları">
              <div id="qdms-empty-drop" class="drop-helper">Sol taraftaki sütunları buraya sürükle veya Ekle düğmesini kullan.<br>Sıralamak için sürükle ya da ↑ ↓ kullan.</div>
              <div id="qdms-selected-list"></div>
            </div>
            <p class="small text-muted mt-2 mb-1">Sütun adını sağ tarafta değiştirebilirsin. Sıralama burada yaptığın sırayla kaydedilir. En az 2 sütun gerekir; sabit sütun sınırı yoktur.</p>
            <div class="small text-danger" id="qdms-mapping-error" role="alert"></div>
          </div>
        </div>
        <div class="mt-3">
          <div class="d-flex flex-wrap align-items-center gap-2 justify-content-between">
            <strong>Canlı kaynak önizlemesi</strong>
            <button class="btn btn-outline-secondary btn-sm" id="qdms-preview-button" type="button">Seçilen Sütunlarla Önizle</button>
          </div>
          <div class="table-responsive border rounded mt-2" id="qdms-preview-table-container">
            <table class="table table-sm mb-0"><thead><tr>
              <?php foreach($previewFields as $field): ?><th>{{ $field }}</th><?php endforeach; ?>
              </tr></thead><tbody>
              <?php foreach($preview as $row): ?><tr><?php foreach($row as $cell): ?><td>{{ $cell }}</td><?php endforeach; ?></tr><?php endforeach; ?>
              <?php if(!$preview): ?><tr><td colspan="{{ max(1,count($previewFields)) }}" class="text-muted">Örnek kayıt bulunamadı.</td></tr><?php endif; ?>
              </tbody></table>
          </div>
          <p class="small text-muted mt-2 mb-0">Önizleme yalnızca ilk 5 kaydı gösterir; hiçbir tabloya veri yazmaz. Liste aktarımı 200 satırlık parçalarla gerçekleştirilir; sabit kayıt sınırı yoktur.</p>
        </div>
      </div>
    </div>
    <div class="card mb-3">
      <div class="card-header fw-semibold">3. Yeni LS/PL oluştur veya mevcut listeyi eşleştir</div>
      <div class="card-body">
        <div class="form-check mb-2"><input class="form-check-input" type="radio" name="mode" value="new" id="qdms-mode-new" <?php if(old('mode',$selectedRegister?'existing':'new')==='new'): ?>checked<?php endif; ?>>
          <label for="qdms-mode-new" class="form-check-label fw-semibold">Yeni canlı liste veya plan oluştur</label></div>
        <div class="row g-2 mb-3">
          <div class="col-md-3"><label class="form-label">Doküman türü</label>
            <select class="form-select" name="type_code"><option value="LS">LS - Liste</option><option value="PL">PL - Plan</option></select></div>
          <div class="col-md-9"><label class="form-label">Başlık</label>
            <input class="form-control" name="title" maxlength="255" value="{{ old('title', $source['name'].' - Canlı Liste') }}"></div>
        </div>
        <div class="form-check mb-2"><input class="form-check-input" type="radio" name="mode" value="existing" id="qdms-mode-existing" <?php if(old('mode',$selectedRegister?'existing':'new')==='existing'): ?>checked<?php endif; ?>>
          <label for="qdms-mode-existing" class="form-check-label fw-semibold">Mevcut bir LS/PL listesinin verilerini eşleştir</label></div>
        <select class="form-select" name="target_register_id" aria-label="Mevcut liste seç">
          <option value="">— Mevcut liste seç —</option>
          <?php foreach($registers as $register): ?>
            <option value="{{$register->id}}" <?php if((string)old('target_register_id',$selectedRegister)===(string)$register->id): ?>selected<?php endif; ?>>{{$register->type_code}} — {{$register->title}}</option>
          <?php endforeach; ?>
        </select>
        <div class="form-check mt-3">
          <input type="checkbox" class="form-check-input" name="replace_confirm" value="1" id="qdms-replace-confirm">
          <label for="qdms-replace-confirm" class="form-check-label small">Mevcut listeyi seçersem eski CANLI satırlarının arşivlenip eşlenen kaynak satırlarıyla değiştirilmesini onaylıyorum.</label>
        </div>
        <div class="form-text">Bu işlem daha önce yayınlanmış kontrollü dokümanları, sürümleri ve PDF dosyalarını değiştirmez.</div>
      </div>
    </div>
    <div class="card mb-3"><div class="card-header fw-semibold">4. Bağlantıyı kaydet</div>
      <div class="card-body"><label class="form-label" for="qdms-reason">İşlem gerekçesi</label>
        <input id="qdms-reason" class="form-control" name="reason" required minlength="8" maxlength="1000" value="{{old('reason','MKWeP modül verilerinin QDMS canlı listesine bağlanması')}}">
        <button class="btn btn-primary mt-3" type="submit">Eşleştirmeyi Kaydet ve Listeyi Oluştur</button></div>
    </div>
  </form>
  <?php if($linked->isNotEmpty()): ?>
  <div class="card mb-3"><div class="card-header fw-semibold">Kayıtlı bağlantılar — tek tuşla kaynak yenileme</div>
    <div class="card-body">
      <?php foreach($linked as $entry): ?>
      <div class="border-bottom pb-3 mb-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
          <div><a href="{{route('qdms.registers.show',[$system,$entry->register_id])}}" class="fw-semibold">{{$entry->type_code}} — {{$entry->title}}</a>
            <div class="small text-muted">Kaynak: {{$entry->source_key}} · Son yenileme: {{$entry->last_synced_at ?? '—'}} · {{$entry->last_row_count}} satır</div></div>
          <a href="{{route('qdms.dynamic_lists.create',[$system,'register'=>$entry->register_id])}}" class="btn btn-outline-secondary btn-sm">Eşleştirmeyi Düzenle</a>
        </div>
        <form method="post" action="{{route('qdms.dynamic_lists.refresh',[$system,$entry->register_id])}}" class="d-flex gap-2 flex-wrap">
          @csrf
          <input class="form-control form-control-sm" name="reason" required minlength="8" maxlength="1000" style="max-width:450px" placeholder="Yenileme gerekçesi">
          <button class="btn btn-outline-primary btn-sm" type="submit">Kaynağı Yenile</button>
        </form>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
<script defer src="{{asset('assets/qdms/qdms-dynamic-v252.js')}}"></script>
@endsection
