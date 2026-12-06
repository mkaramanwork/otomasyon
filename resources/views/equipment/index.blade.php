@extends('layouts.admin')
@section('title', 'Cihaz Yönetimi')
@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>Cihaz Yönetimi</h4>
        <a href="{{ route('equipment.create') }}" class="btn btn-primary">+ Cihaz Ekle</a>
    </div>

    @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
    @if(session('warning')) <div class="alert alert-warning">{{ session('warning') }}</div> @endif
    @if(session('error')) <div class="alert alert-danger">{{ session('error') }}</div> @endif
    @if($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif

    {{-- Kalibrasyon uyarilari icin sade ve sabit aciklama alani. --}}
    <div class="card border-info mb-3">
        <div class="card-body py-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <strong class="me-2">Kalibrasyon takip esikleri:</strong>
                <span class="badge bg-success">61+ gün: Güncel</span>
                <span class="badge bg-warning text-dark">31–60 gün: Yaklaşıyor</span>
                <span class="badge bg-danger">0–30 gün: Kritik / E-posta hatırlatması</span>
                <span class="badge bg-dark">Tarihi geçen: Gecikmiş / E-posta hatırlatması</span>
            </div>
            <small class="text-muted d-block mt-1">Kalibrasyon uyarıları yalnızca aktif cihazlar içindir. Liste açıldığında hatırlatma e-postası kontrol edilir; tarih güncellenince kalan gün yeniden hesaplanır.</small>
        </div>
    </div>

    @if($activeEquipments->count() || $inactiveEquipments->count() || $outOfServiceEquipments->count())
    <ul class="nav nav-pills mb-3" role="tablist">
        @if($activeEquipments->count())
            <li class="nav-item"><a class="nav-link active" data-bs-toggle="pill" href="#activeDevices" role="tab">Aktif ({{ $activeEquipments->count() }})</a></li>
        @endif
        @if($inactiveEquipments->count())
            <li class="nav-item"><a class="nav-link {{ !$activeEquipments->count() ? 'active' : '' }}" data-bs-toggle="pill" href="#inactiveDevices" role="tab">Pasif ({{ $inactiveEquipments->count() }})</a></li>
        @endif
        @if($outOfServiceEquipments->count())
            <li class="nav-item"><a class="nav-link {{ !$activeEquipments->count() && !$inactiveEquipments->count() ? 'active' : '' }}" data-bs-toggle="pill" href="#serviceDevices" role="tab">Servis Dışı ({{ $outOfServiceEquipments->count() }})</a></li>
        @endif
    </ul>
    @else
        <div class="alert alert-light border">Henüz cihaz kaydı bulunmuyor. Yeni cihaz ekleyerek başlayabilirsiniz.</div>
    @endif

    {{-- Sadece aktif cihazlarin eski 30 gun takibi; gecikenler ayri gorunur. --}}
    @foreach([
        ['title' => 'Kalibrasyon Süresi Geçmiş Aktif Cihazlar', 'items' => $overdueEquipments, 'style' => 'danger'],
        ['title' => 'Kalibrasyonu 0–30 Gün İçinde Dolacak Aktif Cihazlar', 'items' => $upcomingEquipments, 'style' => 'warning'],
    ] as $alertGroup)
        @if($alertGroup['items']->count())
        <div class="card mb-3 border-{{ $alertGroup['style'] }}">
            <div class="card-header bg-{{ $alertGroup['style'] }} {{ $alertGroup['style'] === 'warning' ? 'text-dark' : 'text-white' }}">
                <strong>{{ $alertGroup['title'] }}</strong> ({{ $alertGroup['items']->count() }})
            </div>
            <div class="card-body table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0">
                    <thead><tr><th>Kod</th><th>Cihaz</th><th>Geçerlilik</th><th>Durum</th><th>Detay</th></tr></thead>
                    <tbody>
                        @forelse($alertGroup['items'] as $eq)
                            <tr>
                                <td>{{ $eq->tag }}</td>
                                <td>{{ $eq->name }}</td>
                                <td>{{ $eq->calibration_valid_until }}</td>
                                <td>
                                    @if($eq->days_left < 0)
                                        <span class="badge bg-danger">{{ abs($eq->days_left) }} gün gecikti</span>
                                    @else
                                        <span class="badge bg-warning text-dark">{{ $eq->days_left }} gün kaldı</span>
                                    @endif
                                </td>
                                <td><a href="{{ route('equipment.show', $eq->id) }}" class="btn btn-sm btn-outline-primary">Detay</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted">Bu grupta cihaz yok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @endif
    @endforeach

    <div class="tab-content">
        @foreach([
            ['id' => 'activeDevices', 'label' => 'Aktif Cihazlar', 'items' => $activeEquipments],
            ['id' => 'inactiveDevices', 'label' => 'Pasif Cihazlar', 'items' => $inactiveEquipments],
            ['id' => 'serviceDevices', 'label' => 'Servis Dışı Cihazlar', 'items' => $outOfServiceEquipments],
        ] as $group)
            @if($group['items']->count())
            <div class="tab-pane fade {{ $group['id'] === 'activeDevices' ? 'show active' : ($group['id'] === 'inactiveDevices' && !$activeEquipments->count() ? 'show active' : ($group['id'] === 'serviceDevices' && !$activeEquipments->count() && !$inactiveEquipments->count() ? 'show active' : '')) }}" id="{{ $group['id'] }}" role="tabpanel">
                <div class="card mb-4">
                    <div class="card-header"><strong>{{ $group['label'] }}</strong> ({{ $group['items']->count() }})</div>
                    <div class="card-body table-responsive">
                        <table class="table table-bordered table-hover align-middle">
                            <thead><tr>
                                <th>Kod</th><th>Cihaz Adı</th><th>Model</th><th>Seri No</th>
                                <th>Durum</th><th>Kalibrasyon Geçerlilik</th><th>Kalan Gün</th>
                                <th>Detay</th><th>İşlemler</th><th>Sertifika</th>
                            </tr></thead>
                            <tbody>
                            @forelse($group['items'] as $eq)
                                <tr>
                                    <td>{{ $eq->tag }}</td>
                                    <td>{{ $eq->name }}</td>
                                    <td>{{ $eq->model }}</td>
                                    <td>{{ $eq->serial_no }}</td>
                                    <td>
                                        @if($eq->status === 'active') <span class="badge bg-success">Aktif</span>
                                        @elseif($eq->status === 'inactive') <span class="badge bg-secondary">Pasif</span>
                                        @else <span class="badge bg-danger">Servis Dışı</span> @endif
                                    </td>
                                    <td>{{ $eq->calibration_valid_until ?: '-' }}</td>
                                    <td>
                                        @if($eq->days_left === null)
                                            <span class="text-muted">Tarih yok</span>
                                        @elseif($eq->days_left < 0)
                                            <span class="badge bg-danger">{{ abs($eq->days_left) }} gün geçti</span>
                                        @elseif($eq->days_left <= 30)
                                            <span class="badge bg-danger">{{ $eq->days_left }} gün</span>
                                        @elseif($eq->days_left <= 60)
                                            <span class="badge bg-warning text-dark">{{ $eq->days_left }} gün</span>
                                        @else
                                            <span class="badge bg-success">{{ $eq->days_left }} gün</span>
                                        @endif
                                    </td>
                                    <td><a href="{{ route('equipment.show', $eq->id) }}" class="btn btn-sm btn-info">Detay</a></td>
                                    <td>
                                        <a href="{{ route('equipment.edit', $eq->id) }}" class="btn btn-sm btn-warning">Güncelle</a>
                                        <form action="{{ route('equipment.destroy', $eq->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Bu cihazı ve bağlı kayıtları silmek istediğinizden emin misiniz?')">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Sil</button>
                                        </form>
                                    </td>
                                    <td>
                                        @if($eq->latest_calibration_for_list && $eq->latest_calibration_for_list->certificate_file)
                                            <a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="{{ route('equipment.show', ['equipment' => $eq->id, 'certificate_id' => $eq->latest_calibration_for_list->id]) }}">PDF Aç</a>
                                        @else
                                            <span class="text-muted">PDF yok</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="10" class="text-center text-muted">Bu durumda cihaz bulunmuyor.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @endif
        @endforeach
    </div>
</div>
@endsection
