@extends('layouts.admin')
@section('title','Doküman Güncelle')
@section('content')
<div class="container">
    <h4>✏️ Doküman Güncelle</h4>
    @if($document->status === 'arsiv')
        <div class="alert alert-info">Bu doküman arşivdedir. Güncel listeye döndürmek için aşağıdaki <strong>Durum</strong> alanını <strong>Güncel</strong> olarak değiştirip kaydedin. Eski revizyon geçmişi korunacaktır.</div>
    @endif
    <p class="text-muted">Doküman bilgilerini burada güncelleyebilirsiniz. Yeni dosya revizyonunu dokümanın detay ekranından ekleyin.</p>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('warning'))<div class="alert alert-warning">{{ session('warning') }}</div>@endif
    @if($errors->any())
        <div class="alert alert-danger"><strong>Bilgiler kaydedilemedi.</strong>
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form action="{{ route('documents.update',$document->id) }}" method="POST">
        @csrf
        @method('PUT')
        <div class="mb-3">
            <label for="doc_no" class="form-label">Doküman No</label>
            <input id="doc_no" class="form-control" value="{{ $document->doc_no }}" readonly>
        </div>
        <div class="mb-3">
            <label for="title" class="form-label">Doküman Adı</label>
            <input id="title" type="text" name="title" class="form-control @error('title') is-invalid @enderror" value="{{ old('title',$document->title) }}" required>
        </div>
        <div class="mb-3">
            <label for="revision_no" class="form-label">Revizyon No</label>
            <input id="revision_no" type="number" min="0" name="revision_no" class="form-control @error('revision_no') is-invalid @enderror" value="{{ old('revision_no',$document->revision_no) }}" {{ $document->revisions_count > 0 ? 'readonly' : '' }} required>
            @if($document->revisions_count > 0)
                <div class="form-text">Dosyalı revizyon geçmişi mevcut. Revizyon numarası burada değiştirilemez; <a href="{{ route('documents.show',$document->id) }}">detay ekranından yeni revizyon ekleyin</a>.</div>
            @endif
        </div>
        @foreach(['publish_date'=>'Yayın Tarihi','last_revision_date'=>'Son Revizyon Tarihi','review_date'=>'Gözden Geçirme Tarihi'] as $field=>$label)
            <div class="mb-3">
                <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                <input id="{{ $field }}" type="date" name="{{ $field }}" class="form-control @error($field) is-invalid @enderror" value="{{ old($field, $document->{$field} ? \Illuminate\Support\Carbon::parse($document->{$field})->format('Y-m-d') : '') }}" {{ $field === 'publish_date' ? 'required' : '' }}>
            </div>
        @endforeach
        <div class="mb-3">
            <label for="revision_reason" class="form-label">Revizyon Nedeni</label>
            <textarea id="revision_reason" name="revision_reason" rows="3" class="form-control @error('revision_reason') is-invalid @enderror">{{ old('revision_reason',$document->revision_reason) }}</textarea>
        </div>
        <div class="mb-3">
            <label for="status" class="form-label">Durum</label>
            <select id="status" name="status" class="form-select @error('status') is-invalid @enderror" required>
                <option value="guncel" {{ old('status',$document->status)==='guncel' ? 'selected' : '' }}>Güncel</option>
                <option value="arsiv" {{ old('status',$document->status)==='arsiv' ? 'selected' : '' }}>Arşiv</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">{{ $document->status === 'arsiv' ? 'Değişiklikleri Kaydet / Geri Yükle' : 'Güncelle' }}</button>
        <a href="{{ route('documents.index') }}" class="btn btn-secondary">İptal</a>
    </form>
</div>
@endsection
