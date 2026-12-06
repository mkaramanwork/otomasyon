@extends('layouts.admin')
@section('title','Sınav Çöz')
@section('content')
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="container">

    <!-- Sınav Bilgileri -->
    <div class="card mb-4">
        <div class="card-header bg-transparent">{{ $exam->title }} Çözüm</div>
        <div class="card-body">
            <p><strong>Kategori:</strong> {{ $exam->category->name }}</p>
            <p><strong>Soru Sayısı:</strong> {{ $exam->questions->count() }}</p>
        </div>
    </div>

    <!-- Sınav Soruları -->
    <div class="card">
        <div class="card-header bg-transparent">Sorular</div>
        <div class="card-body">
            <form id="mk-exam-form" action="{{ route('exams.submit',$exam->id) }}" method="POST">
                @csrf

                @foreach($exam->questions as $index => $q)
                <div class="mb-4">
                    <h5>{{ $index+1 }}. {{ $q->question_text }}</h5>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="answers[{{ $q->id }}]" value="A" required>
                        <label class="form-check-label">A) {{ $q->option_a }}</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="answers[{{ $q->id }}]" value="B">
                        <label class="form-check-label">B) {{ $q->option_b }}</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="answers[{{ $q->id }}]" value="C">
                        <label class="form-check-label">C) {{ $q->option_c }}</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="answers[{{ $q->id }}]" value="D">
                        <label class="form-check-label">D) {{ $q->option_d }}</label>
                    </div>
                </div>
                @endforeach

                <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap"><span id="mk-exam-progress" class="text-body-secondary small">0 / {{ $exam->questions->count() }} soru yanıtlandı</span><button id="mk-exam-send" type="submit" class="btn btn-success">Sınavı Bitir</button></div>
            </form>
        </div>
    </div>

</div>
<script>
document.addEventListener('DOMContentLoaded',function(){
 const form=document.getElementById('mk-exam-form'); if(!form)return;
 const out=document.getElementById('mk-exam-progress');const button=document.getElementById('mk-exam-send');
 const total={{ $exam->questions->count() }};
 const refresh=()=>{const answered=new Set(Array.from(form.querySelectorAll('input[type=radio]:checked')).map(x=>x.name)).size;out.textContent=answered+' / '+total+' soru yanıtlandı';};
 form.addEventListener('change',refresh);refresh();
 form.addEventListener('submit',function(e){if(form.dataset.sent==='1'){e.preventDefault();return;} if(!confirm('Sınavı tamamlamak istiyor musunuz? Yanıtlar tekrar değiştirilemeyecek.')){e.preventDefault();return;}form.dataset.sent='1';button.disabled=true;});
});
</script>
@endsection