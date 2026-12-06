<?php

namespace App\Http\Controllers;

use App\Models\SupplierEvaluationQuestion;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SupplierEvaluationQuestionController extends Controller
{
    public function index()
    {
        $questions = SupplierEvaluationQuestion::orderBy('sort_order')->orderBy('id')->get();
        return view('satinalma.tedarikci_questions', compact('questions'));
    }

    public function store(Request $request)
    {
        $data = $this->validatedData($request);
        SupplierEvaluationQuestion::create($data);
        return redirect()->route('suppliers.questions.index')->with('success', 'Soru eklendi.');
    }

    public function update(Request $request, SupplierEvaluationQuestion $question)
    {
        $data = $this->validatedData($request);
        $question->update($data);
        return redirect()->route('suppliers.questions.index')->with('success', 'Soru guncellendi. Gecmis cevaplar korundu.');
    }

    private function validatedData(Request $request): array
    {
        $data = $request->validate([
            'question_text' => 'required|string|max:500',
            'options_text' => 'required|string|max:8000',
            'sort_order' => 'required|integer|min:0|max:100000',
            'is_active' => 'nullable|boolean',
        ]);

        $lines = preg_split('/\r\n|\n|\r/', trim($data['options_text']));
        $options = [];
        $labels = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $parts = explode('|', $line);
            if (count($parts) !== 2) {
                throw ValidationException::withMessages(['options_text' => 'Her satir: Secenek | Puan biciminde olmali.']);
            }
            $label = trim($parts[0]);
            $rawPoints = trim($parts[1]);
            if ($label === '' || mb_strlen($label) > 500 || !ctype_digit($rawPoints) || (int)$rawPoints > 100) {
                throw ValidationException::withMessages(['options_text' => 'Secenek bos olamaz; puan 0-100 arasinda tam sayi olmali.']);
            }
            $key = mb_strtolower($label);
            if (isset($labels[$key])) {
                throw ValidationException::withMessages(['options_text' => 'Bir soruda ayni secenek iki kez bulunamaz.']);
            }
            $labels[$key] = true;
            $options[] = ['label' => $label, 'points' => (int)$rawPoints];
        }
        if (count($options) < 2 || max(array_column($options, 'points')) === 0) {
            throw ValidationException::withMessages(['options_text' => 'En az iki secenek ve en az bir pozitif puan gerekli.']);
        }

        return [
            'question_text' => $data['question_text'],
            'options_json' => $options,
            'sort_order' => $data['sort_order'],
            'is_active' => (bool)($data['is_active'] ?? false),
        ];
    }
}
