<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Models\SupplierEvaluation;
use App\Models\SupplierEvaluationQuestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierEvaluationController extends Controller
{
    public function create(Supplier $supplier)
    {
        $questions = SupplierEvaluationQuestion::where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')->get();

        return view('satinalma.tedarikci_evaluate', compact('supplier', 'questions'));
    }

    public function store(Request $request, Supplier $supplier)
    {
        $validated = $request->validate([
            'answers' => 'required|array',
            'answers.*' => 'required|string|max:500',
        ]);

        return DB::transaction(function () use ($request, $validated, $supplier) {
            $questions = SupplierEvaluationQuestion::where('is_active', true)
                ->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get();

            if ($questions->isEmpty()) {
                throw ValidationException::withMessages(['answers' => 'Once aktif degerlendirme sorusu ekleyin.']);
            }

            $submitted = $validated['answers'];
            $expectedIds = $questions->pluck('id')->map(fn($id) => (string)$id)->sort()->values()->all();
            $submittedIds = array_map('strval', array_keys($submitted));
            sort($submittedIds);
            if ($submittedIds !== $expectedIds) {
                throw ValidationException::withMessages(['answers' => 'Soru listesi degisti. Formu yenileyip tekrar deneyin.']);
            }

            $answerRows = [];
            $earned = 0;
            $maximum = 0;

            foreach ($questions as $question) {
                $options = $question->options_json ?: [];
                $maxPoints = max(array_column($options, 'points'));
                $selected = collect($options)->firstWhere('label', $submitted[$question->id]);
                if ($selected === null) {
                    throw ValidationException::withMessages(['answers' => 'Gecersiz cevap algilandi.']);
                }
                $points = (int)$selected['points'];
                $earned += $points;
                $maximum += $maxPoints;
                $answerRows[] = [
                    'supplier_evaluation_question_id' => $question->id,
                    'question_text_snapshot' => $question->question_text,
                    'answer_text_snapshot' => $selected['label'],
                    'points_awarded' => $points,
                    'max_points_snapshot' => $maxPoints,
                ];
            }

            if ($maximum === 0) {
                throw ValidationException::withMessages(['answers' => 'Toplam puan sifir olamaz.']);
            }
            $score = (int) round($earned * 100 / $maximum);
            $status = $score >= 80
                ? 'Uzun dönem çalışılır (Listeye eklenir)'
                : ($score >= 60 ? 'Üç yıl içinde iyileştirme istenir (Listeye eklenir)' : 'Çalışılmaz (İyileştirme istenir)');

            // Eski sabit soru sutunlari artik kullanilmiyor: NULL kalir.
            $evaluation = SupplierEvaluation::create([
                'supplier_id' => $supplier->id,
                'user_id' => $request->user()->id,
                'evaluation_date' => now(),
                'title' => $request->user()->title ?? null,
                'score' => $score,
                'status' => $status,
            ]);

            $evaluation->answers()->createMany($answerRows);
            // Changes score only. It does not automatically approve/reject a supplier.
            $supplier->update(['performance_score' => $score]);

            return redirect()->route('suppliers.show', $supplier->id)
                ->with('success', "Degerlendirme kaydedildi. Puan: {$score}/100");
        });
    }
}
