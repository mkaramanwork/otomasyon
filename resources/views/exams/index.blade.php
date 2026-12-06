@extends('layouts.admin')
@section('title','Sınav Yönetimi')
@section('content')
{{-- V2.0 uyumluluk: eski ExamController::index() bu degiskeni view'a gecirmese bile sayfa acilsin. --}}
@php
    $examCurrentUser = auth()->user();
    $canManage = isset($canManage)
        ? (bool) $canManage
        : ($examCurrentUser !== null && (
            $examCurrentUser->can('exams.manage') ||
            $examCurrentUser->hasAnyRole(['admin', 'Admin', 'super-admin', 'Super Admin', 'Yonetici', 'Yönetici'])
        ));
@endphp
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="container-fluid">

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Sınav Yönetimi</h4>
    <div class="ms-auto">
        @if($canManage)
        <a href="{{ route('questions.index') }}" class="btn btn-warning me-2">
            <i class="fas fa-list"></i> Soru Listesi
        </a>
        <a href="{{ route('questions.create') }}" class="btn btn-danger me-2">
            <i class="fas fa-question"></i> Soru Ekle
        </a>
        <a href="{{ route('exams.create') }}" class="btn btn-success">
            <i class="fas fa-plus"></i> Yeni Sınav Oluştur
        </a>
        @endif
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

<!-- Kritik Sınavlar -->
@if($criticalExams->count())
<div class="card mb-4">
    <div class="card-header bg-transparent">Çözülmesi Gereken Kritik Sınavlar</div>
    <div class="card-body">
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>Başlık</th>
                    <th>Kategori</th>
                    <th>Soru Sayısı</th>
                    <th>Durum</th>
                    <th>Çöz</th>
                    <th>Detay</th>
                    <th>İşlemler</th>
                    <th>QR Kod</th>
                </tr>
            </thead>
            <tbody>
                @foreach($criticalExams as $exam)
                <tr>
                    <td>{{ $exam->title }}</td>
                    <td>{{ $exam->category->name }}</td>
                    <td>{{ $exam->question_count }}</td>
                    <td><span class="badge bg-danger">Çözülmedi</span></td>
                    <td>@if($exam->assignments->contains(fn($a) => (int)$a->user_id === (int)auth()->id() && !$a->completed))<a href="{{ route('exams.solve',$exam->id) }}" class="btn btn-info btn-sm">Çöz</a>@else — @endif</td>
                    <td>@if($canManage)<a href="{{ route('exams.show',$exam->id) }}" class="btn btn-outline-secondary btn-sm">Göster</a>@endif</td> <!-- -->
                    <td>
                        @if($canManage)
                        <a href="{{ route('exams.edit',$exam->id) }}" class="btn btn-warning btn-sm">Güncelle</a>
                        <form action="{{ route('exams.destroy',$exam->id) }}" method="POST" style="display:inline;" onsubmit="return confirm('Silmek istediğine emin misin?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-sm">Sil</button>
                        </form>
                        @endif
                    </td>
                    <td>@if($canManage){!! QrCode::size(64)->generate(route('exams.solve',$exam->id)) !!}@else — @endif</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<!-- Genel Sınav Listesi -->
<table class="table table-bordered">
    <thead>
        <tr>
            <th>Başlık</th>
            <th>Kategori</th>
            <th>Soru Sayısı</th>
            <th>Durum</th>
            <th>Sonuç</th>
            <th>Detay</th>
            <th>İşlemler</th>
            <th>QR Kod</th>
        </tr>
    </thead>
    <tbody>
        @forelse($exams as $exam)
        <tr>
            <td>{{ $exam->title }}</td>
            <td>{{ $exam->category->name }}</td>
            <td>{{ $exam->question_count }}</td>
            <td>
                @if($exam->assignments->where('completed',0)->count())
                    <span class="badge bg-warning">Beklemede</span>
                @else
                    <span class="badge bg-success">{{ $exam->assignments->count() ? 'Tamamlandı' : 'Atanmadı' }}</span>
                @endif
            </td>
            <td>@if($exam->assignments->contains(fn($a) => (int)$a->user_id === (int)auth()->id() && $a->completed))<a href="{{ route('exams.results',$exam->id) }}" class="btn btn-outline-info btn-sm">Sonuç</a>@elseif($canManage)<a href="{{ route('exams.show',$exam->id) }}" class="btn btn-outline-secondary btn-sm">Atamalar</a>@else — @endif</td>
            <td>@if($canManage)<a href="{{ route('exams.show',$exam->id) }}" class="btn btn-outline-secondary btn-sm">Göster</a>@endif</td> <!-- -->
            <td>
                @if($canManage)
                <a href="{{ route('exams.edit',$exam->id) }}" class="btn btn-warning btn-sm">Güncelle</a>
                <form action="{{ route('exams.destroy',$exam->id) }}" method="POST" style="display:inline;" onsubmit="return confirm('Silmek istediğine emin misin?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm">Sil</button>
                </form>
                @endif
            </td>
            <td>@if($canManage){!! QrCode::size(64)->generate(route('exams.solve',$exam->id)) !!}@else — @endif</td>
        </tr>
        @empty
        <tr>
            <td colspan="8" class="text-center">Henüz sınav tanımlı değil</td>
        </tr>
        @endforelse
    </tbody>
</table>
</div>
@endsection