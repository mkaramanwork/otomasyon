@extends('layouts.admin')
@section('title','Cihaz Detay')
@section('content')
<div class="container">
    <h4>{{ $equipment->name }} ({{ $equipment->tag }})</h4>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('warning'))
        <div class="alert alert-warning">{{ session('warning') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger"><strong>Islem tamamlanamadi:</strong>
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif


    <!-- QR Kod -->
    <div class="mb-3">
        {!! QrCode::size(150)->generate(route('equipment.show',$equipment->id)) !!}
    </div>

    <!-- Genel Bilgiler -->
    <ul class="list-group mb-3">
        <li class="list-group-item"><strong>Model:</strong> {{ $equipment->model }}</li>
        <li class="list-group-item"><strong>Seri No:</strong> {{ $equipment->serial_no }}</li>
        <li class="list-group-item"><strong>Durum:</strong> {{ $equipment->status }}</li>
        <li class="list-group-item"><strong>Kalibrasyon Geçerlilik Tarihi:</strong> {{ $equipment->calibration_due_at }}</li>
    </ul>

    <!-- Bakım Kayıtları -->
    <div class="card mb-4">
        <div class="card-header">🔧 Bakım Kayıtları</div>
        <div class="card-body">
            <table class="table table-sm table-bordered">
                <thead><tr><th>Tarih</th><th>Tür</th><th>Sonuç</th></tr></thead>
                <tbody>
                    @forelse($equipment->maintenances as $m)
                        <tr><td>{{ $m->performed_at }}</td><td>{{ $m->type }}</td><td>{{ $m->result }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-center">Kayıt yok</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Kalibrasyon Sicili: her yeni yil yeni kalibrasyon kaydi olusturur. -->
    @php
        $calibrationHistory = $equipment->calibrations
            ->sortByDesc(fn ($item) => sprintf('%s-%010d', substr((string) $item->performed_at, 0, 10), (int) $item->id))
            ->values();
        $latestCalibration = $calibrationHistory->first();
    @endphp

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <strong>📏 Kalibrasyon Sicili</strong>
            <span class="badge bg-secondary">{{ $calibrationHistory->count() }} kayit</span>
        </div>
        <div class="card-body">
            <div class="alert alert-info py-2">
                <strong>Yeni yil kalibrasyonu:</strong> Alttaki <em>Yeni Kayit Ekle &gt; Kalibrasyon</em>
                formunu kullanin. Onceki yilin kaydini duzenlemeyin; tum eski sertifikalar bu sicilde kalir.
            </div>

            @if($latestCalibration)
                <h6 class="mb-2">En Yeni Kalibrasyon</h6>
                <div class="border border-success rounded p-3 mb-4">
                    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                        <span class="badge bg-success">En yeni kayit</span>
                        <strong>{{ $latestCalibration->certificate_no }}</strong>
                        <span class="text-muted">{{ $latestCalibration->performed_at }}</span>
                    </div>
                    <div><strong>Saglayici:</strong> {{ $latestCalibration->provider }}</div>
                    <div><strong>Gecerlilik:</strong> {{ $latestCalibration->valid_until }}</div>
                    <div class="mt-2">
                        @if($latestCalibration->certificate_file)
                            <a href="{{ route('equipment.show', ['equipment' => $equipment->id, 'certificate_id' => $latestCalibration->id]) }}"
                               target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">PDF Sertifikayi Ac</a>
                        @else
                            <span class="text-muted">PDF eklenmemis</span>
                        @endif
                    </div>
                </div>
            @endif

            <h6 class="mb-2">Tum Kalibrasyon Gecmisi (Yeni Tarihten Eskiye)</h6>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle">
                    <thead>
                        <tr>
                            <th>Yil</th><th>Kalibrasyon Tarihi</th><th>Sertifika No</th>
                            <th>Saglayici</th><th>Gecerlilik</th><th>PDF / Islem</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($calibrationHistory as $c)
                            <tr>
                                <td>{{ substr((string) $c->performed_at, 0, 4) }}</td>
                                <td>
                                    {{ $c->performed_at }}
                                    @if($latestCalibration && $latestCalibration->id === $c->id)
                                        <span class="badge bg-success ms-1">En yeni</span>
                                    @else
                                        <span class="badge bg-secondary ms-1">Gecmis</span>
                                    @endif
                                </td>
                                <td>{{ $c->certificate_no }}</td>
                                <td>{{ $c->provider }}</td>
                                <td>{{ $c->valid_until }}</td>
                                <td>
                                    @if($c->certificate_file)
                                        <a href="{{ route('equipment.show', ['equipment' => $equipment->id, 'certificate_id' => $c->id]) }}"
                                           target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">PDF Goruntule</a>
                                    @else
                                        <span class="text-muted">PDF yok</span>
                                    @endif
                                    <details class="mt-2">
                                        <summary class="btn btn-sm btn-outline-warning">Bu Kaydi Duzelt</summary>
                                        <form action="{{ route('equipment.calibration.update', [$equipment->id, $c->id]) }}"
                                              method="POST" enctype="multipart/form-data" class="border rounded p-2 mt-2">
                                            @csrf
                                            @method('PUT')
                                            <div class="alert alert-warning py-2 small">
                                                Bu islem secilen kalibrasyon kaydini degistirir.
                                                Yeni bir yila ait sertifika icin bu formu degil, <strong>Yeni Kalibrasyon</strong> formunu kullanin.
                                            </div>
                                            <div class="mb-2">
                                                <label class="form-label">Sertifika No</label>
                                                <input type="text" name="certificate_no" class="form-control form-control-sm" value="{{ $c->certificate_no }}" required>
                                            </div>
                                            <div class="mb-2">
                                                <label class="form-label">Saglayici</label>
                                                <input type="text" name="provider" class="form-control form-control-sm" value="{{ $c->provider }}" required>
                                            </div>
                                            <div class="mb-2">
                                                <label class="form-label">Kalibrasyon Tarihi</label>
                                                <input type="date" name="performed_at" class="form-control form-control-sm" value="{{ substr((string) $c->performed_at, 0, 10) }}" required>
                                            </div>
                                            <div class="mb-2">
                                                <label class="form-label">Gecerlilik Tarihi</label>
                                                <input type="date" name="valid_until" class="form-control form-control-sm" value="{{ substr((string) $c->valid_until, 0, 10) }}" required>
                                            </div>
                                            <div class="mb-2">
                                                <label class="form-label">Yeni PDF (Istege Bagli)</label>
                                                <input type="file" name="certificate_file" class="form-control form-control-sm" accept=".pdf,application/pdf">
                                                <small class="text-muted">Dosya secilmezse mevcut PDF korunur. En fazla 2 MB.</small>
                                            </div>
                                            <button type="submit" class="btn btn-sm btn-primary">Degisiklikleri Kaydet</button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">Henuz kalibrasyon kaydi yok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- İç Kalite Kontrol -->
    <div class="card mb-4">
        <div class="card-header">🧪 İç Kalite Kontrol (IQC)</div>
        <div class="card-body">
            <table class="table table-sm table-bordered">
                <thead><tr><th>Tarih</th><th>Materyal</th><th>Sonuç</th><th>Kural</th></tr></thead>
                <tbody>
                    @forelse($equipment->iqcRecords as $iqc)
                        <tr>
                            <td>{{ $iqc->date }}</td>
                            <td>{{ $iqc->material }}</td>
                            <td>{{ $iqc->value }}</td>
                            <td>
                                <span class="badge bg-{{ $iqc->rule_status == 'OK' ? 'success' : 'danger' }}">
                                    {{ $iqc->rule_status }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center">Kayıt yok</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Dış Kalite Kontrol -->
    <div class="card mb-4">
        <div class="card-header">🌍 Dış Kalite Kontrol (EQC/PT)</div>
        <div class="card-body">
            <table class="table table-sm table-bordered">
                <thead><tr><th>Program</th><th>Round</th><th>Sonuç</th><th>Z-Score</th></tr></thead>
                <tbody>
                    @forelse($equipment->eqcRecords as $eqc)
                        <tr><td>{{ $eqc->provider }}</td><td>{{ $eqc->round_no }}</td><td>{{ $eqc->result }}</td><td>{{ $eqc->z_score }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="text-center">Kayıt yok</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Dinamik Kayıt Formları -->
    <div class="card mb-4">
        <div class="card-header">➕ Yeni Kayıt Ekle</div>
        <div class="card-body">
            <div class="mb-3">
                <label>Kayıt Türü</label>
                <select id="recordType" class="form-select">
                    <option value="">Seçiniz...</option>
                    <option value="maintenance">Bakım</option>
                    <option value="calibration">Kalibrasyon</option>
                    <option value="iqc">IQC</option>
                    <option value="eqc">EQC</option>
                </select>
            </div>

            <!-- Bakım Formu -->
            <form id="maintenanceForm" action="{{ route('equipment.maintenance.store',$equipment->id) }}" method="POST" style="display:none;">
                @csrf
                <div class="mb-2"><label>Tür</label><input type="text" name="type" class="form-control" required></div>
                <div class="mb-2"><label>Tarih</label><input type="date" name="performed_at" class="form-control" required></div>
                <div class="mb-2"><label>Sonuç</label><input type="text" name="result" class="form-control"></div>
                <button type="submit" class="btn btn-success">Kaydet</button>
            </form>

            <!-- Kalibrasyon Formu -->
            <form id="calibrationForm" action="{{ route('equipment.calibration.store',$equipment->id) }}" method="POST" enctype="multipart/form-data" style="display:none;">
                @csrf
                <div class="mb-2"><label>Sertifika No</label><input type="text" name="certificate_no" class="form-control" required></div>
                <div class="mb-2"><label>Sağlayıcı</label><input type="text" name="provider" class="form-control" required></div>
                <div class="mb-2"><label>Tarih</label><input type="date" name="performed_at" class="form-control" required></div>
                <div class="mb-2"><label>Geçerlilik</label><input type="date" name="valid_until" class="form-control" required></div>
                <div class="mb-2"><label>Sertifika PDF</label><input type="file" name="certificate_file" class="form-control" accept=".pdf,application/pdf"></div>
                <button type="submit" class="btn btn-success">Kaydet</button>
            </form>

            <!-- IQC Formu -->
            <form id="iqcForm" action="{{ route('equipment.iqc.store',$equipment->id) }}" method="POST" style="display:none;">
                @csrf
                <div class="mb-2"><label>Tarih</label><input type="date" name="date" class="form-control" required></div>
                <div class="mb-2"><label>Materyal</label><input type="text" name="material" class="form-control" required></div>
                <div class="mb-2"><label>Sonuç</label><input type="text" name="value" class="form-control" required></div>
                <div class="mb-2"><label>Kural</label>
                    <select name="rule_status" class="form-select">
                        <option value="OK">OK</option>
                        <option value="Fail">Fail</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-success">Kaydet</button>
            </form>

            <!-- EQC Formu -->
            <form id="eqcForm" action="{{ route('equipment.eqc.store',$equipment->id) }}" method="POST" style="display:none;">
                @csrf
                <div class="mb-2"><label>Program</label><input type="text" name="provider" class="form-control" required></div>
                <div class="mb-2"><label>Round</label><input type="text" name="round_no" class="form-control" required></div>
                <div class="mb-2"><label>Sonuç</label><input type="text" name="result" class="form-control" required></div>
                <div class="mb-2"><label>Z-Score</label><input type="text" name="z_score" class="form-control"></div>
                <div class="mb-2"><label>Aksiyon Planı</label><textarea name="action_plan" class="form-control"></textarea></div>
                <button type="submit" class="btn btn-success">Kaydet</button>
            </form>
        </div>
    </div>
</div>

<script>
document.getElementById('recordType').addEventListener('change', function() {
    // tüm formları gizle
    document.querySelectorAll('#maintenanceForm,#calibrationForm,#iqcForm,#eqcForm')
        .forEach(f => f.style.display='none');
    // seçilen formu göster
    if(this.value) {
        document.getElementById(this.value+'Form').style.display='block';
    }
});
</script>
@endsection