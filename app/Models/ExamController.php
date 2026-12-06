<?php
namespace App\Http\Controllers;

use App\Models\{User, Exam, Category, Question, ExamAssignment, Answer};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Log, Mail};
use Illuminate\Validation\Rule;

class ExamController extends Controller
{
    private function manager(): void
    {
        abort_unless(auth()->check(), 403);
        // Kurumun mevcut Spatie rolleri / permission tanimi uzerinden yonetim izni.
        $u = auth()->user();
        abort_unless($u->can('exams.manage') || ($u->hasAnyRole(['admin','Admin','super-admin','Super Admin','Yonetici','Yönetici'])), 403, 'Sinav yonetim yetkiniz bulunmuyor.');
    }

    public function index()
    {
        abort_unless(auth()->check(), 403);
        $canManage = auth()->user()->can('exams.manage') || auth()->user()->hasAnyRole(['admin','Admin','super-admin','Super Admin','Yonetici','Yönetici']);
        $exams = Exam::with(['category', 'assignments.user'])->latest('id')->get();
        if (!$canManage) $exams = $exams->filter(fn ($exam) => $exam->assignments->contains('user_id', auth()->id()));
        $criticalExams = $exams->filter(fn ($exam) => $exam->assignments->contains(fn ($a) => !$a->completed && ($canManage || (int) $a->user_id === (int) auth()->id())));
        return view('exams.index', compact('exams', 'criticalExams', 'canManage'));
    }

    public function create()
    {
        $this->manager();
        return view('exams.create', ['categories' => Category::orderBy('name')->get(), 'questions' => Question::with('category')->get()]);
    }

    private function examInput(Request $request): array
    {
        return $request->validate([
            'title' => 'required|string|max:255',
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'question_ids' => 'required|array|min:1',
            'question_ids.*' => ['required', 'integer', 'distinct', Rule::exists('questions', 'id')],
        ]);
    }

    public function store(Request $request)
    {
        $this->manager(); $data = $this->examInput($request);
        $category = (int) $data['category_id'];
        abort_unless(Question::whereIn('id', $data['question_ids'])->where('category_id', $category)->count() === count($data['question_ids']), 422, 'Secilen sorular sinav kategorisiyle eslesmiyor.');
        DB::transaction(function () use ($data) {
            $exam = Exam::create(['title' => $data['title'], 'category_id' => $data['category_id'], 'question_count' => count($data['question_ids']), 'created_by' => auth()->id()]);
            $exam->questions()->sync($data['question_ids']);
        });
        return redirect()->route('exams.index')->with('success', 'Sinav olusturuldu.');
    }

    public function assign(Request $request, Exam $exam)
    {
        $this->manager();
        $data = $request->validate(['user_ids' => 'required|array|min:1', 'user_ids.*' => 'required|integer|distinct|exists:users,id']);
        if (!$exam->questions()->exists()) return back()->withErrors(['user_ids' => 'Soru icermeyen sinav atanamaz.']);
        $added=0;
        foreach ($data['user_ids'] as $uid) {
            if (!ExamAssignment::where('exam_id', $exam->id)->where('user_id', $uid)->exists()) {
                ExamAssignment::create(['exam_id'=>$exam->id,'user_id'=>$uid,'assigned_at'=>now(),'completed'=>0]);$added++;
            }
        }
        return back()->with('success', $added.' yeni sinav atamasi yapildi. Zaten atanmis kullanicilar atlandi.');
    }

    private function ownAssignment(Exam $exam): ExamAssignment
    {
        abort_unless(auth()->check(), 403);
        return $exam->assignments()->where('user_id', auth()->id())->orderBy('id')->firstOrFail();
    }

    public function solve(Exam $exam)
    {
        $assignment = $this->ownAssignment($exam);
        if ($assignment->completed) return redirect()->route('exams.results', $exam)->with('success','Bu sinav daha once tamamlandi.');
        $exam->load('category','questions');
        abort_if($exam->questions->isEmpty(), 404, 'Sinavda soru bulunmuyor.');
        return view('exams.solve', compact('exam', 'assignment'));
    }

    public function submit(Request $request, Exam $exam)
    {
        abort_unless(auth()->check(), 403);
        $exam->load('questions');
        if ($exam->questions->isEmpty()) return back()->withErrors(['answers'=>'Sinav bos.']);
        $data=$request->validate(['answers'=>'required|array', 'answers.*'=>['required', Rule::in(['A','B','C','D'])]]);
        $ids=$exam->questions->pluck('id')->map(fn($id)=>(string)$id)->all();
        if (count($data['answers']) !== count($ids) || array_diff(array_keys($data['answers']), $ids) || array_diff($ids, array_keys($data['answers']))) {
            return back()->withErrors(['answers'=>'Tum sorulari yanitlayin.'])->withInput();
        }
        // Kilit + transaction: tekrar gonderim ve kismi cevap kayitlarini engeller.
        $result=DB::transaction(function () use ($exam,$data) {
            $assignment=ExamAssignment::where('exam_id',$exam->id)->where('user_id',auth()->id())->orderBy('id')->lockForUpdate()->firstOrFail();
            if ($assignment->completed || $assignment->answers()->exists()) return false;
            foreach ($exam->questions as $q) {
                $given=$data['answers'][$q->id];
                Answer::create(['assignment_id'=>$assignment->id,'question_id'=>$q->id,'selected_option'=>$given,'is_correct'=>$given===$q->correct_option]);
            }
            $assignment->update(['completed'=>1]);
            return true;
        });
        if (!$result) return redirect()->route('exams.results',$exam)->with('success','Sinav daha once kaydedildi; cevaplar tekrar yazilmadi.');
        // Mail arizasi kaydedilmis sinavi geri almamalidir. Alici .env ile istege baglidir.
        $recipient=trim((string)config('mail.exam_result_to', env('EXAM_RESULT_TO', '')));
        if ($recipient && filter_var($recipient,FILTER_VALIDATE_EMAIL)) {
            try { Mail::raw('Sinav tamamlandi: '.$exam->title.' / Kullanici: '.auth()->user()->name, fn ($mail) => $mail->to($recipient)->subject('MKWeP Sinav Tamamlandi')); }
            catch (\Throwable $e) { Log::warning('Sinav sonucu e-postasi gonderilemedi', ['exam_id'=>$exam->id,'message'=>$e->getMessage()]); }
        }
        return redirect()->route('exams.results',$exam)->with('success','Sinav sonucunuz kaydedildi.');
    }

    public function results(Exam $exam)
    {
        $assignment=$this->ownAssignment($exam);
        abort_unless($assignment->completed, 403, 'Sinav henuz tamamlanmadi.');
        $assignment->load('answers.question');$exam->load('category','questions');
        return view('exams.results',compact('exam','assignment'));
    }

    public function edit(Exam $exam)
    {
        $this->manager();
        if ($exam->assignments()->where('completed',1)->exists()) return redirect()->route('exams.show',$exam)->withErrors(['exam'=>'Sonuclanmis sinavin soru yapisi degistirilemez.']);
        $exam->load('questions');
        return view('exams.edit',['exam'=>$exam,'categories'=>Category::orderBy('name')->get(),'questions'=>Question::with('category')->get()]);
    }
    public function show(Exam $exam)
    {
        $this->manager();
        $exam->load('category','questions.category','assignments.user','assignments.answers');
        $users=User::orderBy('name')->get();return view('exams.show',compact('exam','users'));
    }
    public function update(Request $request, Exam $exam)
    {
        $this->manager();
        if ($exam->assignments()->where('completed',1)->exists()) return back()->withErrors(['exam'=>'Tamamlanan sinavin sorulari degistirilemez.']);
        $data=$this->examInput($request);
        if (Question::whereIn('id',$data['question_ids'])->where('category_id',$data['category_id'])->count()!==count($data['question_ids'])) return back()->withErrors(['question_ids'=>'Tum sorular secilen kategoriye ait olmali.']);
        DB::transaction(function() use ($exam,$data) {
            $exam->update(['title'=>$data['title'],'category_id'=>$data['category_id'],'question_count'=>count($data['question_ids'])]);
            $exam->questions()->sync($data['question_ids']);
        });
        return redirect()->route('exams.index')->with('success','Sinav guncellendi.');
    }
    public function assignForm(Exam $exam)
    {
        $this->manager();return view('exams.assign',['exam'=>$exam,'users'=>User::orderBy('name')->get()]);
    }
    public function destroy(Exam $exam)
    {
        $this->manager();
        if ($exam->assignments()->exists()) return back()->withErrors(['exam'=>'Atanmis sinav silinemez. Sonuc ve atama kayitlari korunuyor.']);
        $exam->questions()->detach();$exam->delete();return redirect()->route('exams.index')->with('success','Atanmamis sinav silindi.');
    }
}
