<?php

namespace App\Support;

use App\Models\Qdms\{Document, DocumentVersion, System};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** State is held in qdms_documents.status; all decisions are an immutable action log. */
final class QdmsWorkflow
{
    public const STEPS = [
        1 => ['name' => 'Hazırlayan', 'action_type' => 'submit'],
        2 => ['name' => 'Kontrol Eden', 'action_type' => 'review'],
        3 => ['name' => 'Onaylayan', 'action_type' => 'approve'],
        4 => ['name' => 'Yayınlayan', 'action_type' => 'publish'],
    ];

    public static function getOrCreate(System $system): object
    {
        $system = System::query()->whereKey($system->id)->lockForUpdate()->firstOrFail();
        $workflow = DB::table('qdms_workflows')->where('system_id', $system->id)->where('entity_type', 'document')->orderBy('id')->first();
        if (!$workflow) {
            $id = DB::table('qdms_workflows')->insertGetId([
                'system_id' => $system->id, 'name' => 'Standart Doküman Onayı',
                'entity_type' => 'document', 'is_active' => true,
                'settings' => json_encode(['separation_enabled' => false]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (self::STEPS as $order => $step) {
                DB::table('qdms_workflow_steps')->insert([
                    'workflow_id' => $id, 'step_order' => $order, 'name' => $step['name'],
                    'action_type' => $step['action_type'], 'assignee_mode' => 'role',
                    'assignee_config' => json_encode(['roles' => ['owner', 'manager']]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $workflow = DB::table('qdms_workflows')->find($id);
        }
        return $workflow;
    }

    public static function get(System $system): ?object
    {
        return DB::table('qdms_workflows')->where('system_id', $system->id)->where('entity_type', 'document')->orderBy('id')->first();
    }

    public static function steps(object $workflow): array
    {
        return DB::table('qdms_workflow_steps')->where('workflow_id', $workflow->id)->orderBy('step_order')->get()->all();
    }

    public static function canAct(System $system, Document $document, string $decision, ?object $workflow = null): bool
    {
        $status = $document->status;
        $required = ['submit' => 'draft', 'review' => 'in_review', 'approve' => 'in_approval', 'publish' => 'approved', 'return' => null, 'revise' => 'published'];
        if (!array_key_exists($decision, $required)) return false;
        if ($decision === 'return') {
            if (!in_array($status, ['in_review', 'in_approval', 'approved'], true)) return false;
            $stepAction = ['in_review' => 'review', 'in_approval' => 'approve', 'approved' => 'publish'][$status];
        } else {
            if ($status !== $required[$decision]) return false;
            $stepAction = $decision;
        }
        if ($decision === 'submit' || $decision === 'revise') return QdmsAccess::can($system, 'edit');
        $user = auth()->user();
        if (!$user) return false;
        $workflow ??= self::get($system);
        if (!$workflow || !(bool)$workflow->is_active) return false;
        $step = DB::table('qdms_workflow_steps')->where('workflow_id', $workflow->id)->where('action_type', $stepAction)->first();
        if (!$step) return false;
        $config = json_decode($step->assignee_config ?? 'null', true) ?: [];
        $assigned = (int)($config['user_id'] ?? 0);
        if ($assigned) return (int)$user->id === $assigned && QdmsAccess::can($system);
        $role = DB::table('qdms_members')->where('system_id', $system->id)->where('user_id', $user->id)->value('role');
        if ((int)$system->owner_user_id === (int)$user->id) $role = 'owner';
        return in_array($role, ['owner', 'manager'], true);
    }

    public static function action(System $system, Document $document, string $decision, int $expectedVersionId, ?string $comment): void
    {
        $workflow = self::getOrCreate($system);
        $document = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
        abort_unless(self::canAct($system, $document, $decision, $workflow), 403, 'Bu aşamada işlem yetkiniz yok.');
        $version = $document->versions()->orderByDesc('id')->firstOrFail();
        if ((int)$version->id !== $expectedVersionId) {
            throw ValidationException::withMessages(['workflow' => 'Dokümanın sürümü değişmiş. Sayfayı yenileyin.']);
        }
        if (!is_array($version->content) || !QdmsContentIntegrity::matches($version->content, $version->content_sha256)) {
            throw ValidationException::withMessages([
                'workflow' => 'Doküman içerik bütünlüğü doğrulanamadı. Bu taslağın içeriği doğrulanamadı. Yetkili kişi dokümanı inceleyip ekranın altındaki kontrollü doğrulama işlemini tamamlamalıdır.',
            ]);
        }
        $before = $document->status;
        $after = match ($decision) {
            'submit' => 'in_review', 'review' => 'in_approval', 'approve' => 'approved',
            'publish' => 'published', 'return' => 'draft', default => throw new \LogicException('Invalid action'),
        };
        $settings = json_decode($workflow->settings ?? 'null', true) ?: [];
        if (!empty($settings['separation_enabled']) && in_array($decision, ['review', 'approve', 'publish'], true)) {
            if ((int)$version->created_by === (int)auth()->id()) {
                throw ValidationException::withMessages(['workflow' => 'Görevler ayrılığı etkin: hazırlayan kişi kendi dokümanını kontrol/onay/yayın yapamaz.']);
            }
            $priorDecisions = $decision === 'approve' ? ['review'] : ($decision === 'publish' ? ['approve'] : []);
            if ($priorDecisions && DB::table('qdms_workflow_actions')->where('workflow_id', $workflow->id)
                ->where('subject_type', 'document')->where('subject_id', $document->id)
                ->whereIn('decision', $priorDecisions)->where('actor_user_id', auth()->id())
                ->where('metadata->version_id', $version->id)->exists()) {
                throw ValidationException::withMessages(['workflow' => 'Kontrol, onay ve yayın için farklı yetkililer gerekir.']);
            }
        }
        $stepAction = $decision === 'return'
            ? ['in_review' => 'review', 'in_approval' => 'approve', 'approved' => 'publish'][$before]
            : $decision;
        $stepId = DB::table('qdms_workflow_steps')->where('workflow_id', $workflow->id)->where('action_type', $stepAction)->value('id');
        if ($decision === 'publish') {
            // Previous approved revisions become obsolete only after the new revision is authorized.
            $previousIds = DB::table('qdms_document_versions')
                ->where('document_id', $document->id)->where('status', 'published')
                ->where('id', '!=', $version->id)->pluck('id')->all();
            if ($previousIds) {
                DB::table('qdms_document_versions')->whereIn('id', $previousIds)
                    ->update(['status' => 'superseded', 'updated_at' => now()]);
                DB::table('qdms_document_distributions')->whereIn('version_id', $previousIds)->where('status','active')
                    ->update(['status'=>'withdrawn', 'withdrawn_by'=>auth()->id(), 'withdrawn_at'=>now(), 'updated_at'=>now()]);
                DB::table('qdms_document_reviews')->whereIn('version_id', $previousIds)->where('status','pending')
                    ->update(['status'=>'superseded', 'updated_at'=>now()]);
                DB::table('qdms_audit_logs')->insert([
                    'system_id'=>$system->id, 'subject_type'=>'document', 'subject_id'=>$document->id,
                    'action'=>'previous_revisions_superseded', 'actor_user_id'=>auth()->id(),
                    'after'=>json_encode(['version_ids'=>$previousIds],JSON_UNESCAPED_UNICODE),
                    'occurred_at'=>now(), 'ip_address'=>request()->ip(),
                ]);
            }
        }
        $version->update(['status' => $after, 'published_at' => $decision === 'publish' ? now() : $version->published_at]);
        $document->update(['status' => $after] + ($decision === 'publish' ? ['current_revision' => $version->revision_no] : []));
        self::log($system, $workflow, $document, $version, $stepId, $decision, $comment, $before, $after);
        if ($decision === 'publish') {
            $meta = is_array($version->content['document_meta'] ?? null) ? $version->content['document_meta'] : [];
            $target = $meta['review_date'] ?? null;
            $dueDate = (is_string($target) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $target))
                ? $target : now()->addMonthsNoOverflow(12)->toDateString();
            DB::table('qdms_document_reviews')->insert([
                'system_id'=>$system->id, 'document_id'=>$document->id, 'version_id'=>$version->id,
                'due_date'=>$dueDate, 'status'=>'pending',
                'created_at'=>now(), 'updated_at'=>now(),
            ]);
            DB::table('qdms_publication_logs')->insert([
                'document_version_id' => $version->id, 'event' => 'published',
                'actor_user_id' => auth()->id(), 'event_at' => now(),
                'metadata' => json_encode(['workflow_id' => $workflow->id, 'content_sha256' => $version->content_sha256, 'actor_name' => (string) (auth()->user()?->name ?? '')], JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public static function revise(System $system, Document $document, int $expectedVersionId, string $reason, string $kind = 'main'): void
    {
        $locked = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
        abort_unless(self::canAct($system, $locked, 'revise'), 403);
        $version = $locked->versions()->orderByDesc('id')->firstOrFail();
        if ((int)$version->id !== $expectedVersionId || $version->status !== 'published') {
            throw ValidationException::withMessages(['workflow' => 'Yayınlanan sürüm değişmiş. Sayfayı yenileyin.']);
        }
        if (!in_array($kind, ['main', 'content'], true)) {
            throw ValidationException::withMessages(['revision_kind' => 'Geçersiz revizyon türü.']);
        }
        $content = $version->content ?? [];
        if ($kind === 'content' && empty($content['source_bindings']) && !is_array($content['live_register'] ?? null)) {
            throw ValidationException::withMessages(['revision_kind' => 'İçerik revizyonu yalnızca bağlı canlı kaynaklı belge için açılabilir. Esas doküman değişikliği için ana revizyon kullanın.']);
        }
        $priorMeta = is_array($content['document_meta'] ?? null) ? $content['document_meta'] : [];
        $oldContentRevision = (int) ($priorMeta['content_revision'] ?? 0);
        $newRevision = (int)$version->revision_no + ($kind === 'main' ? 1 : 0);
        $content['document_meta']['revision_kind'] = $kind;
        $content['document_meta']['content_revision'] = $kind === 'content' ? $oldContentRevision + 1 : 0;
        $content['document_meta']['revision_started_at'] = now()->toIso8601String();
        $content['document_meta']['revision_reason'] = trim($reason);
        // Keep the user's manual revision/date mode and values. Only auto-managed
        // dates are cleared for the new draft so they can be assigned at publication.
        foreach (['publish_date', 'revision_date', 'effective_date', 'review_date'] as $date) {
            $mode = (string) ($priorMeta[$date.'_mode'] ?? 'auto');
            if ($mode !== 'manual') {
                $content['document_meta'][$date] = null;
                $content['document_meta'][$date.'_mode'] = 'auto';
            }
        }
        // A content revision reuses Rxx. The unique key is
        // (document_id, revision_no, draft_iteration), hence iteration 1
        // cannot be reused when there are earlier drafts of the same Rxx.
        // The caller uses a DB transaction and document row lock.
        $nextIteration = ((int) $locked->versions()
            ->where('revision_no', $newRevision)
            ->max('draft_iteration')) + 1;
        $new = $locked->versions()->create([
            'template_version_id' => $version->template_version_id,
            'revision_no' => $newRevision, 'draft_iteration' => $nextIteration,
            'status' => 'draft', 'content' => $content,
            'created_by' => auth()->id(), 'change_reason' => $reason,
            'content_sha256' => QdmsContentIntegrity::hash($content),
        ]);
        // Copy document references to the new draft, leaving the published revision unchanged.
        $references = DB::table('qdms_document_references')->where('source_version_id', $version->id)->get();
        foreach ($references as $r) {
            DB::table('qdms_document_references')->insert([
                'source_version_id' => $new->id, 'target_document_id' => $r->target_document_id,
                'target_version_id' => $r->target_version_id, 'external_source' => $r->external_source,
                'external_id' => $r->external_id, 'section_uid' => $r->section_uid,
                'reference_mode' => $r->reference_mode, 'display_label' => $r->display_label,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $locked->update(['status' => 'draft']);
        DB::table('qdms_audit_logs')->insert([
            'system_id' => $system->id, 'subject_type' => 'document', 'subject_id' => $locked->id,
            'action' => $kind === 'content' ? 'content_revision_started' : 'revision_started', 'actor_user_id' => auth()->id(),
            'after' => json_encode(['version_id' => $new->id, 'revision_no' => $newRevision, 'content_revision' => $content['document_meta']['content_revision'], 'revision_kind' => $kind, 'reason' => $reason], JSON_UNESCAPED_UNICODE),
            'occurred_at' => now(), 'ip_address' => request()->ip(),
        ]);
    }

    private static function log(System $system, object $workflow, Document $document, DocumentVersion $version, ?int $stepId, string $decision, ?string $comment, string $before, string $after): void
    {
        DB::table('qdms_workflow_actions')->insert([
            'workflow_id' => $workflow->id, 'step_id' => $stepId,
            'subject_type' => 'document', 'subject_id' => $document->id,
            'decision' => $decision, 'comment' => $comment,
            'actor_user_id' => auth()->id(), 'acted_at' => now(),
            'metadata' => json_encode(['version_id' => $version->id, 'content_sha256' => $version->content_sha256, 'from' => $before, 'to' => $after, 'actor_name' => (string) (auth()->user()?->name ?? '')], JSON_UNESCAPED_UNICODE),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('qdms_audit_logs')->insert([
            'system_id' => $system->id, 'subject_type' => 'document', 'subject_id' => $document->id,
            'action' => 'workflow_'.$decision, 'actor_user_id' => auth()->id(),
            'before' => json_encode(['status' => $before], JSON_UNESCAPED_UNICODE),
            'after' => json_encode(['status' => $after, 'version_id' => $version->id], JSON_UNESCAPED_UNICODE),
            'occurred_at' => now(), 'ip_address' => request()->ip(),
        ]);
    }
}
