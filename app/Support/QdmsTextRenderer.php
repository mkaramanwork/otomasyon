<?php

namespace App\Support;

use App\Models\Qdms\System;

/** Only server-built HTML is returned. User text is escaped before formatting. */
final class QdmsTextRenderer
{
    public static function render($value, array $references, System $system): string
    {
        $text = is_scalar($value) || $value === null ? (string) ($value ?? '') : '';
        $parts = preg_split('/(@\{[1-9][0-9]{0,17}\})/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) return self::format($text);
        $html = '';
        foreach ($parts as $part) {
            if (preg_match('/^@\{([1-9][0-9]{0,17})\}$/', $part, $match)) {
                $id = (int) $match[1];
                if (isset($references[$id])) {
                    $doc = $references[$id];
                    $label = $doc['doc_no'].' - '.$doc['title'];
                    $versionId = (int) ($doc['target_version_id'] ?? 0);
                    $url = $versionId && ($doc['reference_mode'] ?? '') === 'pinned'
                        ? route('qdms.documents.versions.show', [$system, $id, $versionId])
                        : route('qdms.documents.show', [$system, $id]);
                    $html .= '<a class="qdms-doc-ref" href="'.self::e($url).'" title="Iliskili dokumani ac">@'.self::e($label).'</a>';
                } else {
                    $html .= '<span class="qdms-doc-ref-missing" title="Referans bulunamadi">@'.self::e($id).'</span>';
                }
            } else {
                $html .= self::format($part);
            }
        }
        return $html;
    }

    private static function format(string $text): string
    {
        $escaped = self::e($text);
        // Intentionally small inline syntax: **bold**, *italic*, __underline__.
        $escaped = preg_replace('/\*\*([^*\r\n]+)\*\*/u', '<strong>$1</strong>', $escaped);
        $escaped = preg_replace('/__([^_\r\n]+)__/u', '<u>$1</u>', $escaped);
        $escaped = preg_replace('/(?<!\*)\*([^*\r\n]+)\*(?!\*)/u', '<em>$1</em>', $escaped);
        return nl2br($escaped, false);
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
