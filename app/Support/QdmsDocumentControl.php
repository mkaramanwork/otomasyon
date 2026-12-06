<?php

namespace App\Support;

use App\Models\Qdms\DocumentVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only document-control/sign-off view model.
 * Pulls real actors and event dates from the immutable workflow action history.
 * Never claims that a planned date is a completed approval or publication.
 */
final class QdmsDocumentControl
{
    public static function forVersion(DocumentVersion $version, Collection $allActions): array
    {
        $labels = [
            'submit' => 'Hazırlayan',
            'review' => 'Kontrol Eden',
            'approve' => 'Onaylayan',
            'publish' => 'Yayınlayan',
        ];
        $events = array_fill_keys(array_keys($labels), null);

        // Each return starts a new review cycle. Earlier approvals must not
        // appear to sign off a draft returned for corrections.
        foreach ($allActions->sortBy('id') as $action) {
            $metadata = $action->metadata;
            if (is_string($metadata)) {
                $metadata = json_decode($metadata, true) ?: [];
            } elseif (is_object($metadata)) {
                $metadata = (array) $metadata;
            }
            if (!is_array($metadata) || (int) ($metadata['version_id'] ?? 0) !== (int) $version->id) {
                continue;
            }
            if ($action->decision === 'return') {
                $events = array_fill_keys(array_keys($labels), null);
            } elseif (array_key_exists($action->decision, $events)) {
                $events[$action->decision] = ['action' => $action, 'metadata' => $metadata];
            }
        }

        $ids = collect($events)->filter()->map(fn ($item) => (int) $item['action']->actor_user_id)->all();
        $ids[] = (int) $version->created_by;
        $users = DB::table('users')->whereIn('id', array_values(array_unique(array_filter($ids))))
            ->pluck('name', 'id');

        $rows = [];
        foreach ($labels as $decision => $label) {
            $event = $events[$decision];
            if ($event) {
                $actor = (int) $event['action']->actor_user_id;
                $rows[$decision] = [
                    'label' => $label,
                    'name' => trim((string) ($event['metadata']['actor_name'] ?? '')) !== ''
                        ? (string) $event['metadata']['actor_name']
                        : ($users->get($actor) ?? ('Kullanıcı #' . $actor)),
                    'date' => $event['action']->acted_at,
                    'completed' => true,
                ];
            } elseif ($decision === 'submit') {
                $actor = (int) $version->created_by;
                $rows[$decision] = [
                    'label' => $label,
                    'name' => $users->get($actor) ?? ($actor ? 'Kullanıcı #' . $actor : '—'),
                    'date' => $version->created_at,
                    'completed' => false,
                    'note' => 'Taslağı hazırlayan; kontrole gönderim bekleniyor',
                ];
            } else {
                $rows[$decision] = ['label' => $label, 'name' => 'Bekleniyor', 'date' => null, 'completed' => false];
            }
        }

        // For an older published revision where action logs predate this module,
        // keep the known real publication date without inventing the actor.
        if ($version->status === 'published' && !$events['publish'] && $version->published_at) {
            $rows['publish'] = [
                'label' => $labels['publish'], 'name' => 'Kayıt bulunamadı',
                'date' => $version->published_at, 'completed' => true,
                'note' => 'Yayın tarihi sürüm kaydından alınmıştır',
            ];
        }
        return $rows;
    }
}
