<?php
namespace App\Http\Middleware;
use App\Models\VmsMember;
use Closure;
use Illuminate\Http\Request;
class VmsAccess {
    public function handle(Request $request, Closure $next) {
        $user = $request->user();
        abort_unless($user, 403);
        $member = VmsMember::where('user_id', $user->getAuthIdentifier())->first();
        // Only explicit platform admins may bootstrap or recover VMS membership.
        $platformAdmin = method_exists($user, 'hasRole') && $user->hasRole('admin');
        $admin = $platformAdmin || ($member?->is_active && in_array('admin', $member->roles ?? [], true));
        abort_unless($admin || $member?->is_active, 403);
        $request->attributes->set('vms_admin', (bool) $admin);
        return $next($request);
    }
}
