<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $docNo }} - R{{ str_pad((string) $version->revision_no, 2, '0', STR_PAD_LEFT) }} | MK QDMS Studio</title>
<style>{!! $printCss !!}</style>
</head>
@php
    $isPublished = in_array($version->status, ['published','superseded'], true) && !empty($version->published_at);
    $isObsolete = $version->status === 'superseded';
    $labels = [
        'draft' => 'TASLAK', 'in_review' => 'KONTROLDE',
        'in_approval' => 'ONAYDA', 'approved' => 'YAYIN BEKLİYOR',
        'published' => 'YAYINLANDI', 'superseded' => 'GEÇERSİZ REVİZYON',
    ];
    $status = $labels[$version->status] ?? strtoupper((string) $version->status);
    $dateLabel = static function ($value) {
        if (!$value) return '—';
        $time = strtotime((string) $value);
        return $time ? date('d.m.Y', $time) : '—';
    };
    $counts = [0,0,0,0];
@endphp
<body class="{{ $pdfMode ? 'qdms-pdf' : 'qdms-browser-print' }}">
@if(!$pdfMode)
<div class="qdms-print-toolbar">
  <div><strong>MK QDMS Studio — Kontrollü çıktı</strong><span> Belge sürümü #{{ $version->id }}</span></div>
  <div class="qdms-print-actions">
    @if($isArchived)<a href="{{route('qdms.documents.archived',[$system,$document->id])}}">Arşive dön</a>@else<a href="{{ route('qdms.documents.versions.show',[$system,$document,$version]) }}">Dokümana dön</a>@endif
    @if($integrityOk)
    <a href="{{ $isArchived ? route('qdms.documents.archived.pdf',[$system,$document->id,$version->id]) : route('qdms.documents.export.pdf',[$system,$document,$version]) }}">PDF indir</a>
    @endif
    <button type="button" onclick="window.print()">Yazdır / PDF kaydet</button>
  </div>
</div>
@if(session('qdms_export_error'))<div class="qdms-print-alert is-error">{{ session('qdms_export_error') }}</div>@endif
@if(session('qdms_export_info'))<div class="qdms-print-alert is-info">{{ session('qdms_export_info') }}</div>@endif

@endif

<header class="qdms-print-header">
  <table class="qdms-identity" cellspacing="0" cellpadding="0">
    <tr>
      <td class="qdms-brand-cell">
        @if($logoDataUri)<img class="qdms-logo" src="{{ $logoDataUri }}" alt="Kurum logosu">@else<span class="qdms-logo-placeholder">QDMS</span>@endif
      </td>
      <td class="qdms-title-cell"><div class="qdms-form-title">{{ $docTitle }}</div></td>
      <td class="qdms-id-cell">
        <div><span>DOKÜMAN NO</span><strong>{{ $docNo }}</strong></div>
        <div><span>YAYIN TARİHİ</span><strong>{{ $isPublished ? $dateLabel($version->published_at) : '—' }}</strong></div>
        <div><span>REVİZYON NO</span><strong>R{{ str_pad((string) $version->revision_no, 2, '0', STR_PAD_LEFT) }}</strong></div>
        <div><span>REVİZYON TARİHİ</span><strong>{{ $dateLabel($metadata['revision_date'] ?? null) }}</strong></div>
      </td>
    </tr>
  </table>
</header>

<footer class="qdms-print-footer">
  <span>{{ $docNo }} · R{{ str_pad((string) $version->revision_no, 2, '0', STR_PAD_LEFT) }}</span>
  <span>{{ $isArchived ? 'ARŞİV KOPYASI' : ($isPublished ? 'Kontrollü nüsha' : 'Taslak nüsha') }}</span>
</footer>

<main class="qdms-print-main">
  @if(!$integrityOk)
  <div class="qdms-integrity-banner">UYARI — BU SÜRÜMÜN İÇERİK BÜTÜNLÜĞÜ DOĞRULANAMADI. RESMÎ BELGE OLARAK KULLANMAYIN.</div>
  @elseif($isArchived)
  <div class="qdms-obsolete-banner">ARŞİV KOPYASI — KULLANIM DIŞI</div>
  @elseif($isObsolete)
  <div class="qdms-obsolete-banner">GEÇERSİZ REVİZYON — GÜNCEL SÜRÜMÜ QDMS ÜZERİNDEN DOĞRULAYIN</div>
  @elseif(!$isPublished)
  <div class="qdms-draft-banner">{{ $status }} — YAYINLANMAMIŞ DOKÜMAN TASLAĞI</div>
  @endif

  <article class="qdms-print-article">
  <?php if ($isBlockDocument): ?>
    <?php foreach ($blocks as $block): ?>
      <?php
        if (!is_array($block)) continue;
        $type = (string) ($block['type'] ?? '');
        $raw = $values[$block['id'] ?? ''] ?? '';
        $value = (is_scalar($raw) || $raw === null) ? (string) ($raw ?? '') : json_encode($raw, JSON_UNESCAPED_UNICODE);
      ?>
      <?php if ($type === 'heading'): ?>
        <?php
          $level = max(1, min(4, (int) ($block['level'] ?? 1)));
          if ($level > 1) {
              for ($i = 0; $i < $level - 1; $i++) if ($counts[$i] === 0) $counts[$i] = 1;
          }
          $counts[$level - 1]++;
          for ($i = $level; $i < 4; $i++) $counts[$i] = 0;
          $number = implode('.', array_slice($counts, 0, $level));
        ?>
        <div class="qdms-heading qdms-heading-{{ $level }}" style="{{ \App\Support\QdmsTypography::inline($block) }}">{{ $block['number_override'] ?? $number }}. {{ $block['text'] ?? '' }}</div>
      <?php elseif ($type === 'paragraph'): ?>
        <div class="qdms-paragraph" style="{{ \App\Support\QdmsTypography::inline($block) }}{{ str_contains($value, '@') && (\App\Support\QdmsTypography::normalize($block['style'] ?? null)['align'] === 'justify') ? 'text-align:left;' : '' }}">{!! \App\Support\QdmsTextRenderer::render($value, $referenceMap, $system) !!}</div>
      <?php elseif ($type === 'bullet_list' || $type === 'ordered_list'): ?>
        <?php
          $lineCounts = [0,0,0,0];
          $sourceLines = array_values(array_filter(preg_split('/\r\n|\r|\n/', $value), static fn($s) => trim($s) !== ''));
          // Imported procedure text containing its own clause numbers is not a numbered list.
          $importedProse = $type === 'ordered_list' && count($sourceLines) >= 18
            && preg_match('/(?:^|\n)\s*(?:[0-9]+\.){2,}|Dokuman No\s*:/iu', $value);
        ?>
        <div class="qdms-list">
          <?php foreach (preg_split('/\r\n|\r|\n/', $value) as $line): ?>
            <?php if (trim($line) !== ''): ?>
              <?php
                $depth = min(3, intdiv(strlen($line) - strlen(ltrim($line, ' ')), 2));
                if ($type === 'ordered_list') {
                    $lineCounts[$depth]++;
                    for ($i = $depth + 1; $i < 4; $i++) $lineCounts[$i] = 0;
                }
                $bullet = $type === 'ordered_list' ? $lineCounts[$depth].'.' : '•';
              ?>
              <?php if ($importedProse): ?>
                <div class="qdms-long-source-line">{!! \App\Support\QdmsTextRenderer::render(trim($line), $referenceMap, $system) !!}</div>
              <?php else: ?>
                <div class="qdms-list-line" style="padding-left: {{ $depth * 18 }}px"><span class="qdms-list-bullet">{{ $bullet }}</span> {!! \App\Support\QdmsTextRenderer::render(trim($line), $referenceMap, $system) !!}</div>
              <?php endif; ?>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      <?php elseif ($type === 'table'): ?>
        <?php $columns = is_array($block['columns'] ?? null) ? $block['columns'] : []; ?>
        <?php if (count($columns)): ?>
        <table class="qdms-data-table" cellspacing="0" cellpadding="0">
          <thead><tr><?php foreach ($columns as $column): ?><th>{{ $column }}</th><?php endforeach; ?></tr></thead>
          <tbody>
            <?php foreach (preg_split('/\r\n|\r|\n/', $value) as $line): ?>
              <?php if (trim($line) !== ''): ?>
                <?php $cells = array_slice(array_pad(array_map('trim', explode('|', $line)), count($columns), ''), 0, count($columns)); ?>
                <tr><?php foreach ($cells as $cell): ?><td>{{ $cell }}</td><?php endforeach; ?></tr>
              <?php endif; ?>
            <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      <?php elseif ($type === 'field'): ?>
        <div class="qdms-field"><strong>{{ $block['label'] ?? $block['key'] ?? 'Alan' }}:</strong> <?php if (($block['field_type'] ?? '') === 'checkbox'): ?>{{ $value ? 'Evet' : 'Hayır' }}<?php else: ?>{!! \App\Support\QdmsTextRenderer::render($value, $referenceMap, $system) !!}<?php endif; ?></div>
      <?php elseif ($type === 'divider'): ?>
        <hr class="qdms-divider">
      <?php elseif ($type === 'page_break'): ?>
        <div class="qdms-page-break"></div>
      <?php endif; ?>
    <?php endforeach; ?>
  <?php else: ?>
    <div class="qdms-plain-text">{{ $content['text'] ?? '' }}</div>
  <?php endif; ?>
  </article>

  <section class="qdms-signatures" @if($pdfMode) style="display:none" @endif>
    <h3>HAZIRLAMA VE ONAY KAYITLARI</h3>
    <table class="qdms-signoff-table" cellspacing="0" cellpadding="0"><tr>
      <?php foreach ($signatures as $signature): ?>
        <td>
          <strong class="qdms-sign-role">{{ $signature['label'] }}</strong>
          <span class="qdms-sign-name">{{ $signature['name'] }}</span>
          <span class="qdms-sign-date">
            <?php if (!empty($signature['completed']) && !empty($signature['date'])): ?>
              {{ \Illuminate\Support\Carbon::parse($signature['date'])->format('d.m.Y H:i') }}
            <?php elseif (!empty($signature['date'])): ?>
              Taslak: {{ \Illuminate\Support\Carbon::parse($signature['date'])->format('d.m.Y H:i') }}
            <?php else: ?>İşlem bekleniyor<?php endif; ?>
          </span>
        </td>
      <?php endforeach; ?>
    </tr></table>
    <p class="qdms-copy-warning">Basılı veya dosya olarak dışa aktarılmış kopyanın güncelliği MK QDMS Studio'daki geçerli yayın kaydından doğrulanmalıdır. Bu dokümanın elektronik onay bilgileri sistem işlem kayıtlarından alınır.</p>
  </section>
</main>
</body>
</html>
