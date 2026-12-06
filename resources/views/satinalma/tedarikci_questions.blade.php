@extends('layouts.admin')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>Tedarikçi Değerlendirme Soruları</h4>
        <a href="{{ route('suppliers.index') }}" class="btn btn-secondary">Tedarikçilere Dön</a>
    </div>
    @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <p class="text-muted">Seçenekleri her satıra <code>Seçenek | Puan</code> biçiminde yazın. Puanlar 0-100 arası tam sayı olmalı. Geçmiş cevaplar soru düzenlense bile korunur.</p>

    <div class="accordion mb-4" id="questionsAccordion">
        @foreach($questions as $question)
            <div class="accordion-item">
                <h2 class="accordion-header" id="heading{{ $question->id }}">
                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#question{{ $question->id }}">
                        {{ $question->question_text }} &nbsp; <small class="text-muted">({{ $question->is_active ? 'Aktif' : 'Pasif' }})</small>
                    </button>
                </h2>
                <div id="question{{ $question->id }}" class="accordion-collapse collapse" data-bs-parent="#questionsAccordion">
                    <div class="accordion-body">
                        <form method="POST" action="{{ route('suppliers.questions.update', $question->id) }}">
                            @csrf @method('PUT')
                            <div class="mb-2"><label class="form-label">Soru</label><input name="question_text" value="{{ $question->question_text }}" class="form-control" maxlength="500" required></div>
                            <div class="mb-2"><label class="form-label">Cevap Seçenekleri</label><textarea name="options_text" rows="4" class="form-control" required>@foreach($question->options_json as $option){{ $option['label'] }} | {{ $option['points'] }}{{ !$loop->last ? "\n" : '' }}@endforeach</textarea></div>
                            <div class="mb-2"><label class="form-label">Sıra</label><input type="number" min="0" name="sort_order" value="{{ $question->sort_order }}" class="form-control" required></div>
                            <input type="hidden" name="is_active" value="0">
                            <div class="form-check mb-2"><input id="active{{ $question->id }}" type="checkbox" class="form-check-input" name="is_active" value="1" @checked($question->is_active)><label for="active{{ $question->id }}" class="form-check-label">Aktif</label></div>
                            <button class="btn btn-warning" type="submit">Soruyu Güncelle</button>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <button class="btn btn-primary mb-3" type="button" data-bs-toggle="collapse" data-bs-target="#createQuestion" aria-expanded="{{ $questions->isEmpty() ? 'true' : 'false' }}">+ Soru Ekle</button>
    <div id="createQuestion" class="collapse {{ $questions->isEmpty() ? 'show' : '' }}">
        <div class="card"><div class="card-body">
            <form method="POST" action="{{ route('suppliers.questions.store') }}">
                @csrf
                <div class="mb-3"><label class="form-label">Yeni Soru</label><input name="question_text" class="form-control" value="{{ old('question_text') }}" required maxlength="500"></div>
                <div class="mb-3"><label class="form-label">Cevap Seçenekleri (her satır Seçenek | Puan)</label><textarea name="options_text" rows="4" class="form-control" required placeholder="Evet | 25&#10;Hayır | 0">{{ old('options_text') }}</textarea></div>
                <div class="mb-3"><label class="form-label">Sıra</label><input name="sort_order" type="number" min="0" value="{{ old('sort_order', ($questions->max('sort_order') ?? 0) + 1) }}" class="form-control" required></div>
                <input type="hidden" name="is_active" value="0">
                <div class="form-check mb-3"><input id="newActive" type="checkbox" name="is_active" value="1" class="form-check-input" checked><label for="newActive" class="form-check-label">Aktif</label></div>
                <button type="submit" class="btn btn-success">Soruyu Kaydet</button>
            </form>
        </div></div>
    </div>
</div>
@endsection
