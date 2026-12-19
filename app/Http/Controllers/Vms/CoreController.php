<?php
namespace App\Http\Controllers\Vms;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\VmsMember;
use App\Models\VmsSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
class CoreController extends Controller {
    private function admin(Request $r): void { abort_unless($r->attributes->get('vms_admin'), 403); }
    private function audit(Request $r, string $event, string $subject, $before, $after): void {
        DB::table('vms_audit_logs')->insert(['actor_id'=>$r->user()->getAuthIdentifier(),'event'=>$event,'subject'=>$subject,'before'=>json_encode($before, JSON_THROW_ON_ERROR),'after'=>json_encode($after, JSON_THROW_ON_ERROR),'created_at'=>now()]);
    }
    public function index(Request $r) {
        return view('vms.index', ['settings'=>VmsSetting::find('general')?->value ?? [],'admin'=>$r->attributes->get('vms_admin'),'memberCount'=>VmsMember::where('is_active',true)->count(),'parameterCount'=>\App\Models\VmsDefinition::where('type','parameter')->where('is_active',true)->count(),'equipmentCount'=>\App\Models\VmsDefinition::where('type','equipment')->where('is_active',true)->count(),'referenceCount'=>\App\Models\VmsDefinition::whereIn('type',['reference_material','reference'])->where('is_active',true)->count()]);
    }
    public function settings(Request $r) {
        $this->admin($r);
        $settings = VmsSetting::find('general')?->value ?? ['lab_name'=>'MK VMS Studio','alpha'=>0.05,'decimals'=>6];
        $sources = [];
        foreach (['users','lab_parameters','equipment','equipments','sample_acceptances','external_documents','vms_members','vms_settings','vms_audit_logs','vms_definitions','vms_methods','vms_studies','vms_profiles','vms_results','vms_tests','vms_observations','vms_evidence'] as $table) { $sources[$table] = Schema::hasTable($table); }
        $selectedEngine = ($settings['scientific_engine']??'php')==='python'?'python':'php';
        $engine = $selectedEngine==='php'?'Yerel PHP motoru (bilimsel ön sürüm)':'Bağlantı doğrulanamadı';
        if ($selectedEngine==='python') {
        try {
            $response = Http::withToken((string)config('vms.engine_token'))->connectTimeout(1)->timeout(2)->get(rtrim(config('vms.engine_url'),'/').'/health');
            if ($response->successful() && $response->json('status') === 'ok') $engine = $response->json('version')===config('vms_science.engine_version')?'API erişilebilir (algoritma doğrulaması değildir)':'API sürümü farklı; Python servisini güncelleyip yeniden başlatın.';
        } catch (\Exception $e) { /* optional engine unavailable */ }
        }
        return view('vms.settings', compact('settings','sources','engine','selectedEngine'));
    }
    public function saveSettings(Request $r) {
        $this->admin($r);
        $data = $r->validate(['lab_name'=>'required|string|max:160','alpha'=>'required|numeric|gt:0|lt:1','decimals'=>'required|integer|min:0|max:12','standard_label'=>'nullable|string|max:160','display_version'=>'required|string|max:40','scientific_engine'=>'required|in:php,python']);
        DB::transaction(function () use ($r,$data) {
            $old = VmsSetting::whereKey('general')->lockForUpdate()->first();
            $before = $old?->value;
            $data = array_replace($before ?? [], $data);
            VmsSetting::updateOrCreate(['key'=>'general'],['value'=>$data]);
            $this->audit($r,'settings.update','general',$before,$data);
        });
        return back()->with('success','Ayarlar kaydedildi.');
    }
    public function members(Request $r) {
        $this->admin($r);
        $users = User::orderBy('name')->get(['id','name']);
        $members = VmsMember::with('user:id,name')->orderBy('id')->paginate(30);
         $memberRoles = VmsMember::all(['user_id','roles'])->pluck('roles','user_id');
        return view('vms.members',compact('users','members','memberRoles'));
    }
    public function saveMember(Request $r) {
        $this->admin($r);
        $data = $r->validate(['user_id'=>'required|integer|exists:users,id','roles'=>'required|array|min:1','roles.*'=>['required','distinct',Rule::in(array_keys(config('vms.roles')))]]);
        DB::transaction(function () use ($r,$data) {
            $old = VmsMember::where('user_id',$data['user_id'])->lockForUpdate()->first();
            $before = $old?->toArray();
            if ($data['user_id'] == $r->user()->getAuthIdentifier() && !in_array('admin',$data['roles'],true)) abort(422,'Kendi yönetici görevinizi kaldıramazsınız.');
            $member = VmsMember::updateOrCreate(['user_id'=>$data['user_id']],['roles'=>$data['roles'],'is_active'=>true]);
            $this->audit($r,'member.save',(string)$member->id,$before,$member->toArray());
        });
        return back()->with('success','Üyelik ve görevler kaydedildi.');
    }
    public function disableMember(Request $r, VmsMember $member) {
        $this->admin($r);
        abort_if($member->user_id == $r->user()->getAuthIdentifier(),422,'Kendi üyeliğinizi kapatamazsınız.');
        DB::transaction(function () use ($r,$member) {
            $row=VmsMember::whereKey($member->id)->lockForUpdate()->firstOrFail();
            $before=$row->toArray(); $row->update(['is_active'=>false]);
            $this->audit($r,'member.disable',(string)$row->id,$before,$row->toArray());
        });
        return back()->with('success','VMS üyeliği pasifleştirildi.');
    }
}
