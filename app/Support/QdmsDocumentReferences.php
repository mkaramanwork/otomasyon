<?php

namespace App\Support;

use App\Models\Qdms\Document;
use App\Models\Qdms\DocumentVersion;
use App\Models\Qdms\System;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Stable @{document_id} links: all targets must be inside the same QDMS system. */
final class QdmsDocumentReferences
{
    public static function resolve(System $system, array $content, ?int $sourceDocumentId = null): array
    {
        $ids = [];
        foreach (($content['values'] ?? []) as $value) {
            if (!is_string($value)) continue;
            preg_match_all('/@\{([1-9][0-9]{0,17})\}/', $value, $matches);
            foreach ($matches[1] as $id) $ids[(int) $id] = true;
        }

        if (count($ids) > 50) {
            throw ValidationException::withMessages(['content_json' => 'Bir dokumanda en fazla 50 farkli dokuman referansi olabilir.']);
        }
        if (!$ids) return [];
        if ($sourceDocumentId !== null && isset($ids[$sourceDocumentId])) {
            throw ValidationException::withMessages(['content_json' => 'Dokuman kendisine referans veremez.']);
        }

        $documents = Document::query()
            ->where('system_id', $system->id)
            ->whereIn('id', array_keys($ids))
            ->get(['id', 'doc_no', 'title', 'status']);
        if ($documents->count() !== count($ids)) {
            throw ValidationException::withMessages(['content_json' => 'Referanslardan biri bulunamadi veya bu KYS icinde degil.']);
        }
        return $documents->keyBy('id')->all();
    }

    public static function store(DocumentVersion $version, array $references): void
    {
        if (!$references) return;
        $now = now();
        $rows = [];
        foreach ($references as $doc) {
            $rows[] = [
                'source_version_id' => $version->id,
                'target_document_id' => $doc->id,
                'target_version_id' => null,
                'reference_mode' => 'latest',
                'display_label' => $doc->doc_no,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('qdms_document_references')->insert($rows);
    }

    /** Read references for a single saved version, checking tenancy on the target. */
    public static function forVersion(System $system, DocumentVersion $version): array
    {
        return DB::table('qdms_document_references as ref')
            ->join('qdms_documents as target', 'target.id', '=', 'ref.target_document_id')
            ->where('ref.source_version_id', $version->id)
            ->where('target.system_id', $system->id)
            ->whereNull('target.deleted_at')
            ->select(['target.id', 'target.doc_no', 'target.title', 'target.status', 'ref.target_version_id', 'ref.reference_mode'])
            ->get()
            ->keyBy('id')
            ->map(static fn ($doc) => (array) $doc)
            ->all();
    }
}
