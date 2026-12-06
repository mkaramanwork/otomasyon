@extends('qdms._top')
@section('title', 'MK QDMS Studio | Dokuman Taslagi')
@section('css')
<link href="{{ asset('assets/qdms/studio-v12.css') }}" rel="stylesheet">
<link href="{{ asset('assets/qdms/studio-v13.css') }}" rel="stylesheet">
<link href="{{ asset('assets/qdms/studio-v153.css') }}" rel="stylesheet">
@endsection
@section('qdms_content')
<?php
    $content = $version->content ?? [];
    if (!is_array($content)) {
        $content = json_decode((string) $content, true) ?: [];
    }
    $isBlockDocument = ($content['format'] ?? '') === 'blocks_v1';
    $blocks = is_array($content['blocks'] ?? null) ? $content['blocks'] : [];
    $values = is_array($content['values'] ?? null) ? $content['values'] : [];
    $header = is_array($content['layout']['header'] ?? null) ? $content['layout']['header'] : [];
    $footer = is_array($content['layout']['footer'] ?? null) ? $content['layout']['footer'] : [];
    $counts = [0, 0, 0, 0];
    $blockLayout = is_array($content['block_layout'] ?? null) ? $content['block_layout'] : [];
    $pairEnding = false;
    $statusLabels = ['draft'=>'TASLAK', 'in_review'=>'KONTROLDE',
        'in_approval'=>'ONAYDA', 'approved'=>'YAYIN BEKLİYOR', 'published'=>'YAYINLANDI', 'superseded'=>'GEÇERSİZ REVİZYON'];
?>
@if(!empty($content['layout']['page']['form_context']) && \App\Support\QdmsAccess::can($system,'edit') && (!\App\Support\QdmsStudioForm::needsAdmin($content) || \App\Support\QdmsStudioRead::dynamicAllowed($system)))
  <div class="alert alert-light border small">Dinamik form atamasi: {{ $content['layout']['page']['form_context']['module'] ?: 'Modul atanmadi' }} · Ana kaynak: {{ $content['layout']['page']['form_context']['source'] }} · Kimlik: {{ $content['layout']['page']['form_context']['key'] }}</div>
@endif
@if(session('qdms_notice'))<div class="alert alert-warning">{{ session('qdms_notice') }}</div>@endif
<div class="d-flex justify-content-between flex-wrap gap-2 align-items-center mb-3">
    <div>
        <h4 class="mb-1">{{ $document->title }}</h4>
        <div class="text-muted">{{ $document->doc_no }} &middot; R{{ str_pad((string)$version->revision_no,2,'0',STR_PAD_LEFT) }} / İ{{ str_pad((string)($version->content['document_meta']['content_revision']??0),2,'0',STR_PAD_LEFT) }} &middot; Taslak iterasyonu {{ $version->draft_iteration }} &middot; Sürüm: <strong>{{ \App\Support\QdmsUi::status($version->status) }}</strong></div>
    </div>
    <div class="d-flex gap-2 flex-wrap no-print"><a class="btn btn-outline-info" href="{{route('qdms.control.document',[$system,$document])}}">Dağıtım / Gözden Geçirme</a>
      @if($document->type && strtoupper((string)$document->type->code)==='FR')
        @if($publishedVersion || $version->status==='published')
          @if(!empty(\App\Support\QdmsStudioForm::bindings(($publishedVersion??$version)->content??[])) && !empty(($publishedVersion??$version)->content['layout']['page']['form_context']))
          <a class="btn btn-outline-primary" href="{{route('qdms.documents.index',[$system,'section'=>'filled_forms'])}}">Canlı Dolu Formlar</a>
          @else
          <a class="btn btn-outline-primary" href="{{route('qdms.form_records.index',[$system,$document])}}">Form Kayıtları</a>
          <a class="btn btn-primary" href="{{route('qdms.form_records.create',[$system,$document])}}">Formu Doldur</a>
          @endif
        @else
          <span class="small text-muted align-self-center">Form yayınlandıktan sonra doldurulabilir</span>
        @endif
      @endif
      @if($version->status==='published' && !empty(\App\Support\QdmsStudioForm::bindings($version->content??[])) && \App\Support\QdmsAccess::can($system,'edit') && (!\App\Support\QdmsStudioForm::needsAdmin($version->content??[]) || \App\Support\QdmsStudioRead::dynamicAllowed($system)))
        @if(strtoupper((string)($document->type?->code??''))==='FR' && empty($version->content['layout']['page']['form_context']))
          <a class="btn btn-outline-primary" href="{{route('qdms.form_records.create',[$system,$document,'qdms_dynamic'=>1])}}">Dinamik formu doldur</a>
        @endif
        <form method="get" action="{{route('qdms.documents.export.pdf',[$system,$document,$version])}}" target="_blank" class="d-flex gap-1 align-items-center flex-wrap">
          <input type="hidden" name="qdms_dynamic" value="1"><input type="hidden" name="inline" value="1">
          @if(\App\Support\QdmsStudioForm::requiresRecord($version->content??[]))<input class="form-control form-control-sm" style="max-width:160px" name="qdms_record_id" maxlength="120" placeholder="Ana kayıt kimliği" required>@endif
          <button class="btn btn-outline-primary" type="submit">Dinamik PDF önizleme</button>
        </form>
      @endif
      <a class="btn btn-outline-secondary" href="{{ route('qdms.documents.export.print',[$system,$document,$version]) }}" target="_blank" rel="noopener"><i class="bi bi-printer"></i> Baskı önizleme</a>
      @if($integrityOk)
      <a class="btn btn-outline-success" href="{{ route('qdms.documents.export.pdf',[$system,$document,$version]) }}"><i class="bi bi-file-earmark-pdf"></i> PDF indir</a>
      @endif
      @if(!$historical && $document->status === 'draft' && (($content['document_meta']['revision_kind'] ?? 'main') !== 'content'))
        <a class="btn btn-outline-primary" href="{{ route('qdms.documents.edit', [$system, $document]) }}">Taslağı düzenle</a>
      @endif
      @if(!$historical && ((int)$system->owner_user_id===(int)auth()->id() || in_array(\Illuminate\Support\Facades\DB::table('qdms_members')->where('system_id',$system->id)->where('user_id',auth()->id())->value('role'),['owner','manager'],true)))
        <button class="btn btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#qdms-archive-confirm">Dokümanı kaldır</button>
      @endif
    </div>
</div>
<div id="qdms-archive-confirm" class="collapse mb-3"><div class="card border-danger"><div class="card-body">
<form method="post" action="{{route('qdms.documents.destroy',[$system,$document])}}" onsubmit="return confirm('Doküman arşivlensin mi? Yayın ve denetim geçmişi korunur.')">@csrf @method('DELETE')
<label class="form-label">Arşiv gerekçesi</label><textarea class="form-control mb-2" name="reason" minlength="5" maxlength="1000" required></textarea>
<button class="btn btn-danger">Arşivle / aktif dağıtımları geri çek</button></form></div></div></div>
<?php if (!empty($referenceMap)): ?>
<div class="card border-info-subtle mb-3"><div class="card-body py-3">
  <div class="fw-semibold mb-2">İlişkili dokümanlar ({{ count($referenceMap) }})</div>
  <div class="d-flex flex-wrap gap-2">
  <?php foreach ($referenceMap as $linked): ?>
    <a class="btn btn-sm btn-outline-primary" href="{{ (!empty($linked['target_version_id']) && ($linked['reference_mode'] ?? '') === 'pinned' ? route('qdms.documents.versions.show',[$system,$linked['id'],$linked['target_version_id']]) : route('qdms.documents.show',[$system,$linked['id']])) }}">{{ $linked['doc_no'] }} — {{ $linked['title'] }}<?php if ($linked['status'] === 'draft'): ?> (Taslak)<?php endif; ?></a>
  <?php endforeach; ?>
  </div>
</div></div>
<?php endif; ?>
@if(!$historical && $document->status === 'draft' && (($content['document_meta']['revision_kind'] ?? 'main') === 'content'))
<div class="alert alert-info mb-3 no-print" id="qdms-content-revision-guidance">
  <strong>İçerik revizyonu taslağı:</strong>
  R{{ str_pad((string)$version->revision_no,2,'0',STR_PAD_LEFT) }} /
  İ{{ str_pad((string)($content['document_meta']['content_revision']??0),2,'0',STR_PAD_LEFT) }}
  &nbsp;•&nbsp; Taslak iterasyonu {{ $version->draft_iteration }}.
  <div class="small mt-1">Ana doküman revizyonu değişmez. Önce aşağıda canlı kaynak farklarını inceleyin ve <strong>Güncel Veriyi Taslağa Al</strong> butonuyla yeni taslak iterasyonuna kaydedin. Daha sonra sayfanın altındaki <a href="#qdms-workflow">Doküman İş Akışı</a> bölümünden <strong>Kontrole Gönder</strong> işlemini kullanın. Resmî belge, onay ve yayın tamamlanana kadar korunur.</div>
  <div class="small mt-1"><strong>İçerik revizyon gerekçesi:</strong> {{ $content['document_meta']['revision_reason']??$version->change_reason??'—' }}</div>
  <div class="small"><strong>Başlatılma tarihi:</strong> {{ $content['document_meta']['revision_started_at']??'—' }}. Elle belirlenmiş tarihler korunur; resmî yayın tarihi onaylı yayında oluşur.</div>
</div>
@endif
@if(!$historical && !empty($sourceReview))
<div class="card mb-3 border-info no-print">
  <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
    <strong>Canlı Kaynak Değişiklik Kontrolü</strong>
    <span class="badge text-bg-light border">Yalnızca izleme — belge kendiliğinden revize edilmez</span>
  </div>
  <div class="card-body">
    <p class="small text-muted">Bu bölüm bağlı kaynakların <strong>şimdiki verisi</strong> ile bu doküman sürümünün <strong>kaydedilmiş tablosunu</strong> karşılaştırır. Yayımlanmış sürümün içeriği ve PDF'i korunur.</p>
    @foreach($sourceReview as $item)
      <details class="border rounded p-2 mb-2" @if($item['status'] !== 'ok') open @endif>
        <summary class="fw-semibold">
          {{ $item['name'] }} —
          @if($item['status'] === 'changed')<span class="text-warning">Fark bulundu</span>
          @elseif($item['status'] === 'error')<span class="text-danger">Kaynak kontrol edilemedi</span>
          @else <span class="text-success">Değişiklik yok</span>@endif
          <small class="text-muted ms-2">Kaydedilen {{ $item['old_count'] }} / Güncel {{ $item['new_count'] }} satır</small>
        </summary>
        @if($item['status'] === 'error')
          <div class="alert alert-danger small mt-2 mb-0">{{ $item['error'] }}</div>
        @elseif($item['status'] === 'changed')
          <p class="small mt-2 mb-1">Eklenen: <strong>{{ $item['added_count'] }}</strong> · Çıkarılan: <strong>{{ $item['removed_count'] }}</strong> · Değişen: <strong>{{ $item['changed_count'] }}</strong></p>
          @if($item['added_count'])<div class="small mt-2"><strong>Yeni kayıtlar (ilk 12)</strong><ul>@foreach($item['added'] as $line)<li>{{ $line }}</li>@endforeach</ul></div>@endif
          @if($item['removed_count'])<div class="small"><strong>Kaldırılan kayıtlar (ilk 12)</strong><ul>@foreach($item['removed'] as $line)<li>{{ $line }}</li>@endforeach</ul></div>@endif
          @if($item['changed_count'])<div class="small"><strong>İçeriği değişen kayıtlar (ilk 12)</strong><ul>@foreach($item['changed'] as $line)<li><span class="text-danger">Eski: {{ $line['before'] }}</span><div class="text-success">Yeni: {{ $line['after'] }}</div></li>@endforeach</ul></div>@endif
        @else<p class="small text-muted mt-2 mb-0">Kaydedilmiş tablo ile güncel liste eşleşiyor.</p>@endif
        @if(!empty($item['live_preview']))
          <details class="mt-2"><summary class="small">Güncel kaynak görünümü (ilk 15 satır, yalnızca okuma)</summary>
            <div class="small font-monospace border rounded bg-light p-2 mt-1" style="white-space:pre-wrap;overflow-wrap:anywhere">{{ implode("\n",$item['live_preview']) }}</div>
          </details>
        @endif
        @if(($item['source_kind']??'')==='controlled_register')
          <a class="btn btn-sm btn-outline-secondary mt-2" href="{{ route('qdms.registers.show',[$system,$item['register_id']]) }}">Kaynak Liste / Planı Aç</a>
        @endif
      </details>
    @endforeach
    @if(collect($sourceReview)->contains(fn($r) => $r['status'] === 'changed'))
      @if($document->status === 'published')
        <div class="alert alert-warning small mb-0"><strong>Yayımlanmış R{{ str_pad((string)$version->revision_no,2,'0',STR_PAD_LEFT) }} korunuyor.</strong> Yeni veriyi resmi belgeye almak için aşağıdan <strong>Yeni Revizyon Başlat</strong> işlemini gerekçe girerek uygulayın; açılan taslakta yeniden bu bölüme dönüp <strong>Güncel Veriyi Taslağa Al</strong> seçeneğini kullanın. Ardından kontrol/onay/yayın adımlarını tamamlayın.</div>
      @elseif($document->status === 'draft')
        @if(!collect($sourceReview)->contains(fn($r) => $r['status'] === 'error') && is_array($content['source_bindings']??null) && count($content['source_bindings'])>0)
        <form method="post" action="{{ route('qdms.documents.sources.review',[$system,$document]) }}" class="border rounded p-3 mt-2">
          @csrf
          <input type="hidden" name="expected_version_id" value="{{ $version->id }}">
          <label class="form-label fw-semibold">Canlı veri aktarım / iç değişiklik gerekçesi</label>
          <textarea class="form-control mb-2" name="reason" minlength="8" maxlength="2000" rows="2" required placeholder="Örnek: Yeni cihaz kaydı ve güncellenen kalibrasyon bilgileri değerlendirildi."></textarea>
          <label class="form-check-label d-block mb-2"><input type="checkbox" name="reviewed" value="1" required class="form-check-input me-1"> Yukarıdaki farkları değerlendirdim. Yalnızca yeni taslağa aktarılmasını onaylıyorum.</label>
          <button class="btn btn-primary btn-sm" onclick="return confirm('Güncel bağlı kaynakları yeni taslak iterasyonuna aktarmak istiyor musunuz?')">Güncel Veriyi Taslağa Al</button>
        </form>
        @else
          <div class="alert alert-info small">Bağımsız kontrollü LS/PL dokümanını güncellemek için kaynak Liste/Plan ekranına dönüp <strong>Kontrollü Sürüm Oluştur</strong> adımını kullanın. Taslak halindeki belge yeni satırlarla yeniden hazırlanır. Bir kaynak okunamıyorsa önce bağlantısını düzeltin.</div>
        @endif
      @else
        <div class="alert alert-info small mb-0">Bu belge iş akışındadır. Veri aktarımı için yetkili iade işlemiyle yeniden taslak durumuna dönmelidir.</div>
      @endif
    @endif
  </div>
</div>
@endif

<div class="card mb-3">
  <div class="card-header fw-semibold">Doküman Kontrol Bilgileri</div>
  <div class="card-body">
    <div class="row g-3 small">
      <div class="col-md-4"><span class="text-muted">Doküman numarası</span><br><strong>{{ $document->doc_no }}</strong></div>
      <div class="col-md-4"><span class="text-muted">Revizyon numarası</span><br><strong>R{{ str_pad((string) $version->revision_no, 2, '0', STR_PAD_LEFT) }}</strong> @if(!empty($metaForm['revision_manual']))<span class="badge text-bg-warning">Elle</span>@endif</div>
      <div class="col-md-4"><span class="text-muted">Sorumlu birim</span><br><strong>{{ $metaForm['department'] ?: 'Tanımlanmadı' }}</strong></div>
      @foreach(\App\Support\QdmsDocumentMetadata::DATES as $field=>$label)
        <div class="col-md-4"><span class="text-muted">{{ $label }}</span><br><strong>{{ $metaForm[$field] ?: 'Belirlenmedi' }}</strong> @if(!empty($metaForm[$field.'_manual']))<span class="badge text-bg-warning">Elle</span>@endif</div>
      @endforeach
      <div class="col-12 text-muted">Sürüm durumu: <strong>{{ \App\Support\QdmsUi::status($version->status) }}</strong>. {{ in_array($version->status,['published','superseded'],true) ? 'Yayın tarihi sürüm kayıtlarında saklanır.' : 'Planlanan tarihler resmî yayın/onay tarihi değildir.' }}</div>
      @if(!empty($content['document_meta']['last_override_reason']))
        <div class="col-12"><span class="text-muted">Son elle değişiklik gerekçesi:</span> {{ $content['document_meta']['last_override_reason'] }}<br>
          <span class="text-muted">Kullanıcı ID:</span> {{ $content['document_meta']['last_override_by'] ?? '—' }}
          <span class="text-muted ms-2">Tarih:</span> {{ $content['document_meta']['last_override_at'] ?? '—' }}
        </div>
      @endif
    </div>
  </div>
</div>
<details class="card mb-3"><summary class="card-header" role="button"><strong>Sürüm ve Revizyon Geçmişi (son {{ $versionList->count() }})</strong></summary><div class="card-body"><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Revizyon</th><th>Taslak</th><th>Durum</th><th>Oluşturuldu</th><th>İşlem</th></tr></thead><tbody>
@foreach($versionList as $historyVersion)<tr><td>R{{ $historyVersion->revision_no }}</td><td>{{ $historyVersion->draft_iteration }}</td><td>{{ \App\Support\QdmsUi::status($historyVersion->status) }}</td><td>{{ $historyVersion->created_at }}</td><td><a class="btn btn-sm btn-outline-secondary" href="{{ route('qdms.documents.versions.show',[$system,$document,$historyVersion->id]) }}">Bu sürümü görüntüle</a></td></tr>@endforeach
</tbody></table></div></div></details>
@if($historical)<div class="alert alert-warning small">Arşiv sürümünü görüntülüyorsunuz. İşlem ve onay butonları yalnızca güncel sürümde açılır. <a href="{{ route('qdms.documents.show',[$system,$document]) }}">Güncel sürüme dön</a></div>@endif
<div class="card qdms-document-view"><div class="card-body p-2 p-md-4">
<div class="qdms-control-paper mx-auto" id="qdms-printable-document">
    <div class="qdms-control-header">
        <div class="qdms-control-logo">
            <?php if (!empty($system->settings['logo_asset_id'])): ?>
                <img src="{{ route('qdms.systems.logo', $system) }}" alt="KYS logosu">
            <?php else: ?>
                <div class="qdms-control-logo-placeholder">MK<br>QDMS</div>
            <?php endif; ?>
        </div>
        <div class="qdms-control-headline">
            <span class="qdms-control-eyebrow">KONTROLLÜ DOKÜMAN · {{ $system->name }}</span>
            <h2>{{ $document->title }}</h2>
            <span class="qdms-control-subtitle">{{ $metaForm['department'] ?: 'Sorumlu birim belirtilmedi' }}</span>
        </div>
        <div class="qdms-control-facts">
            <div><span>Doküman No</span><strong>{{ $document->doc_no }}</strong></div>
            <div><span>Revizyon</span><strong>R{{ str_pad((string) $version->revision_no, 2, '0', STR_PAD_LEFT) }}</strong></div>
            <div><span>Durum</span><strong>{{ $statusLabels[$version->status] ?? $version->status }}</strong></div>
        </div>
    </div>
    <div class="qdms-control-dates">
        <div><span>{{ in_array($version->status,['published','superseded'],true) ? 'Gerçek yayın tarihi' : 'Planlanan yayın tarihi (taslak)' }}</span>
            <strong>{{ in_array($version->status,['published','superseded'],true) ? ($version->published_at?->format('d.m.Y') ?? '—') : (!empty($metaForm['publish_date']) ? date('d.m.Y', strtotime($metaForm['publish_date'])) : 'Belirlenmedi') }}</strong></div>
        <div><span>Revizyon tarihi</span><strong>{{ !empty($metaForm['revision_date']) ? date('d.m.Y', strtotime($metaForm['revision_date'])) : (in_array($version->status,['published','superseded'],true) ? ($version->published_at?->format('d.m.Y') ?? '—') : '—') }}</strong></div>
        <div><span>Yürürlük tarihi</span><strong>{{ !empty($metaForm['effective_date']) ? date('d.m.Y', strtotime($metaForm['effective_date'])) : '—' }}</strong></div>
        <div><span>Gözden geçirme</span><strong>{{ !empty($metaForm['review_date']) ? date('d.m.Y', strtotime($metaForm['review_date'])) : '—' }}</strong></div>
    </div>
    <style>
      /* Document-owned paired blocks. Print follows the same saved layout. */
      .qdms-v341-pair {display:grid;grid-template-columns:minmax(0,var(--qdms-left)) minmax(0,1fr);gap:12px;align-items:start;margin:8px 0 14px;}
      .qdms-v341-cell {min-width:0;overflow-wrap:anywhere;}
      .qdms-v341-cell .qdms-preview-table {width:100%;table-layout:fixed;}
      .qdms-v341-cell img {max-width:100%!important;}
      @media (max-width:600px) {.qdms-v341-pair {grid-template-columns:minmax(0,1fr);}}
    </style>
    <div class="qdms-control-document-body">
    <?php if ($isBlockDocument): ?>
        <?php foreach ($blocks as $blockIndex => $block): ?>
            <?php
                if (!is_array($block)) continue;
                $isSecondOfPair = $pairEnding;
                if ($isSecondOfPair) {
                    echo '</div><div class="qdms-v341-cell">';
                    $pairEnding = false;
                } else {
                    $nextBlock = $blocks[$blockIndex + 1] ?? null;
                    $setting = $blockLayout[(string) ($block['id'] ?? '')] ?? [];
                    $startsPair = is_array($setting) && ($setting['pair'] ?? false) === true
                        && is_array($nextBlock)
                        && ($block['type'] ?? '') !== 'page_break'
                        && ($nextBlock['type'] ?? '') !== 'page_break';
                    if ($startsPair) {
                        $firstWidth = max(25, min(75, (int) ($setting['width'] ?? 50)));
                        echo '<div class="qdms-v341-pair" style="--qdms-left:'.$firstWidth.'%"><div class="qdms-v341-cell">';
                        $pairEnding = true;
                    }
                }
                $type = $block['type'] ?? '';
                $rawValue = $values[$block['id'] ?? ''] ?? '';
                $value = is_scalar($rawValue) || $rawValue === null ? (string) ($rawValue ?? '') : json_encode($rawValue, JSON_UNESCAPED_UNICODE);
            ?>
            <?php if ($type === 'heading'): ?>
                <?php
                    $level = max(1, min(4, (int) ($block['level'] ?? 1)));
                    if ($level > 1) {
                        for ($i = 0; $i < $level - 1; $i++) {
                            if ($counts[$i] === 0) $counts[$i] = 1;
                        }
                    }
                    $counts[$level - 1]++;
                    for ($i = $level; $i < 4; $i++) $counts[$i] = 0;
                    $number = implode('.', array_slice($counts, 0, $level));
                ?>
                <div class="qdms-preview-heading" style="{{ \App\Support\QdmsTypography::inline($block) }}font-weight:{{ $level === 1 ? 700 : 400 }} !important;">{{ $block['number_override'] ?? $number }}. {!! \App\Support\QdmsTextRenderer::render((string) ($block['text'] ?? ''), $referenceMap, $system) !!}</div>
            <?php elseif ($type === 'paragraph'): ?>
                <div class="qdms-preview-p qdms-rich-display" style="{{ \App\Support\QdmsTypography::inline($block) }}">{!! \App\Support\QdmsTextRenderer::render(str_replace(array_column($block['inline_data']['items'] ?? [], 'token'), '', $value), $referenceMap, $system) !!}</div>
            <?php elseif ($type === 'bullet_list' || $type === 'ordered_list'): ?>
                <?php $lineCounts = [0, 0, 0, 0]; ?>
                <div class="qdms-preview-list my-2">
                    <?php foreach (preg_split('/\r\n|\r|\n/', $value) as $line): ?>
                        <?php if (trim($line) !== ''): ?>
                            <?php
                                $depth = min(3, intdiv(strlen($line) - strlen(ltrim($line, ' ')), 2));
                                if ($type === 'ordered_list') {
                                    $lineCounts[$depth]++;
                                    for ($j = $depth + 1; $j < 4; $j++) $lineCounts[$j] = 0;
                                }
                                $bullet = $type === 'ordered_list' ? $lineCounts[$depth].'.' : "\u{2022}";
                            ?>
                            <div style="padding-left:{{ $depth * 20 }}px"><span style="display:inline-block;min-width:24px">{{ $bullet }}</span>{!! \App\Support\QdmsTextRenderer::render(trim($line), $referenceMap, $system) !!}</div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php elseif ($type === 'table'): ?>
                <?php $columns = is_array($block['columns'] ?? null) ? $block['columns'] : []; ?>
                <table class="qdms-preview-table">
                    <thead><tr>
                        <?php foreach ($columns as $column): ?>
                            <th>{!! \App\Support\QdmsTextRenderer::render((string) $column, $referenceMap, $system) !!}</th>
                        <?php endforeach; ?>
                    </tr></thead>
                    <tbody>
                        <?php foreach (preg_split('/\r\n|\r|\n/', $value) as $line): ?>
                            <?php if (trim($line) !== ''): ?>
                                <?php $cells = array_slice(array_pad(array_map('trim', explode('|', $line)), count($columns), ''), 0, count($columns)); ?>
                                <tr>
                                    <?php foreach ($cells as $cell): ?>
                                        <td>{!! \App\Support\QdmsTextRenderer::render($cell, $referenceMap, $system) !!}</td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($type === 'revision_history'): ?>
                <?php
                    $revisionRows = \App\Support\QdmsRevisionHistory::rows($document, $version);
                    $revisionCols = array_slice(array_pad((array)($block['columns'] ?? []),3,''),0,3);
                    $revisionCols = array_map(fn($c, $i) => trim((string)$c) ?: ['Revizyon','Yayın Tarihi','Değişiklik Açıklaması'][$i], $revisionCols, array_keys($revisionCols));
                    $revisionWidth = max(40, min(100, (int)($block['width_percent'] ?? 100)));
                ?>
                <section class="qdms-doc-revision-history my-3" style="max-width:{{ $revisionWidth }}%" aria-label="Dokümana ait revizyon geçmişi">
                  <strong>{{ $block['title'] ?? 'REVİZYON GEÇMİŞİ' }}</strong>
                  <table class="qdms-preview-table mt-2"><thead><tr><th>{{ $revisionCols[0] }}</th><th>{{ $revisionCols[1] }}</th><th>{{ $revisionCols[2] }}</th></tr></thead><tbody>
                  <?php if (!$revisionRows): ?><tr><td colspan="3">Henüz yayımlanmış revizyon bulunmuyor.</td></tr><?php else: ?>
                  <?php foreach ($revisionRows as $row): ?><tr><td>{{ $row['revision'] }}</td><td>{{ $row['date'] }}</td><td>{{ $row['description'] }}</td></tr><?php endforeach; ?>
                  <?php endif; ?>
                  </tbody></table>
                </section>
            <?php elseif ($type === 'image'): ?>
                <?php
                    // Document-owned local bytes only. Never proxy URLs or HTML from records.
                    $imageSrc = null;
                    $imageRawSrc = (string) ($block['src'] ?? '');
                    if (strlen($imageRawSrc) <= 2800000 && preg_match('~^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$~D', $imageRawSrc, $imageMatch)) {
                        $imageBytes = base64_decode($imageMatch[2], true);
                        if ($imageBytes !== false && strlen($imageBytes) <= 2097152 && function_exists('getimagesizefromstring')) {
                            $imageInfo = @getimagesizefromstring($imageBytes);
                            $expectedMime = ['png'=>'image/png','jpeg'=>'image/jpeg','webp'=>'image/webp'][$imageMatch[1]];
                            if (is_array($imageInfo) && ($imageInfo['mime'] ?? '') === $expectedMime) $imageSrc = $imageRawSrc;
                        }
                    }
                    $imageWidth = max(15, min(100, (int) ($block['width_percent'] ?? 70)));
                    $imageAlign = in_array(($block['align'] ?? 'center'), ['left','center','right'], true) ? $block['align'] : 'center';
                ?>
                <?php if ($imageSrc): ?>
                    <figure class="qdms-document-image my-3" style="text-align:{{ $imageAlign }}">
                        <img src="{{ $imageSrc }}" alt="{{ $block['alt'] ?? 'Doküman görseli' }}" loading="lazy" style="display:inline-block;max-width:{{ $imageWidth }}%;height:auto;max-height:680px;object-fit:contain">
                        <?php if (trim((string) ($block['caption'] ?? '')) !== ''): ?>
                            <figcaption class="small text-muted mt-1">{{ $block['caption'] }}</figcaption>
                        <?php endif; ?>
                    </figure>
                <?php else: ?>
                    <div class="alert alert-light border small">Bu sürümde görsel bulunamadı veya görüntüleme için doğrulanamadı. PDF çıktısını ayrıca kontrol edin.</div>
                <?php endif; ?>
            <?php elseif ($type === 'field'): ?>
                <div class="qdms-preview-field"><strong>{{ $block['label'] ?? $block['key'] ?? 'Alan' }}:</strong> <?php if (($block['field_type'] ?? '') === 'checkbox'): ?>{{ $value ? 'Evet' : 'Hayır' }}<?php else: ?>{!! \App\Support\QdmsTextRenderer::render($value, $referenceMap, $system) !!}<?php endif; ?></div>
            <?php elseif ($type === 'divider'): ?>
                <hr>
            <?php elseif ($type === 'page_break'): ?>
                <div class="qdms-preview-pagebreak">- SAYFA SONU -</div>
            <?php endif; ?>
            <?php if ($isSecondOfPair): ?></div></div><?php endif; ?>
        <?php endforeach; ?>
        <?php if ($pairEnding): ?></div></div><?php endif; ?>
    <?php else: ?>
        <div style="white-space:pre-wrap">{{ $content['text'] ?? '' }}</div>
    <?php endif; ?>
    </div>
    <div class="qdms-control-signoffs">
        <div class="qdms-control-footer-title">DOKÜMAN HAZIRLAMA VE YETKİLENDİRME KAYITLARI</div>
        <div class="qdms-control-signoff-grid">
          <?php foreach ($controlSignatures as $signoff): ?>
            <div class="qdms-control-signoff {{ !empty($signoff['completed']) ? 'is-complete' : '' }}">
              <div class="qdms-control-signoff-role">{{ $signoff['label'] }}</div>
              <div class="qdms-control-signoff-name">{{ $signoff['name'] }}</div>
              <div class="qdms-control-signoff-date">
                <?php if (!empty($signoff['completed']) && !empty($signoff['date'])): ?>
                  {{ \Illuminate\Support\Carbon::parse($signoff['date'])->format('d.m.Y H:i') }}
                <?php elseif (!empty($signoff['date'])): ?>
                  Taslak: {{ \Illuminate\Support\Carbon::parse($signoff['date'])->format('d.m.Y H:i') }}
                <?php else: ?>
                  İşlem bekleniyor
                <?php endif; ?>
              </div>
              <?php if (!empty($signoff['note'])): ?><div class="qdms-control-signoff-note">{{ $signoff['note'] }}</div><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="qdms-control-disclaimer">
          <span>MK QDMS Studio · Sürüm #{{ $version->id }} · Taslak iterasyonu {{ $version->draft_iteration }}</span>
          <span>{{ $version->status === 'superseded' ? 'GEÇERSİZ REVİZYON' : ($version->status === 'published' ? 'Kontrollü yayın kaydı' : 'YAYINLANMAMIŞ TASLAK') }}</span>
        </div>
    </div>
</div>
</div></div>
<div class="alert alert-light border small mt-3 no-print">Çıktılar kaydedilmiş sürümden oluşturulur.</div>
<?php if (!$integrityOk): ?>
<div class="alert alert-warning border-warning my-3 no-print" id="qdms-integrity-warning">
    <h6 class="fw-bold mb-2"><i class="bi bi-shield-exclamation"></i> Doküman içerik bütünlüğü doğrulanamadı</h6>
    <p class="mb-2">Kayıt bütünlüğü uyuşmuyor. Yetkili kontrolü gerekiyor.</p>
    <?php if ($canReseal): ?>
      <form method="post" action="{{ route('qdms.documents.integrity.reseal',[$system,$document]) }}" class="bg-white border rounded p-3">
        @csrf
        <input type="hidden" name="expected_version_id" value="{{ $version->id }}">
        <input type="hidden" name="expected_stored_sha256" value="{{ $version->content_sha256 }}">
        <input type="hidden" name="expected_content_sha256" value="{{ $canonicalHash }}">
        <div class="fw-semibold mb-2">Yetkili içerik kontrolü / yeniden mühürleme</div>
        <div class="small text-muted mb-2">İçerik incelenerek gerekçeli doğrulama kaydı oluşturulur.</div>
        <label class="form-label" for="qdms-reseal-reason">İnceleme ve düzeltme gerekçesi</label>
        <textarea id="qdms-reseal-reason" name="reason" class="form-control mb-3" minlength="15" maxlength="2000" required rows="2" placeholder="Örn. Tüm doküman bloklarını, tarihleri ve başlıkları kontrol ettim; eski JSON serileştirme farkı nedeniyle hash yeniden oluşturuluyor."></textarea>
        <label class="d-flex align-items-start gap-2 mb-3">
          <input type="checkbox" name="reviewed" value="1" required class="form-check-input mt-1">
          <span>Bu sürümün <strong>tüm içeriğini</strong> yukarıdaki belge görünümünde inceledim; doğru olduğunu onaylıyorum.</span>
        </label>
        <button type="submit" class="btn btn-warning" onclick="return confirm('İçerik kontrolünü tamamladınız mı? Bu işlem denetim kaydına yazılır.');">Kontrolü kaydet ve bütünlüğü yeniden mühürle</button>
      </form>
    <?php else: ?>
      <p class="mb-0">Düzeltme için KYS yöneticisine başvurun.</p>
    <?php endif; ?>
</div>
<?php endif; ?>
<div class="card my-4" id="qdms-workflow"><div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2"><strong>Doküman İş Akışı</strong><a class="btn btn-sm btn-outline-secondary" href="{{ route('qdms.workflow.settings',$system) }}">Onay yetkilileri</a></div><div class="card-body">
<div class="d-flex flex-wrap gap-2 mb-3">
@foreach(['draft'=>'Taslak','in_review'=>'Kontrol Bekliyor','in_approval'=>'Onay Bekliyor','approved'=>'Yayın Bekliyor','published'=>'Yayınlandı'] as $key=>$label)
<span class="badge {{ ($historical ? $version->status : $document->status) === $key ? 'text-bg-primary' : 'text-bg-light border text-dark' }} p-2">{{ $label }}</span>
@endforeach
</div>
@if($publishedVersion && $publishedVersion->id !== $version->id)
<div class="alert alert-info small">Önceki yayınlanan sürüm: R{{ $publishedVersion->revision_no }} / {{ $publishedVersion->published_at?->format('d.m.Y H:i') }}. Yayınlanmış önceki sürüm korunmaktadır.</div>
@endif
@if($version->status === 'published')<div class="alert alert-success">Bu sürüm {{ $version->published_at?->format('d.m.Y H:i') }} tarihinde yayınlandı.</div>@endif
@if(!$integrityOk && !$historical)<div class="alert alert-warning small no-print">İş akışına devam etmek için önce üstteki içerik bütünlüğü uyarısını çözün.</div>@endif
@foreach(['submit'=>'Kontrole Gönder','review'=>'Kontrolü Tamamla','approve'=>'Onayla','publish'=>'Yayınla','return'=>'Düzeltmeye İade Et'] as $decision=>$caption)
@if($integrityOk && ($canAct[$decision]??false))
<form method="post" action="{{ route('qdms.documents.workflow',[$system,$document,$decision]) }}" class="border rounded p-3 mb-2">
@csrf <input type="hidden" name="expected_version_id" value="{{ $version->id }}">
<div class="d-flex flex-wrap align-items-center gap-2"><strong>{{ $caption }}</strong><input class="form-control flex-grow-1" style="min-width:200px" maxlength="2000" name="comment" placeholder="{{ $decision==='return' ? 'İade gerekçesi (zorunlu)' : 'Açıklama (isteğe bağlı)' }}" @if($decision==='return') required @endif>
<button class="btn btn-sm {{ $decision==='return' ? 'btn-outline-warning' : ($decision==='publish' ? 'btn-success' : 'btn-primary') }}" onclick="return confirm('Bu iş akışı işlemini onaylıyor musunuz?')">{{ $caption }}</button></div></form>
@endif
@endforeach
@if(($version->content['document_meta']['revision_kind'] ?? 'main') === 'content')
<div class="alert alert-info small"><strong>İçerik sürümü:</strong> R{{ str_pad((string)$version->revision_no,2,'0',STR_PAD_LEFT) }} / İ{{ str_pad((string)($version->content['document_meta']['content_revision']??0),2,'0',STR_PAD_LEFT) }}. Ana revizyon sabittir. Yayın tarihi resmî onay sonrasında belirlenir.</div>
@endif
@if($canAct['revise']??false)
<form method="post" action="{{ route('qdms.documents.revise',[$system,$document]) }}" class="border rounded p-3 mb-3">
@csrf <input type="hidden" name="expected_version_id" value="{{ $version->id }}">
<label class="form-label fw-semibold">Kontrollü Yeni Sürüm Başlat</label>
@php $hasContentSource = !empty($version->content['source_bindings']) || is_array($version->content['live_register'] ?? null); @endphp
<div class="d-flex flex-wrap align-items-center gap-3 mb-2">
@if($hasContentSource)
<label class="form-check"><input class="form-check-input" type="radio" name="revision_kind" value="content" checked> İçerik revizyonu (R{{ str_pad((string)$version->revision_no,2,'0',STR_PAD_LEFT) }} / İ{{ str_pad((string)((int)($version->content['document_meta']['content_revision']??0)+1),2,'0',STR_PAD_LEFT) }})</label>
@endif
<label class="form-check"><input class="form-check-input" type="radio" name="revision_kind" value="main" @if(!$hasContentSource) checked @endif> Ana doküman revizyonu (R{{ str_pad((string)($version->revision_no+1),2,'0',STR_PAD_LEFT) }} / İ00)</label>
</div>
<div class="d-flex gap-2 flex-wrap"><input class="form-control flex-grow-1" style="min-width:240px" name="reason" required minlength="5" maxlength="2000" placeholder="Revizyon gerekçesi (zorunlu)"><button class="btn btn-outline-primary">Gerekçeli Yeni Taslak Aç</button></div>
<p class="small text-muted mt-2 mb-0">İçerik revizyonunda yalnızca bağlı kaynak verisi değerlendirilir; ana revizyon numarası sabit kalır. Resmi tarih onaylı yayın tarihinde oluşur.</p>
</form>
@endif
@if($workflowHistory->count())<details class="mt-3"><summary class="fw-semibold" role="button">İşlem Geçmişi ({{ $workflowHistory->count() }})</summary><table class="table table-sm mt-2"><thead><tr><th>Tarih</th><th>İşlem</th><th>Kullanıcı</th><th>Açıklama</th></tr></thead><tbody>
@foreach($workflowHistory as $history)<tr><td>{{ $history->acted_at }}</td><td>{{ \App\Support\QdmsUi::decision($history->decision) }}</td><td>{{ $history->actor_name ?: (json_decode($history->metadata ?? '{}',true)['actor_name'] ?? ('Kullanıcı #'.$history->actor_user_id)) }}</td><td>{{ $history->comment }}</td></tr>@endforeach
</tbody></table></details>@endif
</div></div>
@endsection
