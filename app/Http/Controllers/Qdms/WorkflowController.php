<?php

namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\{System, Document};
use Illuminate\Validation\ValidationException;
use App\Support\{QdmsAccess, QdmsWorkflow, QdmsContentIntegrity, QdmsSourceChangeReview};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkflowController extends Controller
{
    private function owns(System $system, Document $document): void
    {
        abort_unless((int)$system->id === (int)$document->system_id, 404);
    }

    private function manager(System $system): void
    {
        QdmsAccess::check($system);
        $userId = auth()->id();
        $role = DB::table('qdms_members')->where('system_id', $system->id)->where('user_id', $userId)->value('role');
        abort_unless((int)$system->owner_user_id === (int)$userId || in_array($role, ['owner', 'manager'], true), 403);
    }

    public function settings(System $system)
    {
        $this->manager($system);
        DB::transaction(fn() => QdmsWorkflow::getOrCreate($system));
        $workflow = QdmsWorkflow::get($system);
        $steps = QdmsWorkflow::steps($workflow);
        $ids = DB::table('qdms_members')->where('system_id', $system->id)->pluck('user_id')->all();
        if ($system->owner_user_id) $ids[] = $system->owner_user_id;
        $users = DB::table('users')->whereIn('id', array_unique($ids))->orderBy('name')->get(['id','name']);
        return view('qdms.workflows.settings', compact('system','workflow','steps','users'));
    }

    public function updateSettings(Request $request, System $system)
    {
        $this->manager($system);
        $members = DB::table('qdms_members')->where('system_id', $system->id)->pluck('user_id')->all();
        if ($system->owner_user_id) $members[] = $system->owner_user_id;
        $members = array_values(array_unique($members));
        $rules = ['separation_enabled' => 'nullable|boolean'];
        foreach (['review','approve','publish'] as $action) {
            $rules[$action.'_user_id'] = ['nullable','integer',Rule::in($members)];
        }
        $data = $request->validate($rules);
        DB::transaction(function() use($system,$data) {
            $workflow = QdmsWorkflow::getOrCreate($system);
            DB::table('qdms_workflows')->where('id', $workflow->id)->update([
                'settings' => json_encode(['separation_enabled' => (bool)($data['separation_enabled']??false)]),
                'updated_at' => now(),
            ]);
            foreach (['review','approve','publish'] as $action) {
                $assignee = (int)($data[$action.'_user_id']??0);
                DB::table('qdms_workflow_steps')->where('workflow_id', $workflow->id)->where('action_type', $action)->update([
                    'assignee_mode' => $assignee ? 'user' : 'role',
                    'assignee_config' => json_encode($assignee ? ['user_id' => $assignee] : ['roles' => ['owner','manager']]),
                    'updated_at' => now(),
                ]);
            }
            DB::table('qdms_audit_logs')->insert([
                'system_id' => $system->id, 'subject_type' => 'workflow', 'subject_id' => $workflow->id,
                'action' => 'workflow_settings_updated', 'actor_user_id' => auth()->id(),
                'after' => json_encode($data, JSON_UNESCAPED_UNICODE), 'occurred_at' => now(), 'ip_address' => request()->ip(),
            ]);
        });
        return back()->with('success','Onay iş akışı ayarları kaydedildi.');
    }

    public function action(Request $request, System $system, Document $document, string $decision)
    {
        $this->owns($system, $document);
        QdmsAccess::check($system);
        abort_unless(in_array($decision,['submit','review','approve','publish','return'], true),404);
        $data = $request->validate([
            'expected_version_id'=>'required|integer|min:1',
            'comment'=>[$decision === 'return' ? 'required' : 'nullable','string','max:2000'],
        ]);
        DB::transaction(function () use ($system, $document, $decision, $data) {
            // Last-minute gate: never publish or submit a silently stale live snapshot.
            // Approval returns to draft if any linked source drifted during review.
            if (in_array($decision, ['submit', 'publish'], true)) {
                $version = $document->versions()->orderByDesc('id')->firstOrFail();
                if ((int)$version->id !== (int)$data['expected_version_id']) {
                    throw ValidationException::withMessages(['workflow'=>'Doküman sürümü değişmiş. Sayfayı yenileyin.']);
                }
                $report=QdmsSourceChangeReview::report($system, is_array($version->content) ? $version->content : []);
                if (QdmsSourceChangeReview::errored($report) || QdmsSourceChangeReview::changed($report)) {
                    throw ValidationException::withMessages(['workflow'=>'Bağlı canlı veri değişmiş veya okunamıyor. Önce değişiklikleri değerlendirin; gerekiyorsa taslağa aktarın ve yeniden kontrol/onaydan geçirin.']);
                }
            }
            QdmsWorkflow::action($system,$document,$decision,(int)$data['expected_version_id'],$data['comment']??null);
        });
        return redirect()->route('qdms.documents.show',[$system,$document])->with('success','İş akışı adımı kaydedildi.');
    }

    /**
     * Controlled integrity reseal for legacy, unpublished documents.
     * This is NOT a way to bypass content verification or a silent migration:
     * a KYS owner/manager must review the full on-screen content, enter a
     * reason, and explicitly acknowledge what is being signed off.
     */
    public function resealIntegrity(Request $request, System $system, Document $document)
    {
        $this->owns($system, $document);
        $this->manager($system);
        $data = $request->validate([
            'expected_version_id' => 'required|integer|min:1',
            'expected_stored_sha256' => ['nullable', 'string', 'max:64'],
            'expected_content_sha256' => ['required', 'regex:/\A[0-9a-f]{64}\z/i'],
            'reviewed' => 'required|accepted',
            'reason' => 'required|string|min:15|max:2000',
        ]);

        DB::transaction(function () use ($system, $document, $data) {
            $locked = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $locked->system_id === (int) $system->id, 404);
            abort_unless(in_array($locked->status, ['draft', 'in_review', 'in_approval', 'approved'], true), 409);
            $version = $locked->versions()->orderByDesc('id')->lockForUpdate()->firstOrFail();
            abort_unless((int) $version->id === (int) $data['expected_version_id'], 409, 'Taslak sürümü değişti.');
            abort_unless(in_array($version->status, ['draft', 'in_review', 'in_approval', 'approved'], true), 409);
            if (!is_array($version->content) || !$version->content) {
                throw ValidationException::withMessages(['workflow' => 'Doküman içeriği boş veya geçersiz.']);
            }
            $oldHash = (string) ($version->content_sha256 ?? '');
            $newHash = QdmsContentIntegrity::hash($version->content);
            if (!hash_equals($oldHash, (string) ($data['expected_stored_sha256'] ?? ''))
                || !hash_equals($newHash, strtolower($data['expected_content_sha256']))) {
                throw ValidationException::withMessages(['workflow' => 'İncelemeden sonra doküman değişmiş. Sayfayı yenileyip tekrar kontrol edin.']);
            }
            if (QdmsContentIntegrity::matches($version->content, $oldHash)) {
                throw ValidationException::withMessages(['workflow' => 'İçerik zaten doğrulanıyor; onay adımına geçebilirsiniz.']);
            }
            // Leave content, workflow status and publication fields UNCHANGED.
            // Do not touch updated_at: this is an explicit audit-backed repair.
            DB::table('qdms_document_versions')->where('id', $version->id)
                ->update(['content_sha256' => $newHash]);
            DB::table('qdms_audit_logs')->insert([
                'system_id' => $system->id,
                'subject_type' => 'document_version',
                'subject_id' => $version->id,
                'action' => 'integrity_hash_resealed',
                'actor_user_id' => auth()->id(),
                'before' => json_encode(['document_id' => $locked->id, 'stored_sha256' => $oldHash], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'after' => json_encode([
                    'document_id' => $locked->id,
                    'canonical_sha256' => $newHash,
                    'reason' => trim($data['reason']),
                    'method' => 'explicit_manager_full_content_review',
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'occurred_at' => now(),
                'ip_address' => request()->ip(),
            ]);
        });

        return redirect()->route('qdms.documents.show', [$system, $document])
            ->with('success', 'Doküman içeriği yetkili kontrolüyle yeniden mühürlendi. Onay akışına mevcut aşamadan devam edebilirsiniz.');
    }

    public function revise(Request $request, System $system, Document $document)
    {
        $this->owns($system,$document);
        QdmsAccess::check($system,'edit');
        $data = $request->validate(['expected_version_id'=>'required|integer|min:1','reason'=>'required|string|min:5|max:2000', 'revision_kind'=>'required|in:main,content']);
        DB::transaction(fn() => QdmsWorkflow::revise($system,$document,(int)$data['expected_version_id'],$data['reason'],$data['revision_kind']));
        return redirect()->route('qdms.documents.edit',[$system,$document])->with('success',$data['revision_kind'] === 'content' ? 'İçerik revizyon taslağı açıldı; ana revizyon sabit.' : 'Yeni ana revizyon taslağı açıldı.');
    }
}
