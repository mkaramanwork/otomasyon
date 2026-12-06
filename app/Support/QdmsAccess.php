<?php
namespace App\Support;
use App\Models\Qdms\System;
use Illuminate\Support\Facades\DB;
class QdmsAccess {
    public static function can(System $system, string $action='view'): bool {
        $user=auth()->user();
        if (!$user) return false;
        if ((int)$system->owner_user_id === (int)$user->id) return true;
        $membership=DB::table('qdms_members')->where('system_id',$system->id)->where('user_id',$user->id)->first();
        if (!$membership) return false;
        if ($action==='view') return true;
        return in_array($membership->role,['owner','manager','editor'],true);
    }
    public static function check(System $system,string $action='view'): void {abort_unless(self::can($system,$action),403,'Bu KYS icin yetkiniz yok.');}
}
