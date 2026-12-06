<?php

namespace App\Http\Controllers;

use App\Models\Personnel;
use App\Models\PersonnelMethodCompetency;
use App\Models\PersonnelMethodCompetencyEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PersonnelMethodCompetencyController extends Controller
{
    /** Existing lab manager authorization; do not give approval rights to ordinary users. */
    private function requireAuthorizedManager(): void
    {
        $managerId = (int) DB::table('lab_report_settings')->value('laboratory_manager_user_id');
        abort_unless(auth()->check()
            && Gate::allows('approve-lab-reports')
            && $managerId > 0
            && $managerId === (int) auth()->id(), 403);
    }

    private function owned(Personnel $personnel, PersonnelMethodCompetency $record): void
    {
        abort_unless((int) $record->personnel_id === (int) $personnel->id, 404);
    }

    private function event(PersonnelMethodCompetency $record, string $action, array $details): void
    {
        PersonnelMethodCompetencyEvent::create([
            'personnel_method_competency_id' => $record->id,
            'action' => $action,
            'details' => $details + [
                'lab_parameter_id' => $record->lab_parameter_id,
                'method_at_event' => $record->labParameter?->method_tr,
                'parameter_at_event' => $record->labParameter?->parameter,
            ],
            'changed_by' => auth()->id(),
            'created_at' => now(),
        ]);
    }

    public function store(Request $request, Personnel $personnel)
    {
        $this->requireAuthorizedManager();
        $data = $request->validate([
            'lab_parameter_id' => 'required|integer|exists:lab_parameters,id',
        ]);

        DB::transaction(function () use ($personnel, $data) {
            $record = PersonnelMethodCompetency::firstOrCreate(
                ['personnel_id' => $personnel->id, 'lab_parameter_id' => $data['lab_parameter_id']],
                ['status' => 'planned']
            );
            if (!$record->wasRecentlyCreated) {
                throw ValidationException::withMessages(['lab_parameter_id' => 'Bu metot/parametre zaten atanmis. Mevcut kaydi kullanin.']);
            }
            $this->event($record, 'assigned', ['status' => 'planned']);
        });
        return back()->with('success', 'Metot/parametre personelin yetkinlik planina eklendi.');
    }

    public function assess(Request $request, Personnel $personnel, PersonnelMethodCompetency $record)
    {
        $this->requireAuthorizedManager();
        $this->owned($personnel, $record);
        $data = $request->validate([
            'training_at' => 'required|date',
            'evaluated_at' => 'required|date|after_or_equal:training_at',
            'evaluation_result' => 'required|in:passed,failed',
            'level' => 'required|in:observer,supervised,independent',
            'evidence_reference' => 'required|string|max:2000',
            'evaluation_notes' => 'nullable|string|max:3000',
        ]);
        if (!in_array($record->status, ['planned','needs_training','evaluated','suspended'], true)
            && !($record->status === 'authorized' && !$record->isActive())) {
            throw ValidationException::withMessages(['evaluation_result' => 'Aktif veya iptal edilmis yetkiyi dogrudan yeniden degerlendiremezsiniz. Once gerekli yetki islemini yapin.']);
        }
        DB::transaction(function () use ($record, $data) {
            $before = $record->only(['status','evaluation_result','evaluated_at','level','authorized_at','authorized_by','valid_until','next_review_on']);
            $record->fill($data);
            $record->evaluated_by = auth()->id();
            // Reassessment cancels the prior authorization; its audit event remains intact.
            $record->authorized_at = null;
            $record->authorized_by = null;
            $record->valid_until = null;
            $record->next_review_on = null;
            $record->status = $data['evaluation_result'] === 'passed' ? 'evaluated' : 'needs_training';
            $record->save();
            $this->event($record, 'evaluated', ['before' => $before, 'after' => $record->only(['status','evaluation_result','evaluated_at','level','evidence_reference'])]);
        });
        return back()->with('success', 'Metot yetkinlik degerlendirmesi kaydedildi. Bu islem tek basina yetki vermez.');
    }

    public function authorizeMethod(Request $request, Personnel $personnel, PersonnelMethodCompetency $record)
    {
        $this->requireAuthorizedManager();
        $this->owned($personnel, $record);
        $data = $request->validate([
            'authorized_at' => 'required|date',
            'valid_until' => 'nullable|date|after_or_equal:authorized_at',
            'next_review_on' => 'required|date|after_or_equal:authorized_at',
            'notes' => 'required|string|max:3000',
        ]);
        if ($record->status !== 'evaluated' || $record->evaluation_result !== 'passed'
            || $record->level !== 'independent') {
            throw ValidationException::withMessages(['authorized_at' => 'Yetki icin basarili degerlendirme ve bagimsiz yetkinlik seviyesi gereklidir.']);
        }
        if ($record->evaluated_at && $data['authorized_at'] < $record->evaluated_at->toDateString()) {
            throw ValidationException::withMessages(['authorized_at' => 'Yetki tarihi degerlendirmeden once olamaz.']);
        }
        DB::transaction(function () use ($record, $data) {
            $record->fill($data);
            $record->authorized_by = auth()->id();
            $record->status = 'authorized';
            $record->save();
            $this->event($record, 'authorized', [
                'authorized_at' => $record->authorized_at?->toDateString(),
                'valid_until' => $record->valid_until?->toDateString(),
                'next_review_on' => $record->next_review_on?->toDateString(),
                'notes' => $record->notes,
            ]);
        });
        return back()->with('success', 'Metot yetkisi yonetici tarafindan kaydedildi.');
    }

    public function review(Request $request, Personnel $personnel, PersonnelMethodCompetency $record)
    {
        $this->requireAuthorizedManager();
        $this->owned($personnel, $record);
        $data = $request->validate([
            'reviewed_at' => 'required|date',
            'review_result' => 'required|in:satisfactory,unsatisfactory',
            'next_review_on' => 'required_if:review_result,satisfactory|nullable|date|after:reviewed_at',
            'review_notes' => 'required|string|max:3000',
        ]);
        if ($record->status !== 'authorized' || !$record->isActive()) {
            throw ValidationException::withMessages(['reviewed_at' => 'Yalnizca aktif yetkiler izlenebilir.']);
        }
        DB::transaction(function () use ($record, $data) {
            $record->last_reviewed_at = $data['reviewed_at'];
            $record->next_review_on = !empty($data['next_review_on']) ? $data['next_review_on'] : $record->next_review_on;
            if ($data['review_result'] === 'unsatisfactory') {
                $record->status = 'suspended';
            }
            $record->save();
            $this->event($record, 'reviewed', $data + ['status_after' => $record->status]);
        });
        return back()->with('success', 'Metot yetki izleme kaydi olusturuldu.');
    }

    public function suspend(Request $request, Personnel $personnel, PersonnelMethodCompetency $record)
    {
        $this->requireAuthorizedManager();
        $this->owned($personnel, $record);
        $data = $request->validate(['reason' => 'required|string|max:3000']);
        if (!in_array($record->status, ['authorized','evaluated'], true)) {
            throw ValidationException::withMessages(['reason' => 'Bu kayit mevcut durumda askida olmaya uygun degil.']);
        }
        DB::transaction(function () use ($record, $data) {
            $record->status = 'suspended';
            $record->save();
            $this->event($record, 'suspended', ['reason' => $data['reason']]);
        });
        return back()->with('success', 'Metot yetkisi askiya alindi.');
    }
    /** Correct authorization and monitoring dates without revoking competency or rewriting the original event. */
    public function updateDates(Request $request, Personnel $personnel, PersonnelMethodCompetency $record)
    {
        $this->requireAuthorizedManager();
        $this->owned($personnel, $record);
        if ($record->status !== 'authorized') {
            throw ValidationException::withMessages([
                'authorized_at' => 'Tarihler yalnizca yetkilendirilmis metotlarda duzenlenebilir.',
            ]);
        }
        $data = $request->validate([
            'authorized_at' => 'required|date',
            'valid_until' => 'nullable|date|after_or_equal:authorized_at',
            'next_review_on' => 'required|date|after_or_equal:authorized_at',
            'change_reason' => 'required|string|max:2000',
        ]);
        if ($record->evaluated_at && $data['authorized_at'] < $record->evaluated_at->toDateString()) {
            throw ValidationException::withMessages([
                'authorized_at' => 'Yetki tarihi yetkinlik degerlendirmesinden once olamaz.',
            ]);
        }
        DB::transaction(function () use ($record, $data) {
            $before = [
                'authorized_at' => $record->authorized_at?->toDateString(),
                'valid_until' => $record->valid_until?->toDateString(),
                'next_review_on' => $record->next_review_on?->toDateString(),
            ];
            $record->authorized_at = $data['authorized_at'];
            $record->valid_until = $data['valid_until'] ?? null;
            $record->next_review_on = $data['next_review_on'];
            $record->save();
            $this->event($record, 'authorization_dates_updated', [
                'before' => $before,
                'after' => [
                    'authorized_at' => $record->authorized_at?->toDateString(),
                    'valid_until' => $record->valid_until?->toDateString(),
                    'next_review_on' => $record->next_review_on?->toDateString(),
                ],
                'reason' => $data['change_reason'],
            ]);
        });
        return back()->with('success', 'Yetki ve izleme tarihleri guncellendi; degisiklik gecmise kaydedildi.');
    }

}
