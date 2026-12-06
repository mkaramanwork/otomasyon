<?php
namespace App\Support;

use App\Models\Qdms\System;
use Illuminate\Support\Facades\DB;

final class QdmsControl
{
    public static function manager(System $system): void
    {
        QdmsAccess::check($system);
        $uid = (int) auth()->id();
        $role = DB::table('qdms_members')->where('system_id', $system->id)->where('user_id', $uid)->value('role');
        abort_unless($uid === (int) $system->owner_user_id || in_array($role, ['owner','manager'], true), 403);
    }

    public static function audit(System $system, string $subject, ?int $subjectId, string $action, array $after = [], array $before = []): void
    {
        DB::table('qdms_audit_logs')->insert([
            'system_id' => $system->id, 'subject_type' => $subject, 'subject_id' => $subjectId,
            'action' => $action, 'actor_user_id' => auth()->id(),
            'before' => $before ? json_encode($before, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
            'after' => $after ? json_encode($after, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
            'ip_address' => request()->ip(), 'occurred_at' => now(),
        ]);
    }
}
