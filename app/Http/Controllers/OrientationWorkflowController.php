<?php
namespace App\Http\Controllers;

use App\Models\Personnel;
use App\Models\OrientationPlan;
use App\Models\OrientationActivity;
use App\Models\LabParameter;
use App\Models\PersonnelMethodCompetency;
use App\Models\PersonnelMethodCompetencyEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrientationWorkflowController extends Controller
{
    private function state(OrientationPlan $plan): string {
        return $plan->is_completed ? 'completed' : ($plan->workflow_status ?: 'draft');
    }
    private function editable(OrientationPlan $plan): void {
        abort_if($this->state($plan)==='completed', 422, 'Tamamlanan plan düzenlenemez.');
    }
    private function manager(): bool {
        return auth()->check() && Gate::allows('approve-lab-reports')
            && (int) DB::table('lab_report_settings')->value('laboratory_manager_user_id') === (int) auth()->id();
    }
    public function storePlan(Request $request, Personnel $personnel) {
        $data=$request->validate([
            'department'=>'required|string|max:255','purpose'=>'required|string|max:3000',
            'responsible_person'=>'required|string|max:255',
            'planned_start_date'=>'required|date',
            'planned_end_date'=>'required|date|after_or_equal:planned_start_date'
        ]);
        $personnel->orientationPlans()->create($data+['workflow_status'=>'draft','is_completed'=>false]);
        return back()->with('success','Oryantasyon taslak planı oluşturuldu. Faaliyetleri planlayabilirsiniz.');
    }
    public function updatePlan(Request $request, OrientationPlan $plan) {
        abort_unless($this->state($plan)==='draft',422,'Plan bilgileri yalnız taslak durumundayken düzenlenebilir.');
        $data=$request->validate([
            'department'=>'required|string|max:255','purpose'=>'required|string|max:3000',
            'responsible_person'=>'required|string|max:255','planned_start_date'=>'required|date',
            'planned_end_date'=>'required|date|after_or_equal:planned_start_date'
        ]);
        $plan->update($data);return back()->with('success','Plan bilgileri güncellendi.');
    }
    public function storeActivity(Request $request, OrientationPlan $plan) {
        $this->editable($plan);
        $data=$request->validate([
            'activity'=>'required|string|max:500','trainer'=>'required|string|max:255',
            'start_date'=>'required|date','end_date'=>'required|date|after_or_equal:start_date',
            'lab_parameter_id'=>'nullable|integer|exists:lab_parameters,id','is_required'=>'required|boolean'
        ]);
        // Method competency planning retains the existing laboratory-manager policy.
        if (!empty($data['lab_parameter_id'])) abort_unless($this->manager(),403,'Metot yetkinlik planını yalnız yetkili yönetici oluşturabilir.');
        DB::transaction(function()use($plan,$data){
            $activity=$plan->activities()->create($data+['activity_status'=>'planned','result'=>null]);
            if (!empty($data['lab_parameter_id'])) {
                $record=PersonnelMethodCompetency::firstOrCreate(
                    ['personnel_id'=>$plan->personnel_id,'lab_parameter_id'=>$data['lab_parameter_id']],['status'=>'planned']);
                if($record->wasRecentlyCreated){
                    $parameter=LabParameter::find($data['lab_parameter_id']);
                    PersonnelMethodCompetencyEvent::create([
                        'personnel_method_competency_id'=>$record->id,'action'=>'planned_from_orientation',
                        'details'=>['orientation_plan_id'=>$plan->id,'orientation_activity_id'=>$activity->id,
                            'method_at_event'=>$parameter?->method_tr,'parameter_at_event'=>$parameter?->parameter],
                        'changed_by'=>auth()->id(),'created_at'=>now()
                    ]);
                }
            }
        });
        return back()->with('success','Faaliyet planlandı; sonuç henüz girilmedi.');
    }
    public function start(Request $request, OrientationPlan $plan) {
        abort_unless($this->state($plan)==='draft',422,'Yalnız taslak plan başlatılabilir.');
        if(!$plan->activities()->exists()) throw ValidationException::withMessages(['orientation'=>'Planı başlatmak için en az bir faaliyet ekleyin.']);
        $plan->update(['workflow_status'=>'in_progress']);
        return back()->with('success','Oryantasyon planı başlatıldı.');
    }
    public function updateActivity(Request $request, OrientationPlan $plan, OrientationActivity $activity) {
        abort_unless((int)$activity->orientation_plan_id===(int)$plan->id,404);
        abort_unless($this->state($plan)==='in_progress',422,'Faaliyetler yalnız devam eden planda güncellenebilir.');
        $data=$request->validate([
            'activity_status'=>'required|in:planned,in_progress,completed',
            'actual_start_date'=>'nullable|date',
            'actual_end_date'=>'nullable|date|after_or_equal:actual_start_date',
            'outcome'=>'nullable|in:passed,failed',
            'result'=>'nullable|string|max:2000',
            'evaluation_notes'=>'nullable|string|max:3000'
        ]);
        if($data['activity_status']==='completed') {
            if(empty($data['actual_start_date'])||empty($data['actual_end_date'])||empty($data['outcome'])||trim((string)($data['result']??''))==='')
                throw ValidationException::withMessages(['activity'=>'Faaliyeti tamamlamak için gerçekleşme tarihleri, değerlendirme sonucu ve açıklaması gerekir.']);
        } elseif($data['activity_status']==='in_progress' && empty($data['actual_start_date'])) {
            throw ValidationException::withMessages(['actual_start_date'=>'Devam eden faaliyet için gerçekleşen başlangıç tarihi zorunludur.']);
        }
        $activity->update($data);
        return back()->with('success','Faaliyetin gerçekleşme ve değerlendirme bilgileri güncellendi.');
    }
    // MKWeP ORYANTASYON V2.1: Acik plandaki tamamlanmamis faaliyet silinebilir.
    // Deney metot yetkinlik kayitlarini (ve gecmisini) asla silmez.
    public function destroyActivity(OrientationPlan $plan, OrientationActivity $activity) {
        abort_unless((int) $activity->orientation_plan_id === (int) $plan->id, 404);
        DB::transaction(function () use ($plan, $activity) {
            $lockedPlan = OrientationPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            abort_if($this->state($lockedPlan) === 'completed', 422, 'Tamamlanan planda faaliyet silinemez.');
            $lockedActivity = OrientationActivity::whereKey($activity->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $lockedActivity->orientation_plan_id === (int) $lockedPlan->id, 404);
            abort_if($lockedActivity->activity_status === 'completed', 422, 'Tamamlanan faaliyetin kaniti silinemez.');
            $lockedActivity->delete();
        });
        return back()->with('success', 'Planlanan faaliyet silindi. Metot yetkinligi kayitlari korundu.');
    }

    public function complete(Request $request, OrientationPlan $plan) {
        abort_unless($this->state($plan)==='in_progress',422,'Yalnız devam eden plan kapatılabilir.');
        abort_unless($this->manager(),403,'Planı yalnız yetkili laboratuvar müdürü onaylayabilir.');
        $data=$request->validate(['evaluation_date'=>'required|date','approval_date'=>'required|date|after_or_equal:evaluation_date']);
        DB::transaction(function()use($plan,$data){
            $locked=OrientationPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if($locked->is_completed || $locked->workflow_status!=='in_progress')throw ValidationException::withMessages(['orientation'=>'Plan artık kapatılabilir durumda değil.']);
            $acts=$locked->activities()->get();
            if($acts->isEmpty())throw ValidationException::withMessages(['orientation'=>'Faaliyet olmayan plan kapatılamaz.']);
            $required=$acts->filter(fn($a)=>(bool)$a->is_required);
            $missing=[];
            foreach ($required as $activity) {
                $reasons=[];
                if ($activity->activity_status!=='completed') $reasons[]='durum Tamamlandı değil';
                if ($activity->outcome!=='passed') $reasons[]='değerlendirme Başarılı değil';
                if (!$activity->actual_start_date) $reasons[]='gerçekleşen başlangıç tarihi boş';
                if (!$activity->actual_end_date) $reasons[]='gerçekleşen bitiş tarihi boş';
                if (trim((string)$activity->result)==='') $reasons[]='faaliyet sonucu/açıklaması boş';
                if ($reasons) {
                    $missing[] = 'Faaliyet #' . $activity->id . ' - ' . $activity->activity . ': ' . implode(', ', $reasons) . '.';
                }
            }
            if ($missing) throw ValidationException::withMessages(['orientation'=>$missing]);
            $locked->update($data+['workflow_status'=>'completed','is_completed'=>true]);
        });
        return back()->with('success','Oryantasyon planı tamamlandı ve kapatıldı. Metot deney yetkisi otomatik verilmedi.');
    }
}
