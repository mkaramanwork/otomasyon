<?php

namespace App\Support;

use App\Models\Qdms\Document;
use App\Models\Qdms\DocumentVersion;

/** Read-only, per-document publication history. Draft iterations do not count as revisions. */
final class QdmsRevisionHistory
{
    public static function rows(Document $document, DocumentVersion $displayedVersion): array
    {
        $query = $document->versions()
            ->whereNotNull('published_at')
            ->where('revision_no', '<=', (int) $displayedVersion->revision_no);

        // Historic views/exports must not reveal revisions created after that version.
        if ((int) $displayedVersion->id < (int) $document->versions()->max('id')) {
            $query->where('id', '<=', (int) $displayedVersion->id);
        }

        $versions = $query->orderBy('revision_no')->orderByDesc('id')
            ->get(['id', 'revision_no', 'published_at', 'change_reason', 'content']);

        $rows = [];
        foreach ($versions as $version) {
            $rev = (int) $version->revision_no;
            $content = is_array($version->content) ? $version->content : (json_decode((string) $version->content,true) ?: []);
            $contentRev = (int) ($content['document_meta']['content_revision'] ?? 0);
            $key = $rev . ':' . $contentRev;
            if (isset($rows[$key])) continue;
            $reason = trim((string) ($version->change_reason ?? ''));
            $rows[$key] = [
                'revision' => 'R' . str_pad((string) $rev, 2, '0', STR_PAD_LEFT) . ' / İ' . str_pad((string)$contentRev,2,'0',STR_PAD_LEFT),
                'date' => $version->published_at?->format('d.m.Y') ?? '—',
                'description' => $reason !== '' ? $reason : ($rev === 0 ? 'İlk yayın' : 'Revizyon yayımlandı'),
            ];
        }
        uksort($rows, static function($a,$b) { [$ra,$ia]=array_map('intval',explode(':',$a)); [$rb,$ib]=array_map('intval',explode(':',$b)); return [$ra,$ia] <=> [$rb,$ib]; });
        return array_values($rows);
    }
}
