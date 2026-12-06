<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Allows document-local headings/paragraphs/lists/tables without changing the template.
 * Mandatory template blocks retain their order. Revision history is optional display content.
 */
final class QdmsDocumentStructure
{
    public static function validated(array $templateBlocks, array $submitted): array
    {
        if (count($submitted) > 250) {
            throw ValidationException::withMessages(['content_json' => 'Bir dokümanda en fazla 250 blok olabilir.']);
        }

        // Normalize both sides through the same schema rules. A template created
        // with an earlier editor version may have missing default properties.
        $canonicalTemplate = QdmsTemplateSchema::parse(json_encode([
            'blocks' => array_values($templateBlocks),
            'header' => [], 'footer' => [],
            'page' => ['size' => 'A4', 'orientation' => 'portrait'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))['blocks'];

        $original = [];
        foreach ($canonicalTemplate as $block) {
            $original[$block['id']] = $block;
        }

        $submitted = array_values($submitted);
        $normalized = QdmsTemplateSchema::parse(json_encode([
            'blocks' => $submitted,
            'header' => [], 'footer' => [],
            'page' => ['size' => 'A4', 'orientation' => 'portrait'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))['blocks'];

        $originalOrder = array_keys(array_filter($original, fn($b) => $b['type'] !== 'revision_history'));
        $found = [];
        foreach ($normalized as $index => &$block) {
            $raw = $submitted[$index];
            $id = $block['id'];
            if (isset($original[$id])) {
                // Template identity, block type and validation rules are fixed.
                // Visible document-local content can be adapted without editing
                // the original template or another document's version.
                if (($raw['origin'] ?? null) === 'user') {
                    throw ValidationException::withMessages([
                        'content_json' => 'Şablondan gelen blok, yeni blok gibi işaretlenemez.',
                    ]);
                }
                $allowed = $original[$id];
                if ($block['type'] !== $allowed['type']) {
                    throw ValidationException::withMessages([
                        'content_json' => 'Şablondan gelen blok türü değiştirilemez.',
                    ]);
                }
                switch ($block['type']) {
                    case 'heading':
                        $allowed['level'] = $block['level'];
                        $allowed['text'] = $block['text'];
                        $allowed['style'] = $block['style'];
                        if (isset($block['number_override'])) $allowed['number_override'] = $block['number_override'];
                        break;
                    case 'paragraph':
                        $allowed['text'] = $block['text'];
                        $allowed['style'] = $block['style'];
                        // Only the document-local, schema-normalized inline mapping may change.
                        if (isset($block['inline_data'])) $allowed['inline_data']=$block['inline_data'];
                        if (isset($block['number_override'])) $allowed['number_override'] = $block['number_override'];
                        break;
                    case 'bullet_list':
                    case 'ordered_list':
                        $allowed['items'] = $block['items'];
                        break;
                    case 'table':
                        $allowed['columns'] = $block['columns'];
                        $allowed['rows'] = $block['rows'];
                        if (array_key_exists('table_design', $block)) $allowed['table_design'] = $block['table_design'];
                        break;
                    case 'revision_history':
                        // The history definition may be styled per document; values are DB-owned.
                        $allowed = $block;
                        break;
                    case 'image':
                    case 'flowchart':
                        // Visible content may be adapted per draft without touching the template.
                        $allowed = $block;
                        break;
                    // Field key, type, required flag and options stay immutable.
                }
                if ($block !== $allowed) {
                    throw ValidationException::withMessages([
                        'content_json' => 'Şablonun zorunlu alan tanımları değiştirilemez.',
                    ]);
                }
                if ($block['type'] !== 'revision_history') $found[] = $id;
            } else {
                if (($raw['origin'] ?? null) !== 'user' || !in_array($block['type'], ['heading', 'paragraph', 'bullet_list', 'ordered_list', 'table', 'field', 'image', 'flowchart', 'divider', 'page_break', 'revision_history'], true)) {
                    throw ValidationException::withMessages(['content_json' => 'Eklenen doküman bloğu geçersiz.']);
                }
                $block['origin'] = 'user';
            }
        }
        unset($block);

        if ($found !== $originalOrder) {
            throw ValidationException::withMessages(['content_json' => 'Şablonun zorunlu blokları çıkarılamaz veya yeniden sıralanamaz.']);
        }

        return $normalized;
    }
}
