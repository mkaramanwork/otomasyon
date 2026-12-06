<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Document identification metadata for draft versions.
 * Note: a planned/overridden publication date is NOT actual approval or publication.
 * Actual publication remains tracked in qdms_document_versions.published_at.
 */
final class QdmsDocumentMetadata
{
    public const DATES = [
        'publish_date' => 'Planlanan yayın tarihi',
        'revision_date' => 'Revizyon tarihi',
        'effective_date' => 'Yürürlük tarihi',
        'review_date' => 'Gözden geçirme tarihi',
    ];

    public static function rules(): array
    {
        $rules = [
            'revision_manual' => 'nullable|boolean',
            'revision_no' => 'nullable|integer|min:0|max:9999',
            'department' => 'nullable|string|max:150',
            'metadata_change_reason' => 'nullable|string|max:1000',
        ];

        foreach (array_keys(self::DATES) as $field) {
            $rules[$field.'_manual'] = 'nullable|boolean';
            $rules[$field] = 'nullable|date_format:Y-m-d';
        }

        return $rules;
    }

    public static function forForm(array $content, int $revisionNo): array
    {
        $meta = is_array($content['document_meta'] ?? null) ? $content['document_meta'] : [];
        $output = [
            'revision_no' => $revisionNo,
            'revision_manual' => ($meta['revision_mode'] ?? 'auto') === 'manual',
            'department' => (string) ($meta['department'] ?? ''),
            'metadata_change_reason' => '',
        ];

        foreach (array_keys(self::DATES) as $field) {
            $output[$field] = $meta[$field] ?? null;
            $output[$field.'_manual'] = ($meta[$field.'_mode'] ?? 'auto') === 'manual';
        }

        return $output;
    }

    /**
     * Returns [revision number, persisted metadata, changed bool].
     * $oldDocNo allows us to audit a changed document identity on edit.
     */
    public static function prepare(
        array $input,
        int $inheritedRevision,
        ?array $oldMeta = null,
        bool $isCreate = false,
        bool $documentNumberChanged = false
    ): array {
        $manualRevision = (bool) ($input['revision_manual'] ?? false);
        if ($manualRevision && !array_key_exists('revision_no', $input)) {
            throw ValidationException::withMessages(['revision_no' => 'Revizyon numarası giriniz.']);
        }
        $revisionNo = $manualRevision ? (int) ($input['revision_no'] ?? 0) : $inheritedRevision;
        $meta = [
            'revision_mode' => $manualRevision ? 'manual' : 'auto',
            'department' => trim((string) ($input['department'] ?? '')),
        ];

        $manualDates = false;
        foreach (array_keys(self::DATES) as $field) {
            $manual = (bool) ($input[$field.'_manual'] ?? false);
            $value = $manual ? ($input[$field] ?? null) : null;
            if ($manual && empty($value)) {
                throw ValidationException::withMessages([$field => 'Elle belirlenen tarih boş bırakılamaz.']);
            }
            $meta[$field.'_mode'] = $manual ? 'manual' : 'auto';
            $meta[$field] = $value;
            $manualDates = $manualDates || $manual;
        }

        $previous = self::canonical($oldMeta ?? [], $inheritedRevision);
        $current = self::canonical($meta, $revisionNo);
        $changed = !$isCreate && ($documentNumberChanged || $current !== $previous);
        $manualOnCreate = $isCreate && ($manualRevision || $manualDates);
        $reason = trim((string) ($input['metadata_change_reason'] ?? ''));

        if (($manualRevision || $changed || $manualOnCreate) && (function_exists('mb_strlen') ? mb_strlen($reason, 'UTF-8') : strlen($reason)) < 5) {
            throw ValidationException::withMessages([
                'metadata_change_reason' => 'Elle değişiklik için en az 5 karakterlik gerekçe giriniz.',
            ]);
        }
        if ($manualRevision || $changed || $manualOnCreate) {
            $meta['last_override_reason'] = $reason;
            $meta['last_override_by'] = auth()->id();
            $meta['last_override_at'] = now()->toIso8601String();
        } elseif ($oldMeta) {
            foreach (['last_override_reason', 'last_override_by', 'last_override_at'] as $field) {
                if (isset($oldMeta[$field])) $meta[$field] = $oldMeta[$field];
            }
        }

        return [$revisionNo, $meta, $manualRevision || $changed || $manualOnCreate];
    }

    public static function isDifferent(
        array $oldMeta,
        int $oldRevision,
        array $newMeta,
        int $newRevision
    ): bool {
        return self::canonical($oldMeta, $oldRevision) !== self::canonical($newMeta, $newRevision);
    }

    private static function canonical(array $meta, int $revisionNo): array
    {
        $out = [
            'revision_no' => $revisionNo,
            'revision_mode' => $meta['revision_mode'] ?? 'auto',
            'department' => (string) ($meta['department'] ?? ''),
        ];
        foreach (array_keys(self::DATES) as $field) {
            $out[$field.'_mode'] = $meta[$field.'_mode'] ?? 'auto';
            $out[$field] = $meta[$field] ?? null;
        }
        return $out;
    }
}
