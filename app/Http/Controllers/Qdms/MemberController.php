<?php
namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\System;
use App\Models\Qdms\Member;
use App\Models\User;
use App\Support\QdmsControl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MemberController extends Controller
{
    public function index(System $system)
    {
        QdmsControl::manager($system);
        $members = DB::table('qdms_members as m')->join('users as u','u.id','=','m.user_id')
            ->where('m.system_id',$system->id)->orderBy('u.name')
            ->get(['m.id','m.user_id','m.role','m.permissions','u.name','u.email']);
        $roleNames = User::whereIn('id', $members->pluck('user_id'))->with('roles:id,name,guard_name')->get()->mapWithKeys(fn($u) => [$u->id => $u->getRoleNames()->values()->all()]);
        $canManage = (int)$system->owner_user_id === (int)auth()->id();
        // Existing MKWeP users are listed without creating duplicate accounts.
        $allUsers = null;
        $memberUserIds = [];
        if ($canManage) {
            $query = User::query()->with('roles:id,name,guard_name')->orderBy('name')->orderBy('id');
            $filter = trim((string)request()->query('q', ''));
            if ($filter !== '') {
                $escaped = addcslashes($filter, '%_\\');
                $query->where('name', 'like', '%'.$escaped.'%');
            }
            $allUsers = $query->paginate(50, ['id','name','email'])->withQueryString();
            $memberUserIds = DB::table('qdms_members')->where('system_id', $system->id)
                ->whereIn('user_id', $allUsers->pluck('id')->all())->pluck('user_id')->map(fn($id)=>(int)$id)->all();
        }
        return view('qdms.systems.members', compact('system','members','canManage','roleNames','allUsers','memberUserIds'));
    }

    public function search(Request $request, System $system)
    {
        $this->ownerOnly($system);
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) return response()->json(['users' => []]);
        $users = User::query()->with('roles:id,name,guard_name')
            ->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')
            ->orderBy('name')->limit(30)->get(['id','name']);
        return response()->json(['users'=>$users->map(fn($u) => [
            'id'=>$u->id, 'name'=>$u->name, 'roles'=>$u->getRoleNames()->values()->all(),
        ])->values()])->header('Cache-Control','no-store');
    }

    private function ownerOnly(System $system): void
    {
        QdmsControl::manager($system);
        abort_unless((int)$system->owner_user_id === (int)auth()->id(),403,'Uyelik degisikliklerini sadece KYS sahibi yapabilir.');
    }

    public function store(Request $request, System $system)
    {
        $this->ownerOnly($system);
        $data=$request->validate([
            'user_id'=>['required','integer',Rule::exists('users','id')],
            'show_document_roles'=>['nullable','boolean'],
            'role'=>['required',Rule::in(['manager','editor','viewer'])],
        ]);
        $user=User::findOrFail($data['user_id']);
        if ((int)$user->id === (int)$system->owner_user_id) {
            throw ValidationException::withMessages(['user_id'=>'KYS sahibi rolu degistirilemez.']);
        }
        DB::transaction(function () use ($system,$user,$data) {
            $member=Member::firstOrNew(['system_id'=>$system->id,'user_id'=>$user->id]);
            $previous=$member->exists ? ['role'=>$member->role] : [];
            $permissions = is_array($member->permissions) ? $member->permissions : [];
            $permissions['show_document_roles'] = (bool)($data['show_document_roles'] ?? false);
            $member->permissions = $permissions;
            $member->role=$data['role'];
            $member->save();
            QdmsControl::audit($system,'member',$member->id,'member_upserted',
                ['user_id'=>$user->id,'role'=>$data['role']],$previous);
        });
        return back()->with('success','KYS uyesi kaydedildi.');
    }

    public function bulkStore(Request $request, System $system)
    {
        $this->ownerOnly($system);
        $data = $request->validate([
            'user_ids' => ['required','array','min:1','max:50'],
            'user_ids.*' => ['required','integer','distinct',Rule::exists('users','id')],
            'role' => ['required',Rule::in(['manager','editor','viewer'])],
            'show_document_roles' => ['nullable','boolean'],
        ]);
        $ids = array_map('intval', $data['user_ids']);
        if (in_array((int)$system->owner_user_id, $ids, true)) {
            throw ValidationException::withMessages(['user_ids'=>'KYS sahibi toplu atama ile değiştirilemez.']);
        }
        $added = 0;
        $skipped = 0;
        DB::transaction(function () use ($system, $ids, $data, &$added, &$skipped) {
            foreach ($ids as $userId) {
                // Keep existing members' role/permissions unchanged.
                $existing = Member::where('system_id',$system->id)->where('user_id',$userId)->first();
                if ($existing) { $skipped++; continue; }
                $entry = new Member();
                $entry->system_id = $system->id;
                $entry->user_id = $userId;
                $entry->role = $data['role'];
                $entry->permissions = ['show_document_roles' => (bool)($data['show_document_roles'] ?? false)];
                $entry->save();
                QdmsControl::audit($system,'member',$entry->id,'member_upserted',
                    ['user_id'=>$userId,'role'=>$data['role'],'origin'=>'bulk_selection']);
                $added++;
            }
        });
        return back()->with('success',"{$added} üye eklendi, {$skipped} mevcut üye değiştirilmeden atlandı.");
    }

    public function update(Request $request, System $system, int $member)
    {
        $this->ownerOnly($system);
        $data=$request->validate(['role'=>['required',Rule::in(['manager','editor','viewer'])], 'show_document_roles'=>['nullable','boolean']]);
        $entry=Member::where('system_id',$system->id)->findOrFail($member);
        abort_if((int)$entry->user_id === (int)$system->owner_user_id,403);
        DB::transaction(function () use ($system,$entry,$data) {
            $previous=['role'=>$entry->role];
            $permissions = is_array($entry->permissions) ? $entry->permissions : [];
            $permissions['show_document_roles'] = (bool)($data['show_document_roles'] ?? false);
            $entry->update(['role'=>$data['role'], 'permissions'=>$permissions]);
            QdmsControl::audit($system,'member',$entry->id,'member_role_updated',
                ['user_id'=>$entry->user_id,'role'=>$data['role']],$previous);
        });
        return back()->with('success','Uye rolu guncellendi.');
    }

    public function destroy(System $system, int $member)
    {
        $this->ownerOnly($system);
        $entry=Member::where('system_id',$system->id)->findOrFail($member);
        abort_if((int)$entry->user_id === (int)$system->owner_user_id,403);
        DB::transaction(function () use ($system,$entry) {
            QdmsControl::audit($system,'member',$entry->id,'member_removed',[],
                ['user_id'=>$entry->user_id,'role'=>$entry->role]);
            $entry->delete();
        });
        return back()->with('success','Uye sistemden kaldirildi.');
    }
}
