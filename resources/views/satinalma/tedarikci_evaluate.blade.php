@extends('layouts.admin')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>Tedarikçi Değerlendirme: {{ $supplier->name }}</h4>
        <a href="{{ route('suppliers.questions.index') }}" class="btn btn-outline-primary">Soruları Yönet</a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    @if($questions->isEmpty())
        <div class="alert alert-warning">Henüz aktif değerlendirme sorusu yok. Önce <a href="{{ route('suppliers.questions.index') }}">+ Soru Ekle</a> ile soruları tanımlayın.</div>
    @else
        <form action="{{ route('suppliers.evaluate.store', $supplier->id) }}" method="POST" id="evaluationForm">
            @csrf
            @foreach($questions as $question)
                @php($maxPoints = collect($question->options_json)->max('points'))
                <div class="card mb-3">
                    <div class="card-body">
                        <label for="answer_{{ $question->id }}" class="form-label fw-semibold">{{ $loop->iteration }}. {{ $question->question_text }}</label>
                        <select id="answer_{{ $question->id }}" name="answers[{{ $question->id }}]" class="form-select score-input" required data-max="{{ $maxPoints }}">
                            <option value="">Seçiniz</option>
                            @foreach($question->options_json as $option)
                                <option value="{{ $option['label'] }}" data-points="{{ $option['points'] }}" @selected(old('answers.'.$question->id) === $option['label'])>
                                    {{ $option['label'] }} ({{ $option['points'] }} puan)
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endforeach
            <div class="alert alert-info"><strong>Puan:</strong> <span id="totalScore">—</span> / 100 <span id="scoreStatus"></span></div>
            <button type="submit" class="btn btn-success">Değerlendirmeyi Kaydet</button>
            <a href="{{ route('suppliers.show', $supplier->id) }}" class="btn btn-secondary">Geri</a>
        </form>
    @endif
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const selects = Array.from(document.querySelectorAll('.score-input'));
    if (!selects.length) return;
    const update = () => {
        const complete = selects.every(s => s.value !== '');
        const max = selects.reduce((n,s) => n + Number(s.dataset.max), 0);
        const points = selects.reduce((n,s) => n + Number(s.selectedOptions[0]?.dataset.points || 0), 0);
        const score = complete && max > 0 ? Math.round(points * 100 / max) : null;
        document.getElementById('totalScore').textContent = score === null ? '—' : String(score);
        document.getElementById('scoreStatus').textContent = score === null ? ' — Tüm soruları cevaplayın' :
            (score >= 80 ? ' — Uzun dönem çalışılır' : score >= 60 ? ' — İyileştirme istenir' : ' — Çalışılmaz');
    };
    selects.forEach(s => s.addEventListener('change', update));
    update();
});
</script>
@endsection
