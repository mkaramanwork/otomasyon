@extends('layouts.admin')
@section('title','VMS Ayarları')
@section('css') @include('vms.style') @endsection
@section('content')
<div class="vms-ui container-fluid py-2">
@include('vms.page-heading',['heading'=>'VMS Sistem Ayarları','icon'=>'gear'])
<div class="vms-hero"><h1>VMS Sistem Ayarları</h1><p>Genel ayarlar, veri kaynakları ve servis sağlığı</p></div>
@include('vms.messages')
<div class="row g-3"><div class="col-lg-6"><div class="vms-panel"><div class="vms-panel-head"><h3 class="h6 fw-bold mb-0">Genel ayarlar</h3></div><form method="POST" action="{{ route('vms.settings.save') }}">@csrf<div class="vms-panel-body">
<label class="form-label" for="lab_name">Laboratuvar adı</label><input class="form-control mb-3" id="lab_name" name="lab_name" required maxlength="160" value="{{ old('lab_name',$settings['lab_name']??'MK VMS Studio') }}">
<label class="form-label" for="standard_label">Ana ekran standart etiketi</label><input class="form-control mb-3" id="standard_label" name="standard_label" maxlength="160" value="{{ old('standard_label',array_key_exists('standard_label',$settings)?$settings['standard_label']:'TS EN ISO/IEC 17025:2017') }}">
<label class="form-label" for="display_version">Ana ekran CORE etiketi</label><input class="form-control mb-3" id="display_version" name="display_version" required maxlength="40" value="{{ old('display_version',$settings['display_version']??'1.6.0') }}">
<label class="form-label" for="alpha">Varsayılan anlamlılık düzeyi (α)</label><input class="form-control mb-3" id="alpha" name="alpha" type="number" step="any" min="0.000001" max="0.999999" required value="{{ old('alpha',$settings['alpha']??0.05) }}">
<label class="form-label" for="decimals">Gösterim ondalık basamak sayısı</label><input class="form-control" id="decimals" name="decimals" type="number" min="0" max="12" required value="{{ old('decimals',$settings['decimals']??6) }}"><label class="form-label mt-3" for="scientific_engine">Bilimsel hesaplama motoru</label><select class="form-select" id="scientific_engine" name="scientific_engine"><option value="php" @selected(old('scientific_engine',$settings['scientific_engine']??'php')==='php')>Native PHP (hosting)</option><option value="python" @selected(old('scientific_engine',$settings['scientific_engine']??'php')==='python')>Python / FastAPI (opsiyonel)</option></select><small>Motor değişikliği yalnızca yeni hesaplamaları etkiler. Otomatik geçiş yoktur.</small></div><div class="px-3 py-3 border-top"><button class="btn btn-primary">Kaydet</button></div></form></div></div>
<div class="col-lg-6"><div class="vms-panel"><div class="vms-panel-head"><h3 class="h6 fw-bold mb-0">ANKA — Sistem Durumu</h3></div><div class="vms-panel-body">
@php
    $statusSources = $sources;
    foreach (['vms_technical_reports','vms_spc_cards','vms_spc_points','qdms_documents','qdms_document_versions','mkwep_menu_items'] as $table) {
        try { $statusSources[$table] = \Illuminate\Support\Facades\Schema::hasTable($table); }
        catch (\Throwable $e) { $statusSources[$table] = null; }
    }
    $checks = [
        'Metot Verifikasyonu / Validasyonu' => ['vms.studies.index', ['vms_methods','vms_studies','vms_tests','vms_observations']],
        'İstatistik Laboratuvarı' => ['vms.statistics.index', ['vms_profiles','vms_results']],
        'Ölçüm Belirsizliği' => ['vms.uncertainty.index', ['vms_results','vms_tests']],
        'Kalite Kontrol Kartları (SPC)' => ['vms.spc.index', ['vms_spc_cards','vms_spc_points']],
        'Teknik Raporlama' => ['vms.reporting.index', ['vms_technical_reports']],
        'Teknik Onay Merkezi' => ['vms.reporting.approvals', ['vms_technical_reports']],
        'İzlenebilirlik ve Performans Merkezi' => ['vms.trace.index', ['vms_audit_logs','vms_studies','vms_technical_reports','vms_spc_cards','vms_spc_points']],
    ];
    $dbOk = false;
    try { \Illuminate\Support\Facades\DB::select('SELECT 1'); $dbOk = true; } catch (\Throwable $e) {}
    $qdmsReady = ($statusSources['qdms_documents'] ?? false) && ($statusSources['qdms_document_versions'] ?? false);
    $menuRegistered = null;
    if ($statusSources['mkwep_menu_items'] ?? false) {
        try { $menuRegistered = \Illuminate\Support\Facades\DB::table('mkwep_menu_items')->where('route_name','vms.index')->where('is_active',1)->exists(); } catch (\Throwable $e) {}
    }
    $accessMapped = false;
    try { $accessMapped = \App\Support\MkwepAccess::moduleForRoute('vms.index') === 'anka'; } catch (\Throwable $e) {}
@endphp
<div class="d-flex justify-content-between align-items-center mb-3"><div><strong>ANKA Scientific Engine</strong><div class="small text-body-secondary">MKWeP · Laravel {{ app()->version() }} · PHP {{ PHP_VERSION }}</div></div><span class="badge text-bg-primary">V{{ config('anka_release.version','Belirtilmedi') }}</span></div>
<div class="small mb-3"><strong>Seçili motor:</strong> {{ $selectedEngine === 'python' ? 'Python / FastAPI' : 'Native PHP (hosting)' }}<br><strong>Motor durumu:</strong> {{ $selectedEngine === 'python' ? $engine : 'Yerel PHP çalışma ortamı mevcut' }}<br><strong>Motor API sürümü (beklenen):</strong> {{ config('vms_science.engine_version','Belirtilmedi') }}</div>
<h4 class="h6 fw-bold border-bottom pb-2">Bilimsel hesaplama ve kalite yönetimi</h4>
<div class="table-responsive"><table class="table vms-table align-middle"><thead><tr><th>Modül</th><th>Altyapı durumu</th></tr></thead><tbody>
@foreach($checks as $label => [$routeName,$requiredTables])
    @php $ready = \Illuminate\Support\Facades\Route::has($routeName) && count(array_filter($requiredTables,fn($t)=>($statusSources[$t]??false)===true))===count($requiredTables); @endphp
    <tr><td>{{ $label }}</td><td><span class="badge {{ $ready ? 'text-bg-success' : 'text-bg-warning' }}">{{ $ready ? 'Mevcut' : 'Kontrol gerekli' }}</span></td></tr>
@endforeach
</tbody></table></div>
<h4 class="h6 fw-bold border-bottom pb-2 mt-3">Sistem entegrasyonları</h4>
<div class="table-responsive"><table class="table vms-table align-middle"><tbody>
<tr><td>Veritabanı bağlantısı</td><td>{{ $dbOk ? 'Erişilebilir' : 'Doğrulanamadı' }}</td></tr>
<tr><td>MKWeP Menü Yönetimi</td><td>{{ $menuRegistered === null ? 'Doğrulanamadı' : ($menuRegistered ? 'Aktif kayıt mevcut' : 'Aktif kayıt yok') }}</td></tr>
<tr><td>MKWeP Yetkilendirme</td><td>{{ $accessMapped ? 'Modül eşleşmesi mevcut' : 'Eşleşme doğrulanamadı' }} · {{ config('mkwep_access.enabled') ? 'Kontrol açık' : 'Kontrol kapalı' }}</td></tr>
<tr><td>QDMS Kontrollü Form</td><td>{{ $qdmsReady ? 'Kaynak tablolar mevcut' : 'Kaynak kontrolü gerekli' }}</td></tr>
<tr><td>LAB veri kaynakları</td><td>{{ ($statusSources['lab_parameters']??false) && (($statusSources['equipment']??false)||($statusSources['equipments']??false)) ? 'Parametre ve cihaz tabloları mevcut' : 'Kaynak kontrolü gerekli' }}</td></tr>
</tbody></table></div>
<details class="border rounded p-2 mt-3"><summary class="fw-semibold">Teknik kaynak tabloları</summary><div class="table-responsive mt-2"><table class="table vms-table align-middle"><thead><tr><th>Kaynak tablo</th><th>Durum</th></tr></thead><tbody>
@foreach($statusSources as $table=>$exists)
<tr><td>{{ $table }}</td><td>{{ $exists === null ? 'Doğrulanamadı' : ($exists ? 'Mevcut' : (in_array($table,['equipment','equipments'],true) && (($statusSources['equipment']??false)||($statusSources['equipments']??false)) ? 'Alternatif tablo kullanılabilir' : 'Bulunamadı')) }}</td></tr>
@endforeach
</tbody></table></div></details>
<p class="small text-body-secondary mt-3 mb-0">Sürüm bilgisi bu güncellemenin sürüm kaydından okunur. Altyapı kontrolleri tablo ve route varlığını gösterir; şema uyumluluğu, kullanıcı bazlı erişim veya bilimsel doğrulama testi değildir.</p>
</div></div></div></div>
</div>
@endsection
