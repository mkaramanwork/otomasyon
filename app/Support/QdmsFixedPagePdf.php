<?php

namespace App\Support;

/**
 * QDMS controlled-document PDF compositor.
 *
 * Each content line and table row is measured and placed within an explicit A4
 * safe rectangle; no CSS @page or absolute HTML decoration is involved.
 * Existing document content, revision records and approval data are read-only.
 * Requires only the Dompdf already installed in the Laravel application.
 */
final class QdmsFixedPagePdf
{
    private object $canvas;
    private object $fonts;
    private array $data;
    private ?string $logoPath;
    private int $page = 1;
    private int $pagesLimit = 200;
    private float $x0 = 46.0;
    private float $x1;
    private float $width;
    private float $pageHeight;
    private float $y = 135.0;
    private array $headingCounts = [0, 0, 0, 0];
    private array $dark = [0.14, 0.23, 0.33];
    private array $blue = [0.10, 0.29, 0.44];
    private array $muted = [0.39, 0.47, 0.54];
    private array $border = [0.73, 0.79, 0.83];
    private int $contentLines = 0;
    private float $maxContentY = 0.0;
    private array $temporaryImages = [];

    public function __construct(object $canvas, object $fonts, array $data, ?string $logoPath = null)
    {
        $this->canvas = $canvas;
        $this->fonts = $fonts;
        $this->data = $data;
        $this->logoPath = $logoPath;
        $this->pageHeight = (float) $canvas->get_height();
        $this->x1 = (float) $canvas->get_width() - 46.0;
        $this->width = $this->x1 - $this->x0;
        if ($this->width < 450 || $this->pageHeight < 590) {
            throw new \RuntimeException('QDMS PDF sayfa olculeri gecersiz.');
        }
    }

    public function __destruct()
    {
        foreach ($this->temporaryImages as $path) {
            if (is_string($path) && is_file($path)) @unlink($path);
        }
    }

    public function render(): array
    {
        $this->drawHeader();
        $this->statusLabel();

        $content = is_array($this->data['content'] ?? null) ? $this->data['content'] : [];
        if (!empty($this->data['isBlockDocument'])) {
            $blocks = is_array($this->data['blocks'] ?? null) ? $this->data['blocks'] : [];
            $values = is_array($this->data['values'] ?? null) ? $this->data['values'] : [];
            $layout = is_array($content['block_layout'] ?? null) ? $content['block_layout'] : [];
            $count = count($blocks);
            for ($i = 0; $i < $count; $i++) {
                $block = $blocks[$i];
                if (!is_array($block)) continue;
                $setting = $layout[(string) ($block['id'] ?? '')] ?? [];
                $next = $blocks[$i + 1] ?? null;
                if (is_array($setting) && ($setting['pair'] ?? false) === true && is_array($next)
                    && ($block['type'] ?? '') !== 'page_break' && ($next['type'] ?? '') !== 'page_break'
                    && $this->renderPairedBlocks($block, $next, $values, (int) ($setting['width'] ?? 50))) {
                    $i++;
                    continue;
                }
                if (($block['type']??'')==='heading' && is_array($next) && ($next['type']??'')==='table') $this->ensureSpace(110);
                $this->renderContentBlock($block, $values);
            }
        } else {
            $this->paragraph((string) ($content['text'] ?? ''), $this->style([]));
        }

        if (empty($this->data['derived_label'])) {
            $this->ensureSpace(85.0);
            $this->drawFirstPageSignatures();
        }
        $self = $this;
        $this->canvas->page_script(function ($page, $pages, $canvas, $fontMetrics) use ($self) {
            $self->footer((int) $page, (int) $pages, $canvas);
        });
        return [
            'pages_drawn' => $this->page,
            'content_lines' => $this->contentLines,
            'max_content_y' => round($this->maxContentY, 1),
        ];
    }

    /**
     * Draw one saved-layout pair in two adjacent A4 regions.
     * Overlong pairs gracefully remain vertical so neither column crosses pages.
     */
    private function renderPairedBlocks(array $left, array $right, array $values, int $leftPercent): bool
    {
        $leftPercent = max(25, min(75, $leftPercent));
        $gap = 13.0;
        $leftWidth = ($this->width - $gap) * $leftPercent / 100.0;
        $rightWidth = $this->width - $gap - $leftWidth;
        // Wide tables use the full page instead of a narrow paired region.
        foreach ([[$left,$leftWidth],[$right,$rightWidth]] as [$candidate,$available]) {
            if (($candidate['type']??'')==='table' && count($candidate['columns']??[])>max(1,(int)floor($available/40))) return false;
        }
        $maxHeight = max(
            $this->estimateBlockHeight($left, $values, $leftWidth),
            $this->estimateBlockHeight($right, $values, $rightWidth)
        );
        // In an overlong pair, fall back to vertically sequenced blocks (no clipping).
        if ($maxHeight + 20 > $this->bottom() - 145.0) return false;
        if ($this->y + $maxHeight + 20 > $this->bottom()) $this->newPage();

        $savedX0 = $this->x0;
        $savedX1 = $this->x1;
        $savedWidth = $this->width;
        $startY = $this->y;
        $endY = $startY;
        $page = $this->page;
        try {
            $this->x1 = $savedX0 + $leftWidth;
            $this->width = $leftWidth;
            $this->renderContentBlock($left, $values);
            $endY = max($endY, $this->y);

            $this->x0 = $savedX0 + $leftWidth + $gap;
            $this->x1 = $savedX1;
            $this->width = $rightWidth;
            $this->y = $startY;
            $this->renderContentBlock($right, $values);
            $endY = max($endY, $this->y);
        } finally {
            $this->x0 = $savedX0;
            $this->x1 = $savedX1;
            $this->width = $savedWidth;
            $this->y = $endY;
        }
        // Height estimates reserve enough vertical room before drawing the pair.
        if ($this->page !== $page) {
            throw new \RuntimeException('QDMS yan yana PDF satırı sayfayı aştı; önce genişlikleri veya içerik uzunluğunu azaltın.');
        }
        $this->y += 4.0;
        return true;
    }

    /** Conservative estimate; use a sequential layout for blocks too tall for one page. */
    private function estimateBlockHeight(array $block, array $values, float $columnWidth): float
    {
        $type = (string) ($block['type'] ?? '');
        $raw = $values[(string) ($block['id'] ?? '')] ?? '';
        $value = is_scalar($raw) || $raw === null ? (string) ($raw ?? '') : '';
        $style = $this->style($block);
        $size = $style['size'];
        $usable = max(25.0, $columnWidth * (empty($block['style']['full_width']) && array_key_exists('full_width', (array) ($block['style'] ?? [])) ? .85 : 1));
        if ($type === 'paragraph' || $type === 'heading' || $type === 'field') {
            $text = $type === 'heading' ? (string) ($block['text'] ?? '') : ($type === 'field' ? (string) ($block['label'] ?? '') . ': ' . $value : $value);
            if ($type === 'paragraph') $text = str_replace(array_column($block['inline_data']['items'] ?? [], 'token'), '', $text);
            $text = preg_replace('/\*\*|__|(?<!\*)\*(?!\*)/u', '', $text) ?? $text;
            $lines = $this->wrap(strip_tags($text), $this->font(), $size, $usable);
            return max(22.0, (count($lines) + 4) * $size * 1.55 + 22);
        }
        if ($type === 'table') {
            $cols = max(1, count($block['columns'] ?? []));
            $rows = array_filter(preg_split('/\R/u', $value) ?: [], fn($x) => trim($x) !== '');
            $cellWidth = max(12.0, $columnWidth / $cols - 10);
            $size = $cols > 8 ? 6.1 : ($cols > 5 ? 7.0 : 8.0);
            $height = 43.0;
            foreach ($rows as $row) {
                $parts = explode('|', $row);
                $maxLines = 1;
                foreach ($parts as $part) $maxLines = max($maxLines, count($this->wrap(trim($part), $this->font(), $size, $cellWidth)));
                $height += max(18.0, $maxLines * $size * 1.5 + 8) + 5;
                if ($height > 560) break;
            }
            return $height + 30;
        }
        if ($type === 'revision_history') return 170.0;
        if ($type === 'image') return 400.0;
        if ($type === 'flowchart') return 55.0 + 55.0 * count($block['nodes'] ?? []);
        if ($type === 'ordered_list' || $type === 'bullet_list') {
            return max(30.0, (substr_count($value, "\n") + 2) * $size * 2.5 + strlen($value) / max(12.0, $usable/4.8) * $size * 1.6 + 25);
        }
        return 25.0;
    }

    /** Renders one block without altering document version or workflow state. */
    private function renderContentBlock(array $block, array $values): void
    {
                $type = (string) ($block['type'] ?? '');
                $id = (string) ($block['id'] ?? '');
                $raw = $values[$id] ?? '';
                $value = is_scalar($raw) || $raw === null ? (string) ($raw ?? '') : json_encode($raw, JSON_UNESCAPED_UNICODE);
                $value = $this->visibleText((string) $value);
                $style = $this->style($block);
                if ($type === 'heading') {
                    $this->heading($block, $style);
                } elseif ($type === 'paragraph') {
                    $this->richParagraph(str_replace(array_column($block['inline_data']['items'] ?? [], 'token'), '', (string) ($raw ?? '')), $style);
                } elseif ($type === 'bullet_list' || $type === 'ordered_list') {
                    $this->listing($value, $type === 'ordered_list', $style);
                } elseif ($type === 'table') {
                    $this->table($block, $value);
                } elseif ($type === 'revision_history') {
                    $this->renderRevisionHistory($block);
                } elseif ($type === 'image') {
                    $this->documentImage($block);
                } elseif ($type === 'flowchart') {
                    $this->documentFlowchart($block);
                } elseif ($type === 'field') {
                    $label = trim((string) ($block['label'] ?? $block['key'] ?? 'Alan'));
                    if (($block['field_type'] ?? '') === 'checkbox') $value = $value ? 'Evet' : 'Hayır';
                    $this->paragraph($label . ': ' . $value, $style);
                } elseif ($type === 'divider') {
                    $this->ensureSpace(10);
                    $this->canvas->line($this->x0, $this->y, $this->x1, $this->y, $this->border, .5);
                    $this->y += 11;
                } elseif ($type === 'page_break') {
                    $this->newPage();
                }
    }

    private function font(bool $bold = false, bool $italic = false, string $family = 'DejaVu Sans'): string
    {
        $face = $italic ? ($bold ? 'bold_italic' : 'italic') : ($bold ? 'bold' : 'normal');
        return (string) $this->fonts->getFont($family, $face);
    }

    private function style(array $block): array
    {
        $s = is_array($block['style'] ?? null) ? $block['style'] : [];
        return [
            'size' => max(8.0, min(24.0, (float) ($s['size'] ?? 9.3))),
            'align' => in_array(($s['align'] ?? 'left'), ['left','center','right','justify'], true) ? ($s['align'] ?? 'left') : 'left',
            'family' => in_array(($s['font'] ?? ''), ['Times New Roman','Georgia'], true) ? 'DejaVu Serif' : 'DejaVu Sans',
            'width' => empty($s['full_width']) && array_key_exists('full_width', $s) ? $this->width * .85 : $this->width,
        ];
    }

    private function bottom(): float
    {
        // Approval band is drawn after the final content block.
        return $this->pageHeight - 71.89;
    }

    private function ensureSpace(float $points): void
    {
        if ($this->y + $points > $this->bottom()) $this->newPage();
    }

    private function newPage(): void
    {
        if ($this->page >= $this->pagesLimit) throw new \RuntimeException('Dokuman PDF sayfa sinirina ulasti.');
        $this->canvas->new_page();
        $this->page++;
        $this->y = 135.0;
        $this->drawHeader();
    }

    private function drawHeader(): void
    {
        $c = $this->canvas;
        $left = $this->x0;
        $right = $this->x1;
        $metaX = $right - 149;
        $logoX = $left + 86;
        $c->rectangle($left, 24, $this->width, 87, $this->border, .7);
        $c->line($logoX, 24, $logoX, 111, $this->border, .7);
        $c->line($metaX, 24, $metaX, 111, $this->border, .7);

        if ($this->logoPath && is_file($this->logoPath)) {
            try {
                $dimensions = function_exists('getimagesize') ? @getimagesize($this->logoPath) : false;
                $ratio = $dimensions && !empty($dimensions[1]) ? $dimensions[0] / $dimensions[1] : 1.0;
                $ww = $ratio >= 1 ? 69 : min(69, 65 * $ratio);
                $hh = $ratio >= 1 ? min(65, 69 / $ratio) : 65;
                $c->image($this->logoPath, $left + (86-$ww)/2, 30 + (75-$hh)/2, $ww, $hh);
            } catch (\Throwable $e) {
                $c->text($left+22, 72, 'QDMS', $this->font(true), 12, $this->blue);
            }
        } else {
            $c->text($left+22, 72, 'QDMS', $this->font(true), 12, $this->blue);
        }

        $title = trim((string) ($this->data['docTitle'] ?? 'DOKUMAN'));
        $titleFont = $this->font(true);
        $titleWidth = $metaX - $logoX - 20;
        $lines = $this->wrap($title, $titleFont, 9.2, $titleWidth);
        if (count($lines) > 4) $lines = array_slice($lines, 0, 4);
        $blockHeight = count($lines) * 13;
        $ty = 66 - $blockHeight/2;
        foreach ($lines as $line) {
            $w = $this->measure($line, $titleFont, 9.2);
            $c->text($logoX + ($metaX-$logoX-$w)/2, $ty, $line, $titleFont, 9.2, $this->blue);
            $ty += 13;
        }

        $revision = 'R' . str_pad((string) ($this->data['version']->revision_no ?? 0), 2, '0', STR_PAD_LEFT);
        $contentRev = (int) (($this->data['content']['document_meta']['content_revision'] ?? 0));
        $revision .= ' / İ' . str_pad((string)$contentRev, 2, '0', STR_PAD_LEFT);
        $revisionDate = $this->date($this->data['metadata']['revision_date'] ?? null);
        if ($revisionDate === '—' && in_array((string)($this->data['version']->status ?? ''), ['published','superseded'],true)) {
            $revisionDate = $this->date($this->data['version']->published_at ?? null);
        }
        $published = in_array((string) ($this->data['version']->status ?? ''), ['published', 'superseded'], true)
            ? $this->date($this->data['version']->published_at ?? null) : '—';
        $meta = [
            ['Doküman No', (string) ($this->data['docNo'] ?? '')],
            ['Yayın Tarihi', $published],
            ['Revizyon No', $revision],
            ['Revizyon Tarihi', $revisionDate],
        ];
        foreach ($meta as $i => [$name, $value]) {
            $y = 31 + $i * 21;
            if ($i > 0) $c->line($metaX, $y - 5, $right, $y - 5, $this->border, .5);
            $c->text($metaX+6, $y, $name, $this->font(), 6.8, $this->muted);
            $value = $this->fit($value, $this->font(true), 7.3, 70);
            $c->text($metaX+79, $y, $value, $this->font(true), 7.3, $this->dark);
        }
    }

    private function drawFirstPageSignatures(): void
    {
        $c = $this->canvas;
        $top = $this->y + 8.0;
        $h = 75.0;
        $c->rectangle($this->x0, $top, $this->width, $h, $this->border, .65);
        $cell = $this->width / 3;
        $signatures = is_array($this->data['signatures'] ?? null) ? $this->data['signatures'] : [];
        foreach (['submit'=>'Hazırlayan', 'review'=>'Kontrol Eden', 'approve'=>'Onaylayan'] as $idx => $label) {
            // Foreach keys are role codes, not numerical indexes.
            $n = array_search($idx, ['submit','review','approve'], true);
            $n = $n === false ? 0 : $n;
            $x = $this->x0 + $n * $cell;
            if ($n > 0) $c->line($x, $top, $x, $top+$h, $this->border, .65);
            $sign = $signatures[$idx] ?? $signatures[$n] ?? [];
            $c->text($x+7, $top+8, $label, $this->font(true), 8, $this->blue);
            $name = $this->fit((string) ($sign['name'] ?? 'Bekleniyor'), $this->font(), 7.6, $cell-14);
            $c->text($x+7, $top+31, $name, $this->font(), 7.6, $this->dark);
            $date = !empty($sign['completed']) && !empty($sign['date']) ? $this->dateTime($sign['date']) : 'İşlem bekleniyor';
            $c->text($x+7, $top+51, $date, $this->font(), 7, $this->muted);
        }
    }

    private function statusLabel(): void
    {
        $version = $this->data['version'];
        $label = '';
        if (!empty($this->data['derived_label'])) $label = 'DİNAMİK ÇIKTI - '.$this->data['derived_label'].' - AYRI ONAYLANMIŞ SÜRÜM DEĞİL';
        elseif (!empty($this->data['isArchived'])) $label = 'ARŞİV KOPYASI - KULLANIM DIŞI';
        elseif (($version->status ?? '') === 'superseded') $label = 'GEÇERSİZ REVİZYON - YENİ SÜRÜMÜ KONTROL EDİN';
        elseif (!in_array(($version->status ?? ''), ['published'], true)) $label = 'TASLAK / KONTROLDE - YAYINLANMAMIŞ SÜRÜM';
        if ($label !== '') {
            $this->canvas->text($this->x0, $this->y, $label, $this->font(true), 7.5, [0.57,0.32,0.13]);
            $this->y += 23;
        }
    }

    private function footer(int $page, int $pages, object $canvas): void
    {
        $y = $this->pageHeight - 43;
        $canvas->line($this->x0, $y, $this->x1, $y, $this->border, .5);
        $version = $this->data['version'];
        $rev = 'R' . str_pad((string) ($version->revision_no ?? 0), 2, '0', STR_PAD_LEFT) . ' / İ' . str_pad((string)((int)($this->data['content']['document_meta']['content_revision']??0)),2,'0',STR_PAD_LEFT);
        $canvas->text($this->x0, $y + 12, (string) ($this->data['docNo'] ?? '') . '  ·  ' . $rev . (!empty($this->data['derived_label'])?' · DİNAMİK ÇIKTI':''),
            $this->font(), 7, $this->muted);
        $pageText = 'Sayfa ' . $page . ' / ' . $pages;
        $canvas->text($this->x1 - $this->measure($pageText, $this->font(), 8), $y+12,
            $pageText, $this->font(), 8, $this->dark);
    }

    private function heading(array $block, array $style): void
    {
        $level = max(1, min(4, (int) ($block['level'] ?? 1)));
        if ($level > 1) {
            for ($i=0; $i<$level-1; $i++) if ($this->headingCounts[$i] === 0) $this->headingCounts[$i] = 1;
        }
        $this->headingCounts[$level-1]++;
        for ($i=$level; $i<4; $i++) $this->headingCounts[$i] = 0;
        $number = trim((string) ($block['number_override'] ?? ''), '. ');
        if ($number === '') $number = implode('.', array_slice($this->headingCounts, 0, $level));
        $title = trim((string) ($block['text'] ?? ''));
        $title = preg_replace('/^\s*\d+(?:\.\d+)*\.?\s+/u', '', $title) ?? $title;
        $size = isset($block['style']['size']) ? $style['size'] : [1=>12.5,2=>11,3=>10,4=>9.5][$level];
        if ($level > 1) {
            $this->y += 7;
            $this->richParagraph($number . '. ' . $title, [
                'size' => $size, 'align' => $style['align'],
                'family' => $style['family'], 'width' => $style['width'],
            ]);
            return;
        }
        // Level 1 stays bold; avoid printing raw ** markup in PDF headings.
        $title = preg_replace('/\*\*([^*]+)\*\*/u', '$1', $title) ?? $title;
        $font = $this->font(true);
        $lines = $this->wrap($number . '. ' . $title, $font, $size, $style['width']);
        $lineHeight = $size * 1.50;
        $space = ($level === 1 ? 12 : 7) + count($lines) * $lineHeight + 8;
        $this->ensureSpace($space);
        $this->y += $level === 1 ? 12 : 7;
        foreach ($lines as $line) {
            $this->ensureSpace($lineHeight);
            $this->textLine($line, $font, $size, $style['align'], $style['width'], $this->blue);
            $this->y += $lineHeight;
        }
        if ($level === 1) {
            $this->canvas->line($this->x0, $this->y + 1, $this->x1, $this->y + 1, [0.84,0.88,0.91], .4);
        }
        $this->y += 7;
    }

    /** Preserve inline **bold**, *italic* and __underlined__ spans when drawing paragraphs. */
    private function richParagraph(string $source, array $style): void
    {
        if (trim($source) === '') return;
        $refs = is_array($this->data['referenceMap'] ?? null) ? $this->data['referenceMap'] : [];
        $source = preg_replace_callback('/@\{([1-9]\d{0,17})\}/', static function ($m) use ($refs) {
            $ref = $refs[(int) $m[1]] ?? null;
            return $ref ? '@' . ($ref['doc_no'] ?? '') . ' - ' . ($ref['title'] ?? '') : '@' . $m[1];
        }, $source) ?? $source;
        $source = preg_replace('~<br\s*/?>~i', "\n", $source) ?? $source;
        $source = html_entity_decode(strip_tags($source), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $chunks = preg_split('/(\*\*[^*\r\n]+\*\*|__[^_\r\n]+__|(?<!\*)\*[^*\r\n]+\*(?!\*))/u',
            $source, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$source];
        $size = $style['size'];
        $height = $size * 1.52;
        $fontFor = fn(bool $b, bool $i) => $this->font($b, $i, $style['family']);
        $runs = [];
        $lineWidth = 0.0;
        $flush = function () use (&$runs, &$lineWidth, $size, $height, $style, $fontFor): void {
            if (!$runs) return;
            $this->ensureSpace($height);
            $x = $this->x0;
            if ($style['align'] === 'center') $x += max(0, ($style['width']-$lineWidth)/2);
            if ($style['align'] === 'right') $x += max(0, $style['width']-$lineWidth);
            foreach ($runs as $run) {
                $font = $fontFor($run['bold'], $run['italic']);
                $this->canvas->text($x, $this->y, $run['text'], $font, $size, $this->dark);
                if ($run['underline']) $this->canvas->line($x, $this->y+$size*1.26, $x+$run['width'], $this->y+$size*1.26, $this->dark, .45);
                $x += $run['width'];
            }
            $this->contentLines++;
            $this->maxContentY = max($this->maxContentY, $this->y+$height);
            $this->y += $height;
            $runs = [];
            $lineWidth = 0.0;
        };
        foreach ($chunks as $chunk) {
            if ($chunk === '') continue;
            $bold = str_starts_with($chunk, '**') && str_ends_with($chunk, '**');
            $underline = !$bold && str_starts_with($chunk, '__') && str_ends_with($chunk, '__');
            $italic = !$bold && !$underline && str_starts_with($chunk, '*') && str_ends_with($chunk, '*');
            if ($bold || $underline) $chunk = substr($chunk, 2, -2);
            elseif ($italic) $chunk = substr($chunk, 1, -1);
            $font = $fontFor($bold, $italic);
            foreach (preg_split('/(\R)/u', $chunk, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$chunk] as $piece) {
                if (preg_match('/^\R$/u', $piece)) { $flush(); continue; }
                $words = preg_split('/\s+/u', trim($piece)) ?: [];
                foreach ($words as $word) {
                    if ($word === '') continue;
                    $space = $runs ? ' ' : '';
                    $w = $this->measure($space . $word, $font, $size);
                    if ($runs && $lineWidth + $w > $style['width']) {
                        $flush();
                        $space = '';
                        $w = $this->measure($word, $font, $size);
                    }
                    if ($w > $style['width']) {
                        foreach (preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($word) as $char) {
                            $cw = $this->measure($char,$font,$size);
                            if ($runs && $lineWidth + $cw > $style['width']) $flush();
                            $runs[] = ['text'=>$char,'width'=>$cw,'bold'=>$bold,'italic'=>$italic,'underline'=>$underline];
                            $lineWidth += $cw;
                        }
                    } else {
                        $runs[] = ['text'=>$space.$word,'width'=>$w,'bold'=>$bold,'italic'=>$italic,'underline'=>$underline];
                        $lineWidth += $w;
                    }
                }
            }
        }
        $flush();
        $this->y += 8;
    }

    private function paragraph(string $text, array $style, float $after = 8): void
    {
        if (trim($text) === '') return;
        $size = $style['size'];
        $font = $this->font();
        $lineHeight = $size * 1.52;
        $lines = $this->wrap($text, $font, $size, $style['width']);
        foreach ($lines as $i => $line) {
            $this->ensureSpace($lineHeight);
            $this->textLine($line, $font, $size, $style['align'], $style['width'], $this->dark,
                $style['align'] === 'justify' && $i < count($lines)-1);
            $this->y += $lineHeight;
        }
        $this->y += $after;
    }

    private function listing(string $text, bool $ordered, array $style): void
    {
        if (trim($text) === '') return;
        $rows = array_values(array_filter(preg_split('/\R/u', $text) ?: [], static fn($v) => trim($v) !== ''));
        $importedProse = $ordered && count($rows) >= 18
            && (preg_match('/(?:^|\n)\s*(?:\d+\.){2,}|Dokuman No\s*:/iu', $text) === 1);
        $serial = 0;
        foreach ($rows as $row) {
            if ($importedProse) {
                $this->paragraph(trim($row), $style, 3);
                continue;
            }
            $serial++;
            $indent = min(3, intdiv(strlen($row) - strlen(ltrim($row, ' ')), 2)) * 15;
            $label = $ordered ? $serial . '.' : '•';
            $size = $style['size'];
            $font = $this->font();
            $lineHeight = $size * 1.48;
            $textWidth = max(45, $style['width'] - 20 - $indent);
            foreach ($this->wrap(trim($row), $font, $size, $textWidth) as $i => $line) {
                $this->ensureSpace($lineHeight);
                if ($i === 0) $this->canvas->text($this->x0+$indent, $this->y, $label, $font, $size, $this->blue);
                $this->canvas->text($this->x0+$indent+20, $this->y, $line, $font, $size, $this->dark);
                $this->contentLines++;
                $this->maxContentY = max($this->maxContentY, $this->y+$lineHeight);
                $this->y += $lineHeight;
            }
            $this->y += 3;
        }
        $this->y += 5;
    }

    /** Draw a document-owned image from its validated local data URI. No remote resources. */
    private function documentImage(array $block): void
    {
        $src = (string) ($block['src'] ?? '');
        if (!preg_match('~^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$~D', $src, $m)) return;
        if (strlen($m[2]) > 600000) return;
        $bytes = base64_decode($m[2], true);
        if ($bytes === false || strlen($bytes) > 450000) return;
        if (!function_exists('getimagesizefromstring')) return;
        $size = @getimagesizefromstring($bytes);
        if (!$size || empty($size[0]) || empty($size[1]) || $size[0] > 8000 || $size[1] > 8000) return;
        $mime = (string) ($size['mime'] ?? '');
        $expected = ['png'=>'image/png','jpeg'=>'image/jpeg','webp'=>'image/webp'][$m[1]];
        if ($mime !== $expected) return;
        if ($mime === 'image/webp') {
            if (!function_exists('imagecreatefromstring') || !function_exists('imagepng')) return;
            $im = @imagecreatefromstring($bytes);
            if ($im === false) return;
            ob_start(); $ok = imagepng($im); $bytes = (string) ob_get_clean(); imagedestroy($im);
            if (!$ok) return;
            $mime = 'image/png';
        }
        $temp = tempnam(sys_get_temp_dir(), 'qdms_img_');
        if ($temp === false) return;
        $path = $temp . ($mime === 'image/jpeg' ? '.jpg' : '.png');
        if (!@rename($temp, $path) || file_put_contents($path, $bytes) === false) {
            @unlink($temp); @unlink($path); return;
        }
        $this->temporaryImages[] = $path;
        $percent = max(15, min(100, (int) ($block['width_percent'] ?? 70)));
        $width = min($this->width, $this->width * $percent / 100);
        $height = $width * (float) $size[1] / (float) $size[0];
        $height = min(340.0, $height);
        $width = min($width, $height * (float) $size[0] / (float) $size[1]);
        $height = min($height, $this->bottom() - 150.0);
        if ($height <= 0) return;
        $this->ensureSpace($height + 25);
        $align = (string) ($block['align'] ?? 'center');
        $x = $align === 'right' ? $this->x1 - $width : ($align === 'left' ? $this->x0 : $this->x0 + ($this->width - $width)/2);
        $this->canvas->image($path, $x, $this->y, $width, $height);
        $this->y += $height + 5;
        $caption = trim((string) ($block['caption'] ?? ''));
        if ($caption !== '') $this->paragraph($caption, ['size'=>7.5,'align'=>'center','family'=>'DejaVu Sans','width'=>$this->width]);
        $this->y += 8;
    }

    /** Text fallback for editable flow charts, preserving all step labels in PDF. */
    private function documentFlowchart(array $block): void
    {
        $title = trim((string) ($block['title'] ?? 'İş Akışı'));
        $this->paragraph($title, ['size'=>10,'align'=>'center','family'=>'DejaVu Sans','width'=>$this->width]);
        $nodes = is_array($block['nodes'] ?? null) ? array_slice($block['nodes'],0,50) : [];
        foreach ($nodes as $i=>$node) {
            if (!is_array($node)) continue;
            $label = trim((string) ($node['label'] ?? ''));
            $kind = ['start'=>'Başlangıç','process'=>'İşlem','decision'=>'Karar','end'=>'Bitiş'][(string)($node['shape']??'process')] ?? 'İşlem';
            $this->paragraph(($i+1).'. ['.$kind.'] '.$label, ['size'=>8.5,'align'=>'center','family'=>'DejaVu Sans','width'=>$this->width]);
        }
    }

    private function table(array $block, string $value): void
    {
        $groups=!empty($this->data['derived_label'])?QdmsRelatedPresentation::groups($block,$value):null;
        if($groups!==null){
            $prepared=[];
            foreach($groups as $i=>$group){
                if(isset($group['message'])){$this->paragraph($group['message'],$this->style([]));continue;}
                $part=['id'=>'qdms-display-'.$i,'type'=>'table','columns'=>$group['columns'],'table_design'=>['widths'=>array_fill(0,count($group['columns']),120)]];
                $text=implode("\n",array_map(static fn($row)=>implode(' | ',array_map(static fn($v)=>str_replace(["\r","\n",'|'],[' ',' ','/'],(string)$v),$row)),$group['rows']));
                $prepared[]=[$part,$text,!empty($group['pair'])];
            }
            for($i=0;$i<count($prepared);$i++){
                [$part,$text,$pair]=$prepared[$i];
                if($pair&&isset($prepared[$i+1])){[$next,$nextText]=$prepared[$i+1];if($this->renderPairedBlocks($part,$next,[$part['id']=>$text,$next['id']=>$nextText],50)){$i++;continue;}}
                $this->table($part,$text);
            }
            return;
        }
        $cols = is_array($block['columns'] ?? null) ? array_values($block['columns']) : [];
        if (!$cols) return;
        $cols = array_map(fn($x) => $this->visibleText((string) $x), $cols);
        $n = count($cols);
        // If even equal columns cannot fit, print horizontal bands without dropping columns.
        $capacity = max(1, (int)floor($this->width / 36.0));
        if ($n > $capacity) {
            $fields=$this->data['content']['source_bindings'][$block['id']??'']['columns']??array_values($block['table_design']['dynamic_rows']['mapping']??$cols);
            $anchor=0;
            foreach($fields as $i=>$f)if(preg_match('/(^|[._ ])(tag|code|cihaz kodu|kod)$/iu',(string)$f)){$anchor=(int)$i;break;}
            $anchor=max(0,min($n-1,$anchor));
            $indices=array_values(array_diff(range(0,$n-1),[$anchor]));
            foreach(array_chunk($indices,max(1,$capacity-1)) as $band=>$slice){
                $pick=array_merge([$anchor],$slice);
                $this->ensureSpace(105);
                $this->textLine('Sütun grubu '.($band+1).' / '.ceil(count($indices)/max(1,$capacity-1)).' · '.$cols[$anchor].' tekrar',$this->font(true),8.0,'left',$this->width,$this->muted);
                $this->y+=14;
                $part=$block;$part['columns']=array_map(fn($i)=>$block['columns'][$i],$pick);
                $design=$block['table_design']??[];
                $part['table_design']['widths']=array_map(fn($i)=>$design['widths'][$i]??120,$pick);
                $part['table_design']['cells']=[];
                unset($part['table_design']['dynamic_rows']['presentation']);
                foreach(($design['cells']??[]) as $pos=>$style){[$r,$c]=array_map('intval',explode(':',$pos));$j=array_search($c,$pick,true);if($j!==false)$part['table_design']['cells'][$r.':'.$j]=$style;}
                $lines=[];foreach(preg_split('/\R/u',$value)?:[] as $line){if(trim($line)==='')continue;$cells=array_pad(explode('|',$line),$n,'');$lines[]=implode(' | ',array_map(fn($i)=>$cells[$i],$pick));}
                $this->table($part,implode("\n",$lines));
            }
            return;
        }
        $weights=[];
        for ($i=0;$i<$n;$i++) $weights[]=max(40,min(600,(int)($block['table_design']['widths'][$i]??120)));
        $total=array_sum($weights);
        $minWidth=36.0;
        $free=max(0.0,$this->width-$minWidth*$n);
        $cw=array_map(fn($w)=>$minWidth+$free*$w/$total,$weights);
        $size = $n > 8 ? 6.1 : ($n > 5 ? 7.0 : 8.0);
        $size = min($size, max(5.0,min($cw)/4.0));
        $lineH = $size * 1.50;
        $this->y += 6;
        $drawHeader = function () use ($cols, $cw, $size, $lineH): void {
            $wrapped = []; foreach ($cols as $i=>$x) $wrapped[]=$this->wrap($x,$this->font(true),$size,max(8,$cw[$i]-10));
            $height = max(19.0, max(array_map('count',$wrapped))*$lineH + 9);
            if ($height+15 > $this->pageHeight-71.89-135.0) throw new \RuntimeException('Tablo basligi sayfaya sigmiyor; daha genis sayfa veya daha kisa baslik secin.');
            $this->ensureSpace($height+15);
            $this->drawTableRow($wrapped,$cw,$height,$size,$lineH,true);
        };
        $rows = array_values(array_filter(preg_split('/\R/u',$value) ?: [], static fn($x) => trim($x) !== ''));
        if ($rows) {
            $first=array_slice(array_pad(array_map('trim',explode('|',$rows[0])),$n,''),0,$n);
            $headLines=1;$firstLines=1;
            foreach($cols as $i=>$label){$headLines=max($headLines,count($this->wrap($label,$this->font(true),$size,max(8,$cw[$i]-10))));$firstLines=max($firstLines,count($this->wrapStyledCell($first[$i],$size,max(8,$cw[$i]-10))));}
            $need=max(19.0,$headLines*$lineH+9)+max(18.0,$firstLines*$lineH+8)+15;
            if($need<$this->pageHeight-71.89-135.0)$this->ensureSpace($need);
        }
        $drawHeader();
        $dataRowIndex = 0;
        foreach ($rows as $rowText) {
            $parts = array_slice(array_pad(array_map('trim', explode('|',$rowText)), $n, ''),0,$n);
            $cellSizes=[]; $remaining=[];
            foreach ($parts as $i=>$v) {
                $manual=$block['table_design']['cells'][$dataRowIndex.':'.$i]['font_size']??null;
                $cellSizes[$i]=$manual===null?$size:min(max(8,min(20,(int)$manual)),max(5.0,($cw[$i]-10)/2.0));
                $remaining[]=$this->wrapStyledCell($v,$cellSizes[$i],max(8,$cw[$i]-10));
            }
            $rowLineH=max($lineH,max($cellSizes)*1.5);
            $rowHeight=max(18.0,max(array_map('count',$remaining))*$rowLineH+8);
            // Move an ordinary complete row rather than stranding its final line.
            $headerLines=max(array_map(fn($i)=>count($this->wrap($cols[$i],$this->font(true),$size,max(8,$cw[$i]-10))),array_keys($cols)));
            $headerHeight=max(19.0,$headerLines*$lineH+9);
            if ($rowHeight <= $this->pageHeight-71.89-135.0-$headerHeight-15 && $this->y+$rowHeight>$this->bottom()) {
                $this->newPage(); $drawHeader();
            }
            while (max(array_map('count',$remaining)) > 0) {
                $space = $this->bottom() - $this->y;
                if ($space < $rowLineH + 12) {
                    $this->newPage();
                    $drawHeader();
                    $space = $this->bottom() - $this->y;
                }
                $fits = max(1,(int) floor(($space - 8)/$rowLineH));
                $maxLines = max(array_map('count',$remaining));
                $take = min($maxLines,$fits);
                $part = [];
                foreach ($remaining as $i => $lines) {
                    $part[$i] = array_splice($remaining[$i],0,$take);
                }
                $height = max(18.0,$take*$rowLineH + 8);
                $cellStyles = (array) (($block['table_design']['cells'] ?? []) ?: []);
                $boldColumns = [];
                foreach (array_keys($part) as $columnIndex) {
                    $boldColumns[$columnIndex] = !empty($cellStyles[$dataRowIndex . ':' . $columnIndex]['bold']);
                }
                $this->drawTableRow($part,$cw,$height,$size,$rowLineH,false,$boldColumns,$cellSizes);
                if (max(array_map('count',$remaining)) > 0) {
                    $this->newPage();
                    $drawHeader();
                }
            }
            $dataRowIndex++;
        }
        $this->y += 9;
    }

    /** Optional revision-history block: read-only published versions for this document. */
    private function renderRevisionHistory(array $block): void
    {
        $rows = is_array($this->data['revisionHistory'] ?? null) ? $this->data['revisionHistory'] : [];
        $this->ensureSpace(65.0);
        $this->y += 10.0;
        $oldX1 = $this->x1; $oldWidth = $this->width;
        $w = max(40, min(100, (int)($block['width_percent'] ?? 100)));
        $this->width = $oldWidth * $w / 100.0;
        $this->x1 = $this->x0 + $this->width;
        try {
            $title = trim((string)($block['title'] ?? 'REVİZYON GEÇMİŞİ'));
            $this->textLine($title ?: 'REVİZYON GEÇMİŞİ', $this->font(true), 10.0, 'left', $this->width, $this->blue);
            $this->y += 18.0;
            if (!$rows) $rows = [['revision'=>'—','date'=>'—','description'=>'Henüz yayımlanmış revizyon bulunmuyor.']];
            $lines=[];
            foreach ($rows as $row) {
                $clean=static fn($value) => trim(preg_replace('/[\r\n|]+/u', ' ', (string)$value) ?? '');
                $lines[]=$clean($row['revision']??'') . ' | ' . $clean($row['date']??'') . ' | ' . $clean($row['description']??'');
            }
            $cols = (array)($block['columns'] ?? []);
            $cols = array_slice(array_pad($cols, 3, ''), 0, 3);
            foreach ($cols as $index=>&$column) $column=trim((string)$column) ?: ['Revizyon','Yayın Tarihi','Değişiklik Açıklaması'][$index];
            unset($column);
            $this->table(['columns'=>$cols],implode("\n",$lines));
        } finally {
            $this->width=$oldWidth; $this->x1=$oldX1;
        }
    }

    /**
     * Wrap a table cell while retaining inline Markdown bold/italic/underline.
     * This is the same inline syntax accepted by the document editor.
     * Output is a list of lines, each containing font-aware text runs.
     */
    private function wrapStyledCell(string $source, float $size, float $availableWidth): array
    {
        $source = $this->resolveReferencesForPdf($source);
        $source = html_entity_decode(strip_tags(preg_replace('~<br\s*/?>~i', "\n", $source) ?? $source), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $chunks = preg_split('/(\*\*[^*\r\n]+\*\*|__[^_\r\n]+__|(?<!\*)\*[^*\r\n]+\*(?!\*))/u', $source, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$source];
        $lines = [];
        $line = [];
        $lineWidth = 0.0;
        $flush = static function () use (&$lines, &$line, &$lineWidth): void {
            $lines[] = $line;
            $line = [];
            $lineWidth = 0.0;
        };
        foreach ($chunks as $chunk) {
            if ($chunk === '') continue;
            $bold = str_starts_with($chunk, '**') && str_ends_with($chunk, '**');
            $under = !$bold && str_starts_with($chunk, '__') && str_ends_with($chunk, '__');
            $italic = !$bold && !$under && str_starts_with($chunk, '*') && str_ends_with($chunk, '*');
            if ($bold || $under) $chunk = substr($chunk, 2, -2);
            elseif ($italic) $chunk = substr($chunk, 1, -1);
            $font = $this->font($bold, $italic);
            foreach (preg_split('/(\R)/u', $chunk, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$chunk] as $piece) {
                if (preg_match('/^\R$/u', $piece)) { $flush(); continue; }
                foreach (preg_split('/\s+/u', trim($piece)) ?: [] as $word) {
                    if ($word === '') continue;
                    $prefix = $line ? ' ' : '';
                    $text = $prefix . $word;
                    $width = $this->measure($text, $font, $size);
                    if ($line && $lineWidth + $width > $availableWidth) {
                        $flush();
                        $text = $word;
                        $width = $this->measure($text, $font, $size);
                    }
                    if ($width > $availableWidth) {
                        foreach (preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($word) as $letter) {
                            $w = $this->measure($letter, $font, $size);
                            if ($line && $lineWidth + $w > $availableWidth) $flush();
                            $line[] = ['text'=>$letter,'bold'=>$bold,'italic'=>$italic,'under'=>$under,'width'=>$w];
                            $lineWidth += $w;
                        }
                        continue;
                    }
                    $line[] = ['text'=>$text,'bold'=>$bold,'italic'=>$italic,'under'=>$under,'width'=>$width];
                    $lineWidth += $width;
                }
            }
        }
        if ($line || !$lines) $flush();
        return $lines;
    }

    private function resolveReferencesForPdf(string $text): string
    {
        $refs = is_array($this->data['referenceMap'] ?? null) ? $this->data['referenceMap'] : [];
        return preg_replace_callback('/@\{([1-9]\d{0,17})\}/', static function ($match) use ($refs) {
            $ref = $refs[(int) $match[1]] ?? null;
            return $ref ? '@' . ($ref['doc_no'] ?? '') . ' - ' . ($ref['title'] ?? '') : '@' . $match[1];
        }, $text) ?? $text;
    }

    private function drawTableRow(array $cells, array $columnWidths, float $height, float $size, float $lineHeight, bool $header, array $boldColumns = [], array $cellSizes = []): void
    {
        $top = $this->y;
        $x = $this->x0;
        for ($i=0; $i<count($cells); $i++) {
            $columnWidth=$columnWidths[$i];
            $cellSize=$cellSizes[$i]??$size;
            $this->canvas->rectangle($x,$top,$columnWidth,$height,$this->border,.45);
            foreach ($cells[$i] as $j => $line) {
                $y = $top+4+$j*$lineHeight;
                if (!is_array($line)) {
                    $this->canvas->text($x+4,$y,$line,$this->font($header),$cellSize,$header?$this->blue:$this->dark);
                } else {
                    $cursor = $x+4;
                    foreach ($line as $run) {
                        $bold = !empty($run['bold']) || !empty($boldColumns[$i]);
                        $font = $this->font($bold, !empty($run['italic']));
                        $this->canvas->text($cursor,$y,$run['text'],$font,$cellSize,$this->dark);
                        if (!empty($run['under'])) {
                            $this->canvas->line($cursor,$y+$cellSize*1.26,$cursor+$run['width'],$y+$cellSize*1.26,$this->dark,.4);
                        }
                        $cursor += $this->measure($run['text'],$font,$cellSize);
                    }
                }
                $this->contentLines++;
            }
            $x += $columnWidth;
        }
        $this->maxContentY = max($this->maxContentY,$this->y+$height);
        $this->y += $height;
    }

    private function textLine(string $line, string $font, float $size, string $align, float $width, array $color, bool $justify = false): void
    {
        $textWidth = $this->measure($line,$font,$size);
        $x = $this->x0;
        if ($align === 'center') $x += max(0,($width-$textWidth)/2);
        if ($align === 'right') $x += max(0,$width-$textWidth);
        $wordSpacing = 0.0;
        if ($justify) {
            $spaces = substr_count($line,' ');
            if ($spaces > 0 && $width > $textWidth) $wordSpacing = min(5,($width-$textWidth)/$spaces);
        }
        $this->canvas->text($x,$this->y,$line,$font,$size,$color,$wordSpacing);
        $this->contentLines++;
        $this->maxContentY = max($this->maxContentY,$this->y+$size*1.52);
    }

    private function measure(string $text, string $font, float $size): float
    {
        return (float) $this->fonts->getTextWidth($text,$font,$size);
    }

    private function wrap(string $text, string $font, float $size, float $maxWidth): array
    {
        $maxWidth = max(1,$maxWidth-1);
        $out = [];
        foreach (preg_split('/\R/u',$text) ?: [$text] as $sourceLine) {
            $sourceLine = trim(preg_replace('/[ \t]+/u',' ',$sourceLine) ?? $sourceLine);
            if ($sourceLine === '') continue;
            $words = preg_split('/\s+/u',$sourceLine) ?: [$sourceLine];
            $line = '';
            foreach ($words as $word) {
                $candidate = $line === '' ? $word : $line.' '.$word;
                if ($this->measure($candidate,$font,$size) <= $maxWidth) {
                    $line = $candidate;
                } else {
                    if ($line !== '') { $out[] = $line; $line=''; }
                    if ($this->measure($word,$font,$size) <= $maxWidth) { $line=$word; continue; }
                    $letters = preg_split('//u',$word,-1,PREG_SPLIT_NO_EMPTY) ?: str_split($word);
                    foreach ($letters as $letter) {
                        if ($line !== '' && $this->measure($line.$letter,$font,$size)>$maxWidth) {
                            $out[] = $line; $line='';
                        }
                        $line .= $letter;
                    }
                }
            }
            if ($line !== '') $out[] = $line;
        }
        return $out ?: [''];
    }

    private function fit(string $value, string $font, float $size, float $width): string
    {
        $value = trim($value);
        if ($this->measure($value,$font,$size) <= $width) return $value;
        $chars = preg_split('//u',$value,-1,PREG_SPLIT_NO_EMPTY) ?: str_split($value);
        while ($chars && $this->measure(implode('',$chars).'…',$font,$size)>$width) array_pop($chars);
        return implode('',$chars).'…';
    }

    private function visibleText(string $text): string
    {
        $refs = is_array($this->data['referenceMap'] ?? null) ? $this->data['referenceMap'] : [];
        $text = preg_replace_callback('/@\{([1-9]\d{0,17})\}/',static function ($m) use ($refs) {
            $ref = $refs[(int)$m[1]] ?? null;
            return $ref ? '@'.($ref['doc_no'] ?? '').' - '.($ref['title'] ?? '') : '@'.$m[1];
        }, $text) ?? $text;
        $text = preg_replace('~<br\s*/?>~i',"\n",$text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
        $text = preg_replace('/\*\*([^*]+)\*\*/u','$1',$text) ?? $text;
        $text = preg_replace('/__([^_]+)__/u','$1',$text) ?? $text;
        $text = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/u','$1',$text) ?? $text;
        return trim($text);
    }

    private function date($raw): string
    {
        if (!$raw) return '—';
        $timestamp = strtotime((string)$raw);
        return $timestamp === false ? '—' : date('d.m.Y',$timestamp);
    }

    private function dateTime($raw): string
    {
        if (!$raw) return '—';
        $timestamp = strtotime((string)$raw);
        return $timestamp === false ? '—' : date('d.m.Y H:i',$timestamp);
    }
}
