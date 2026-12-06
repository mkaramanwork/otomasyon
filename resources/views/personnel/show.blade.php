@extends('layouts.admin')
@section('title','Personel Detay')
@section('content')
@php
    $mkOrientations = $personnel->orientationPlans;
    $mkMethods = $personnel->methodCompetencies;
    $mkCompletedOrientations = $mkOrientations->filter(fn ($plan) => (bool) $plan->is_completed)->count();
    $mkActiveAuthorizations = $mkMethods->filter(fn ($record) => $record->isActive())->count();
    $mkToday = now()->startOfDay();
    $mkReviewDueSoon = $mkMethods->filter(function ($record) use ($mkToday) {
        if (!$record->isActive() || !$record->next_review_on) return false;
        $days = $mkToday->diffInDays($record->next_review_on->copy()->startOfDay(), false);
        return $days >= 0 && $days <= 30;
    });
    $mkReviewOverdue = $mkMethods->filter(function ($record) use ($mkToday) {
        return $record->isActive() && $record->next_review_on
            && $record->next_review_on->copy()->startOfDay()->lt($mkToday);
    });
@endphp
<style>
/* MKWeP Personel Profili V1.2 - sadece bu ekranı etkiler. */
#mk-personnel-detail{--mk-primary:var(--bs-primary,#0d6efd);--mk-ink:var(--bs-body-color,#212529);--mk-emphasis:var(--bs-emphasis-color,#212529);--mk-muted:var(--bs-secondary-color,#6c757d);--mk-line:var(--bs-border-color,#dee2e6);--mk-surface:var(--bs-body-bg,#fff);--mk-soft:var(--bs-tertiary-bg,#f8f9fa);--mk-soft2:var(--bs-secondary-bg,#e9ecef);max-width:1460px;margin:0 auto;padding:20px 18px 55px;font-size:13px;color:var(--mk-ink)}
#mk-personnel-detail *{box-sizing:border-box}
#mk-personnel-detail .mk-breadcrumb{display:flex;align-items:center;gap:8px;color:var(--mk-muted);font-size:12px;margin-bottom:13px}
#mk-personnel-detail .mk-breadcrumb a{text-decoration:none;color:var(--mk-primary)}
#mk-personnel-detail .mk-hero{background:transparent;border:0;border-bottom:1px solid var(--mk-line);border-radius:0;color:var(--mk-ink);padding:12px 0 19px;display:flex;align-items:center;justify-content:space-between;gap:20px;box-shadow:none}
#mk-personnel-detail .mk-profile{display:flex;align-items:center;gap:0;min-width:0;flex:1 1 auto}
#mk-personnel-detail .mk-kicker{font-size:10px;letter-spacing:1.2px;text-transform:uppercase;color:var(--mk-muted);margin-bottom:4px;font-weight:700}
#mk-personnel-detail h1{font-size:25px;line-height:1.25;font-weight:700;margin:0 0 5px;color:var(--mk-emphasis)}
#mk-personnel-detail .mk-hero-desc{color:var(--mk-muted);font-size:12px;margin:0}
#mk-personnel-detail .mk-hero-actions{display:flex;align-items:center;gap:9px;flex-wrap:wrap;flex:0 0 auto}
#mk-personnel-detail .mk-hero-actions a{white-space:nowrap;font-weight:600;font-size:12px;padding:9px 13px;border-radius:var(--bs-border-radius,6px);text-decoration:none;border:1px solid var(--mk-line);color:var(--mk-ink);background:transparent}
#mk-personnel-detail .mk-hero-actions .mk-action-solid{background:var(--mk-primary);border-color:var(--mk-primary);color:#fff}
#mk-personnel-detail .mk-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:16px 0 20px}
#mk-personnel-detail .mk-stat{background:var(--mk-surface);border:1px solid var(--mk-line);padding:15px 17px;border-radius:var(--bs-border-radius-lg,8px);display:flex;align-items:center;justify-content:space-between;gap:8px;min-height:87px}
#mk-personnel-detail .mk-stat-label{display:block;font-size:11px;color:var(--mk-muted);margin-bottom:4px}
#mk-personnel-detail .mk-stat-value{font-weight:750;font-size:25px;letter-spacing:-.6px;line-height:1.15;color:var(--mk-emphasis)}
#mk-personnel-detail .mk-stat-symbol{width:36px;height:36px;border-radius:var(--bs-border-radius,6px);background:var(--bs-primary-bg-subtle,var(--mk-soft2));display:grid;place-items:center;color:var(--bs-primary-text-emphasis,var(--mk-primary));font-size:19px;flex:none}
#mk-personnel-detail .mk-stat-symbol.green{background:var(--bs-success-bg-subtle,var(--mk-soft2));color:var(--bs-success-text-emphasis,var(--bs-success,#198754))}
#mk-personnel-detail .mk-stat-symbol.amber{background:var(--bs-warning-bg-subtle,var(--mk-soft2));color:var(--bs-warning-text-emphasis,#664d03)}
#mk-personnel-detail .mk-nav{display:flex;align-items:center;flex-wrap:wrap;gap:9px;margin-bottom:19px}
#mk-personnel-detail .mk-nav a{border:1px solid var(--mk-line);background:transparent;border-radius:var(--bs-border-radius,6px);padding:8px 12px;text-decoration:none;font-size:12px;font-weight:650;color:var(--mk-muted)}
#mk-personnel-detail .mk-nav a:hover{border-color:var(--mk-primary);color:var(--mk-primary);background:var(--bs-primary-bg-subtle,var(--mk-soft))}
#mk-personnel-detail .mk-card{background:var(--mk-surface);border:1px solid var(--mk-line);border-radius:var(--bs-border-radius-lg,8px);overflow:hidden;margin-bottom:18px;box-shadow:none}
#mk-personnel-detail .mk-card-header{display:flex;align-items:center;justify-content:space-between;gap:13px;flex-wrap:wrap;padding:16px 19px;border-bottom:1px solid var(--mk-line);background:transparent}
#mk-personnel-detail .mk-card-header h2{font-size:16px;font-weight:700;letter-spacing:-.18px;margin:0;color:var(--mk-emphasis)}
#mk-personnel-detail .mk-card-header p{color:var(--mk-muted);font-size:12px;line-height:1.6;margin:4px 0 0;max-width:950px}
#mk-personnel-detail .mk-card-content{padding:18px 19px}
#mk-personnel-detail .mk-profile-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:0}
#mk-personnel-detail .mk-info-item{border-right:1px solid var(--mk-line);padding:3px 15px;min-width:0}
#mk-personnel-detail .mk-info-item:first-child{padding-left:0}
#mk-personnel-detail .mk-info-item:last-child{border-right:0}
#mk-personnel-detail .mk-info-label{display:block;color:var(--mk-muted);font-size:11px;margin-bottom:7px}
#mk-personnel-detail .mk-info-val{font-size:13px;font-weight:650;color:var(--mk-emphasis);overflow-wrap:anywhere}
#mk-personnel-detail .mk-subnote{margin:13px 0 0;font-size:11px;color:var(--mk-muted)}
#mk-personnel-detail .mk-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;border-radius:var(--bs-border-radius,6px);padding:9px 12px;border:1px solid var(--mk-line);font-size:12px;font-weight:650;background:transparent;color:var(--mk-ink);text-decoration:none;cursor:pointer;white-space:nowrap}
#mk-personnel-detail .mk-card-header>.mk-btn,#mk-personnel-detail .mk-orient-actions>.mk-btn{flex:0 0 auto;width:auto;max-width:230px}
#mk-personnel-detail .mk-btn.primary{background:var(--mk-primary);border-color:var(--mk-primary);color:#fff}
#mk-personnel-detail .mk-btn.green{background:var(--bs-success,#198754);border-color:var(--bs-success,#198754);color:#fff}
#mk-personnel-detail .mk-btn.amber{border-color:var(--bs-warning-border-subtle,var(--mk-line));color:var(--bs-warning-text-emphasis,var(--mk-ink));background:var(--bs-warning-bg-subtle,var(--mk-soft))}
#mk-personnel-detail .mk-status{display:inline-block;border-radius:var(--bs-border-radius,6px);padding:5px 9px;background:var(--mk-soft2);font-size:11px;color:var(--mk-muted);font-weight:700;white-space:nowrap}
#mk-personnel-detail .mk-status.done{background:var(--bs-success-bg-subtle,var(--mk-soft2));color:var(--bs-success-text-emphasis,var(--bs-success,#198754))}
#mk-personnel-detail .mk-status.pending{background:var(--bs-warning-bg-subtle,var(--mk-soft2));color:var(--bs-warning-text-emphasis,var(--mk-muted))}
#mk-personnel-detail .mk-orient-item{padding:17px 19px;border-bottom:1px solid var(--mk-line)}
#mk-personnel-detail .mk-orient-item:last-of-type{border-bottom:0}
#mk-personnel-detail .mk-orient-top{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap}
#mk-personnel-detail .mk-orient-title{display:flex;align-items:center;gap:10px;margin-bottom:3px}
#mk-personnel-detail .mk-orient-index{border:1px solid var(--mk-line);background:var(--mk-soft);border-radius:var(--bs-border-radius,6px);min-width:30px;height:30px;display:grid;place-items:center;color:var(--mk-primary);font-weight:750;font-size:11px}
#mk-personnel-detail .mk-orient-title strong{font-size:14px;color:var(--mk-emphasis)}
#mk-personnel-detail .mk-purpose{font-size:12px;color:var(--mk-muted);margin:3px 0 10px;line-height:1.55;overflow-wrap:anywhere}
#mk-personnel-detail .mk-orient-actions{display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin:7px 0 13px}
#mk-personnel-detail .mk-activity-table{border:1px solid var(--mk-line);border-radius:8px;overflow-x:auto}
#mk-personnel-detail .mk-activity-table table{width:100%;min-width:650px;margin:0}
#mk-personnel-detail .mk-activity-table th{font-size:10px;letter-spacing:.15px;text-transform:uppercase;color:var(--mk-muted);background:var(--mk-soft);font-weight:700;padding:10px 12px;border-bottom:1px solid var(--mk-line)}
#mk-personnel-detail .mk-activity-table td{font-size:12px;padding:10px 12px;vertical-align:middle;border-bottom:1px solid var(--mk-line)}
#mk-personnel-detail .mk-activity-table tr:last-child td{border-bottom:0}
#mk-personnel-detail .mk-empty{padding:24px;text-align:center;font-size:12px;color:var(--mk-muted);background:transparent}
#mk-personnel-detail .mk-section-desc{font-size:12px;color:var(--mk-muted);line-height:1.5}
#mk-personnel-detail .mk-helper{font-size:11px;color:var(--mk-muted);line-height:1.5;margin-top:8px}
#mk-personnel-detail .mk-method-add{margin:17px 19px 16px!important;border:1px solid var(--mk-line)!important;background:var(--mk-soft);border-radius:var(--bs-border-radius-lg,8px);box-shadow:none}
#mk-personnel-detail .mk-method-add label{font-size:12px;color:var(--mk-emphasis)}
#mk-personnel-detail .mk-method-add select{background-color:var(--mk-surface);color:var(--mk-ink)}
#mk-personnel-detail .mk-method-tools{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:0 19px 13px}
#mk-personnel-detail .mk-method-tools .mk-search{flex:1;min-width:190px;max-width:350px}
#mk-personnel-detail .mk-method-tools .form-select{width:auto;min-width:150px}
#mk-personnel-detail .mk-method-table{margin:0;font-size:12px;min-width:980px}
#mk-personnel-detail .mk-method-table th{background:var(--mk-soft)!important;color:var(--mk-muted);font-size:10px;text-transform:uppercase;letter-spacing:.2px;padding:12px 12px;white-space:nowrap;border-bottom:1px solid var(--mk-line)}
#mk-personnel-detail .mk-method-table td{padding:12px;vertical-align:middle;border-color:var(--mk-line)}
#mk-personnel-detail .mk-method-table td:first-child{min-width:235px}
#mk-personnel-detail .mk-method-table td strong{font-size:12px;color:var(--mk-emphasis)}
#mk-personnel-detail .mk-method-table td small{font-size:11px;color:var(--mk-muted)}
#mk-personnel-detail .mk-method-table .badge{font-size:10px;padding:6px 8px;border-radius:5px}
#mk-personnel-detail .mk-details-trigger{white-space:nowrap;font-size:11px;cursor:pointer}
#mk-personnel-detail .mk-details-content{width:min(420px,70vw);max-width:420px;background:var(--mk-surface);color:var(--mk-ink);white-space:normal;font-size:12px}
#mk-personnel-detail .mk-details-content label{font-size:11px;color:var(--mk-muted)}
#mk-personnel-detail .mk-info-strip{padding:11px 16px;border:1px solid var(--mk-line);background:var(--mk-soft);border-radius:var(--bs-border-radius,6px);font-size:11px;color:var(--mk-muted);margin:0 19px 16px}
#mk-personnel-detail .mk-legacy{padding:0 19px 16px}
#mk-personnel-detail .mk-legacy details{border:1px dashed var(--mk-line);border-radius:var(--bs-border-radius,6px);padding:11px 14px}
#mk-personnel-detail .mk-legacy summary{cursor:pointer;color:var(--mk-muted);font-size:12px}
#mk-personnel-detail .modal .form-label,#mk-personnel-detail .modal label{font-weight:600;color:var(--mk-ink);font-size:12px;margin-bottom:5px}
#mk-personnel-detail .modal .modal-title{font-size:16px;color:var(--mk-emphasis);font-weight:700}
#mk-personnel-detail .modal .modal-content{border:1px solid var(--mk-line);border-radius:var(--bs-border-radius-lg,8px);box-shadow:var(--bs-box-shadow,0 .5rem 1rem rgba(0,0,0,.15))}
#mk-personnel-detail .modal .modal-header{background:transparent;border-bottom:1px solid var(--mk-line);border-radius:var(--bs-border-radius-lg,8px) var(--bs-border-radius-lg,8px) 0 0}
#mk-personnel-detail .mk-hidden-method{display:none!important}
@media(max-width:1060px){#mk-personnel-detail .mk-profile-grid{grid-template-columns:repeat(3,minmax(0,1fr));row-gap:18px}#mk-personnel-detail .mk-info-item:nth-child(3){border-right:0}#mk-personnel-detail .mk-info-item:nth-child(4){padding-left:0}#mk-personnel-detail .mk-stats{grid-template-columns:repeat(2,1fr)}}
@media(max-width:650px){#mk-personnel-detail{padding:12px 10px 45px}#mk-personnel-detail .mk-hero{padding:14px 0 18px;align-items:flex-start;flex-direction:column}#mk-personnel-detail h1{font-size:21px}#mk-personnel-detail .mk-stat{padding:12px;min-height:73px}#mk-personnel-detail .mk-stat-value{font-size:21px}#mk-personnel-detail .mk-profile-grid{grid-template-columns:repeat(2,minmax(0,1fr))}#mk-personnel-detail .mk-info-item{padding:4px 10px!important}#mk-personnel-detail .mk-info-item:nth-child(odd){padding-left:0!important}#mk-personnel-detail .mk-info-item:nth-child(even){border-right:0}#mk-personnel-detail .mk-card-header{padding:14px}#mk-personnel-detail .mk-card-content{padding:14px}#mk-personnel-detail .mk-orient-item{padding:14px}#mk-personnel-detail .mk-method-add{margin:13px!important}#mk-personnel-detail .mk-method-tools{padding:0 13px 12px}#mk-personnel-detail .mk-method-tools .mk-search,#mk-personnel-detail .mk-method-tools .form-select{max-width:none;width:100%}}
#mk-personnel-detail .mk-method-table,#mk-personnel-detail .mk-activity-table table{--bs-table-bg:transparent;--bs-table-color:var(--mk-ink);--bs-table-border-color:var(--mk-line)}
#mk-personnel-detail .mk-hero-actions a:hover,#mk-personnel-detail .mk-btn:hover{filter:brightness(.96)}
#mk-personnel-detail .mk-hero-actions a:focus-visible,#mk-personnel-detail .mk-btn:focus-visible,#mk-personnel-detail .mk-nav a:focus-visible{outline:2px solid var(--mk-primary);outline-offset:2px}
</style>
<div id="mk-personnel-detail" class="container-fluid">
    <div class="mk-breadcrumb"><a href="{{ route('personnel.index') }}">Personel Yönetimi</a><span>›</span><span>Personel Detayı</span></div>

    <header class="mk-hero">
        <div class="mk-profile">
            <div>
                <div class="mk-kicker">MKWeP / Personel Profili · #{{ $personnel->id }}</div>
                <h1>{{ $personnel->name }}</h1>
                <p class="mk-hero-desc">{{ $personnel->title }} &nbsp;·&nbsp; {{ $personnel->duty }}</p>
            </div>
        </div>
        <div class="mk-hero-actions">
            <a href="{{ route('personnel.index') }}">← Personel Listesi</a>
            <a class="mk-action-solid" href="{{ route('personnel.edit', $personnel->id) }}">Personeli Düzenle</a>
        </div>
    </header>

    <div class="mk-stats">
        <div class="mk-stat"><div><span class="mk-stat-label">Oryantasyon Planı</span><div class="mk-stat-value">{{ $mkOrientations->count() }}</div></div><span class="mk-stat-symbol">▤</span></div>
        <div class="mk-stat"><div><span class="mk-stat-label">Tamamlanan Plan</span><div class="mk-stat-value">{{ $mkCompletedOrientations }}</div></div><span class="mk-stat-symbol green">✓</span></div>
        <div class="mk-stat"><div><span class="mk-stat-label">Atanan Metot</span><div class="mk-stat-value">{{ $mkMethods->count() }}</div></div><span class="mk-stat-symbol">▦</span></div>
        <div class="mk-stat"><div><span class="mk-stat-label">Aktif Metot Yetkisi</span><div class="mk-stat-value">{{ $mkActiveAuthorizations }}</div></div><span class="mk-stat-symbol green">✓</span></div>
    </div>

    <nav class="mk-nav" aria-label="Personel detay bölümleri">
        <a href="#mk-personnel-info">Personel Bilgileri</a>
        <a href="#mk-personnel-orientation">Oryantasyon Planları</a>
        <a href="#mk-personnel-methods">Metot Yetkinlikleri</a>
    </nav>

    <section id="mk-personnel-info" class="mk-card">
        <div class="mk-card-header"><div><h2>Personel Bilgileri</h2><p>Personelin temel görev ve istihdam bilgileri</p></div><span class="mk-status">Personel #{{ $personnel->id }}</span></div>
        <div class="mk-card-content">
            <div class="mk-profile-grid">
                <div class="mk-info-item"><span class="mk-info-label">Ad Soyad</span><div class="mk-info-val">{{ $personnel->name }}</div></div>
                <div class="mk-info-item"><span class="mk-info-label">Ünvan</span><div class="mk-info-val">{{ $personnel->title }}</div></div>
                <div class="mk-info-item"><span class="mk-info-label">Görev</span><div class="mk-info-val">{{ $personnel->duty }}</div></div>
                <div class="mk-info-item"><span class="mk-info-label">İşe Başlama</span><div class="mk-info-val">{{ $personnel->start_date ?: '—' }}</div></div>
                <div class="mk-info-item"><span class="mk-info-label">Vekil</span><div class="mk-info-val">{{ $personnel->deputy ?: 'Tanımlanmadı' }}</div></div>
            </div>
        </div>
    </section>


    <section id="mk-personnel-orientation" class="mk-card">
        <div class="mk-card-header">
            <div><h2>Oryantasyon Planları</h2><p>Önce faaliyetleri planlayın; gerçekleşince güncelleyin, son değerlendirme ile kapatın.</p></div>
            <button type="button" class="mk-btn primary" data-bs-toggle="modal" data-bs-target="#orientationModal">Yeni Plan Oluştur</button>
        </div>
        @if(session('success'))<div class="alert alert-success m-3">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="alert alert-danger m-3">{{ session('error') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger m-3"><strong>İşlem tamamlanamadı:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @forelse($mkOrientations as $plan)
            @php
                $planState = $plan->is_completed ? 'completed' : ($plan->workflow_status ?: 'draft');
                $allCount = $plan->activities->count();
                $completedCount = $plan->activities->filter(fn($a)=>$a->activity_status==='completed')->count();
                // V2.2: ekrandaki eksik kontrolu Controller'daki kapatma kosullariyla ayni.
                $requiredMissing = $plan->activities->filter(function ($a) {
                    return (bool)($a->is_required ?? true) && (
                        $a->activity_status !== 'completed' ||
                        $a->outcome !== 'passed' ||
                        !$a->actual_start_date ||
                        !$a->actual_end_date ||
                        trim((string)$a->result) === ''
                    );
                });
                $requiredBlocked = $requiredMissing->count();
                $canClose = $planState==='in_progress' && $allCount>0 && $requiredBlocked===0 && ($canManageMethods ?? false);
                $stateLabels = ['draft'=>'Taslak','in_progress'=>'Devam Ediyor','completed'=>'Tamamlandı'];
            @endphp
            <div class="mk-orient-item">
                <div class="mk-orient-top">
                    <div>
                        <div class="mk-orient-title"><span class="mk-orient-index">{{ $loop->iteration }}</span><strong>{{ $plan->department }}</strong></div>
                        <p class="mk-purpose">{{ $plan->purpose }}</p>
                        <div class="mk-helper">Sorumlu: {{ $plan->responsible_person ?: 'Tanımlanmadı' }} &nbsp;·&nbsp; Plan: {{ $plan->planned_start_date ?: '—' }} / {{ $plan->planned_end_date ?: '—' }}</div>
                    </div>
                    <span class="mk-status {{ $planState==='completed' ? 'done' : 'pending' }}">{{ $stateLabels[$planState] ?? $planState }}</span>
                </div>
                <div class="d-flex align-items-center gap-2 mt-2 mb-2 flex-wrap">
                    <div class="progress flex-grow-1" style="height:8px;min-width:130px"><div class="progress-bar bg-success" role="progressbar" style="width:{{ $allCount ? round($completedCount*100/$allCount) : 0 }}%" aria-valuenow="{{ $completedCount }}" aria-valuemin="0" aria-valuemax="{{ $allCount }}"></div></div>
                    <span class="mk-helper">{{ $completedCount }} / {{ $allCount }} faaliyet tamamlandı</span>
                </div>
                <div class="mk-orient-actions">
                    @if($planState!=='completed')
                    <button type="button" class="mk-btn green" data-bs-toggle="modal" data-bs-target="#activityModal{{ $plan->id }}">Faaliyet Planla</button>
                    @endif
                    @if($planState==='draft')
                    <button type="button" class="mk-btn" data-bs-toggle="modal" data-bs-target="#editPlanModal{{ $plan->id }}">Planı Düzenle</button>
                    <form method="POST" action="{{ route('orientation.workflow.start',$plan->id) }}" class="d-inline">@csrf<button type="submit" class="mk-btn primary" {{ $allCount===0 ? 'disabled' : '' }}>Planı Başlat</button></form>
                    @elseif($planState==='in_progress')
                    <button type="button" class="mk-btn amber" data-bs-toggle="modal" data-bs-target="#completeModal{{ $plan->id }}">Planı Tamamla</button>
                    @if($requiredBlocked>0)<span class="mk-helper">{{ $requiredBlocked }} zorunlu faaliyette eksik tamamlanma bilgisi var. Detaylar faaliyet satirlarinda gosterilir.</span>@endif
                    @else
                    <span class="mk-helper">Değerlendirme: {{ $plan->evaluation_date ?: '—' }} · Onay: {{ $plan->approval_date ?: '—' }}</span>
                    @endif
                </div>
                <div class="mk-activity-table">
                  <table><thead><tr><th>Faaliyet / Metot</th><th>Eğitmen</th><th>Planlanan Tarihler</th><th>Gerçekleşme / Sonuç</th><th>Durum</th><th>İşlem</th></tr></thead>
                    <tbody>
                    @forelse($plan->activities as $act)
                        @php $actState = $act->activity_status ?: 'planned'; @endphp
                        <tr>
                            <td><strong>{{ $act->activity }}</strong><div class="mk-helper">@if($act->labParameter){{ $act->labParameter->method_tr }} · {{ $act->labParameter->parameter }}@else Genel Oryantasyon @endif · {{ $act->is_required ?? true ? 'Zorunlu' : 'İsteğe Bağlı' }}</div></td>
                            <td>{{ $act->trainer }}</td>
                            <td>{{ $act->start_date }} — {{ $act->end_date }}</td>
                            <td>{{ $act->actual_start_date ?: '—' }} / {{ $act->actual_end_date ?: '—' }}<div class="mk-helper">{{ $act->result ?: 'Henüz sonuç yok' }}</div></td>
                            <td><span class="mk-status {{ $actState==='completed' ? 'done' : 'pending' }}">{{ ['planned'=>'Planlandı','in_progress'=>'Devam Ediyor','completed'=>'Tamamlandı'][$actState] ?? $actState }}</span>@if($act->outcome==='failed')<div class="text-danger small">Başarısız</div>@elseif($act->outcome==='passed')<div class="text-success small">Başarılı</div>@endif
                            @if($planState==='in_progress' && (bool)($act->is_required ?? true))
                                @php
                                    $activityMissing = [];
                                    if ($actState !== 'completed') $activityMissing[] = 'Durum';
                                    if ($act->outcome !== 'passed') $activityMissing[] = 'Basari sonucu';
                                    if (!$act->actual_start_date) $activityMissing[] = 'Baslangic tarihi';
                                    if (!$act->actual_end_date) $activityMissing[] = 'Bitis tarihi';
                                    if (trim((string)$act->result) === '') $activityMissing[] = 'Sonuc aciklamasi';
                                @endphp
                                @if(count($activityMissing) > 0)
                                    <div class="small text-danger mt-1">Kapatma icin eksik: {{ implode(', ', $activityMissing) }}</div>
                                @else
                                    <div class="small text-success mt-1">Kapatmaya uygun</div>
                                @endif
                            @endif</td>
                            <td><div class="d-flex gap-1 flex-wrap align-items-center">@if($planState==='in_progress')<button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#updateActivityModal{{ $act->id }}">Güncelle</button>@elseif($planState==='completed')<span class="mk-helper">Kilitli</span>@else<span class="mk-helper">Planlanıyor</span>@endif
                            @if($planState!=='completed' && $actState!=='completed')<button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteActivityModal{{ $act->id }}">Sil</button>@endif</div></td>
                        </tr>
                    @empty<tr><td colspan="6" class="mk-empty">Faaliyet yok. Önce faaliyet planlayın.</td></tr>@endforelse
                    </tbody>
                  </table>
                </div>
            </div>
            @if($planState!=='completed')
            <div class="modal fade" id="activityModal{{ $plan->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg"><form method="POST" action="{{ route('activity.store',$plan->id) }}">@csrf<div class="modal-content"><div class="modal-header"><h5 class="modal-title">Planlanan Faaliyet Ekle</h5><button class="btn-close" type="button" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="row g-3">
                <div class="col-12"><label class="form-label">Faaliyet</label><input class="form-control" name="activity" required maxlength="500"></div>
                <div class="col-12"><label class="form-label">Deney Metodu / Parametre (İsteğe Bağlı)</label><select class="form-select" name="lab_parameter_id"><option value="">Genel oryantasyon</option>@foreach($labParameters as $p)<option value="{{ $p->id }}">{{ $p->method_tr }} · {{ $p->parameter }}</option>@endforeach</select><div class="form-text">Metot seçimi yetkinlik planı oluşturabilir; otomatik deney yetkisi vermez.</div></div>
                <div class="col-md-6"><label class="form-label">Eğitimi Veren</label><input class="form-control" name="trainer" required></div>
                <div class="col-md-6"><label class="form-label">Zorunluluk</label><select class="form-select" name="is_required"><option value="1">Zorunlu</option><option value="0">İsteğe Bağlı</option></select></div>
                <div class="col-md-6"><label class="form-label">Planlanan Başlangıç</label><input class="form-control" type="date" name="start_date" required></div>
                <div class="col-md-6"><label class="form-label">Planlanan Bitiş</label><input class="form-control" type="date" name="end_date" required></div>
                <div class="col-12"><div class="alert alert-info mb-0 py-2 small">Bu aşamada gerçekleşme ve sonuç girilmez; eğitim yapıldıktan sonra faaliyet güncellenir.</div></div>
                </div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Vazgeç</button><button type="submit" class="btn btn-primary">Faaliyeti Planla</button></div></div></form></div></div>
            @endif
            @if($planState==='draft')
            <div class="modal fade" id="editPlanModal{{ $plan->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="POST" action="{{ route('orientation.workflow.update',$plan->id) }}">@csrf @method('PUT')<div class="modal-content"><div class="modal-header"><h5 class="modal-title">Taslak Planı Düzenle</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body">
                <div class="mb-3"><label class="form-label">Bölüm</label><input class="form-control" name="department" value="{{ $plan->department }}" required></div>
                <div class="mb-3"><label class="form-label">Amaç</label><textarea class="form-control" name="purpose" required>{{ $plan->purpose }}</textarea></div>
                <div class="mb-3"><label class="form-label">Sorumlu</label><input class="form-control" name="responsible_person" value="{{ $plan->responsible_person }}" required></div>
                <div class="row g-2"><div class="col-6"><label class="form-label">Plan Başlangıcı</label><input type="date" class="form-control" name="planned_start_date" value="{{ $plan->planned_start_date }}" required></div><div class="col-6"><label class="form-label">Plan Bitişi</label><input type="date" class="form-control" name="planned_end_date" value="{{ $plan->planned_end_date }}" required></div></div>
                </div><div class="modal-footer"><button type="submit" class="btn btn-primary">Kaydet</button></div></div></form></div></div>
            @endif
            @foreach($plan->activities as $act)
            @if($planState==='in_progress')
            <div class="modal fade" id="updateActivityModal{{ $act->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg"><form method="POST" action="{{ route('orientation.workflow.activity.update',[$plan->id,$act->id]) }}">@csrf @method('PUT')<div class="modal-content"><div class="modal-header"><h5 class="modal-title">Faaliyet Güncelle: {{ $act->activity }}</h5><button class="btn-close" type="button" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="row g-3">
            <div class="col-md-6"><label class="form-label">Durum</label><select name="activity_status" class="form-select"><option value="planned" {{ ($act->activity_status ?: 'planned')==='planned' ? 'selected' : '' }}>Planlandı</option><option value="in_progress" {{ $act->activity_status==='in_progress' ? 'selected' : '' }}>Devam Ediyor</option><option value="completed" {{ $act->activity_status==='completed' ? 'selected' : '' }}>Tamamlandı</option></select></div>
            <div class="col-md-6"><label class="form-label">Değerlendirme Sonucu</label><select class="form-select" name="outcome"><option value="">Henüz değerlendirilmedi</option><option value="passed" {{ $act->outcome==='passed' ? 'selected' : '' }}>Başarılı</option><option value="failed" {{ $act->outcome==='failed' ? 'selected' : '' }}>Başarısız</option></select></div>
            <div class="col-md-6"><label class="form-label">Gerçekleşen Başlangıç</label><input type="date" name="actual_start_date" class="form-control" value="{{ $act->actual_start_date }}"></div>
            <div class="col-md-6"><label class="form-label">Gerçekleşen Bitiş</label><input type="date" name="actual_end_date" class="form-control" value="{{ $act->actual_end_date }}"></div>
            <div class="col-12"><label class="form-label">Faaliyet Sonucu / Açıklaması</label><textarea name="result" class="form-control" rows="2">{{ $act->result }}</textarea></div>
            <div class="col-12"><label class="form-label">Değerlendirme / Kanıt Notu</label><textarea name="evaluation_notes" class="form-control" rows="2">{{ $act->evaluation_notes }}</textarea></div>
            </div></div><div class="modal-footer"><button class="btn btn-primary" type="submit">Faaliyeti Güncelle</button></div></div></form></div></div>
            @endif
            @if($planState!=='completed' && ($act->activity_status ?: 'planned')!=='completed')
            <div class="modal fade" id="deleteActivityModal{{ $act->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form method="POST" action="{{ route('orientation.workflow.activity.destroy',[$plan->id,$act->id]) }}">@csrf @method('DELETE')<div class="modal-content"><div class="modal-header"><h5 class="modal-title">Faaliyeti Sil</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button></div><div class="modal-body"><p class="mb-2"><strong>{{ $act->activity }}</strong> faaliyetini silmek istiyor musunuz?</p><div class="alert alert-warning small mb-0">Bu işlem yalnızca tamamlanmamış oryantasyon faaliyetini siler. Bağlı metot yetkinliği ve diğer kayıtlar silinmez.</div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Vazgeç</button><button type="submit" class="btn btn-danger">Evet, Faaliyeti Sil</button></div></div></form></div></div>
            @endif
            @endforeach
            @if($planState==='in_progress')
            <div class="modal fade" id="completeModal{{ $plan->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="POST" action="{{ route('orientation.complete',$plan->id) }}">@csrf<div class="modal-content"><div class="modal-header"><h5 class="modal-title">Oryantasyon Planını Kapat</h5><button class="btn-close" type="button" data-bs-dismiss="modal"></button></div><div class="modal-body">
                <div class="alert alert-info small">Yalnız yetkili laboratuvar müdürü kapatabilir. Tüm zorunlu faaliyetlerin başarılı tamamlanmış olması gerekir. Deney yetkisi otomatik verilmez.</div>
                <div class="mb-3"><label class="form-label">Değerlendirme Tarihi</label><input type="date" name="evaluation_date" class="form-control" required></div>
                <div class="mb-3"><label class="form-label">Onay Tarihi</label><input type="date" name="approval_date" class="form-control" required></div>
                </div><div class="modal-footer"><button type="submit" class="btn btn-success">Planı Tamamla</button></div></div></form></div></div>
            @endif
        @empty
        <div class="mk-empty">Henüz oryantasyon planı bulunmuyor. Plan oluşturup faaliyetleri ekleyin.</div>
        @endforelse
        <div class="modal fade" id="orientationModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="POST" action="{{ route('orientation.store',$personnel->id) }}">@csrf<div class="modal-content"><div class="modal-header"><h5 class="modal-title">Oryantasyon Planı Oluştur</h5><button class="btn-close" type="button" data-bs-dismiss="modal"></button></div><div class="modal-body">
            <div class="mb-3"><label class="form-label">Bölüm</label><input class="form-control" name="department" required></div>
            <div class="mb-3"><label class="form-label">Amaç</label><textarea class="form-control" name="purpose" required></textarea></div>
            <div class="mb-3"><label class="form-label">Plan Sorumlusu</label><input class="form-control" name="responsible_person" required></div>
            <div class="row g-2"><div class="col-6"><label class="form-label">Planlanan Başlangıç</label><input type="date" class="form-control" name="planned_start_date" required></div><div class="col-6"><label class="form-label">Planlanan Bitiş</label><input type="date" class="form-control" name="planned_end_date" required></div></div>
            </div><div class="modal-footer"><button type="submit" class="btn btn-primary">Taslak Planı Kaydet</button></div></div></form></div></div>
    </section>

    <section id="mk-personnel-methods" class="mk-card">
        <div class="mk-card-header">
            <div><h2>Metot Bazlı Yetkinlik ve Yetkilendirme</h2><p>Metot ve parametreler <strong>Lab Parameters</strong> kayıtlarından gelir. Oryantasyon ve yetkinlik değerlendirmesi otomatik yetki vermez.</p></div>
            <span class="mk-status">{{ $mkActiveAuthorizations }} aktif / {{ $mkMethods->count() }} atanmış</span>
        </div>
        @if(session('success')) <div class="alert alert-success mx-3 mt-3 mb-0">{{ session('success') }}</div> @endif
        @if(session('error')) <div class="alert alert-danger mx-3 mt-3 mb-0">{{ session('error') }}</div> @endif
        @if($errors->any())
            <div class="alert alert-danger mx-3 mt-3 mb-0"><strong>İşlem tamamlanamadı.</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
    @if($canManageMethods)
    <form action="{{ route('personnel.methods.store', $personnel->id) }}" method="POST" class="card card-body mb-3 mk-method-add">
        @csrf
        <label class="form-label fw-bold" for="lab_parameter_id">Lab Parameters üzerinden metot/parametre seç</label>
        <div class="row g-2 align-items-end">
            <div class="col-md-9">
                <select class="form-select" name="lab_parameter_id" id="lab_parameter_id" required>
                    <option value="">Metot / parametre seçiniz</option>
                    @foreach($labParameters->groupBy(fn ($p) => trim((string) $p->method_tr) ?: 'Metot belirtilmemiş') as $method => $items)
                    <optgroup label="{{ $method }}">
                        @foreach($items as $p)
                        <option value="{{ $p->id }}" @selected(old('lab_parameter_id') == $p->id)>
                            {{ $p->parameter }} · {{ $p->sample_type }} · {{ $p->scope }} (ID: {{ $p->id }})
                        </option>
                        @endforeach
                    </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3"><button class="btn btn-primary w-100" type="submit">Metot Ata</button></div>
        </div>
    </form>
    @endif


        <div class="mk-method-tools">
            <input id="mk-method-search" class="form-control mk-search" type="search" placeholder="Metot veya parametre ara..." aria-label="Metot veya parametre ara">
            <select id="mk-method-status" class="form-select" aria-label="Yetki durumuna göre filtrele">
                <option value="">Tüm durumlar</option>
                <option value="planned">Planlandı</option>
                <option value="evaluated">Değerlendirildi</option>
                <option value="authorized">Yetkili</option>
                <option value="needs_training">Tekrar eğitim</option>
                <option value="suspended">Askıda</option>
            </select>
        </div>
        <div class="mk-info-strip">Metot ataması → Eğitim / değerlendirme → Yönetici yetkilendirmesi → Periyodik izleme. Her aşamanın kaydı ve geçmişi ilgili metot detayında korunur.</div>
    @if($mkReviewDueSoon->isNotEmpty() || $mkReviewOverdue->isNotEmpty())
    <div class="mx-3 mb-3 alert {{ $mkReviewOverdue->isNotEmpty() ? 'alert-danger' : 'alert-warning' }}" role="alert">
        <strong>Metot yetkinlik izleme uyarısı:</strong>
        @if($mkReviewOverdue->isNotEmpty())
            {{ $mkReviewOverdue->count() }} metotta izleme tarihi geçti.
        @endif
        @if($mkReviewDueSoon->isNotEmpty())
            {{ $mkReviewDueSoon->count() }} metotta izleme tarihine 30 gün veya daha az kaldı.
        @endif
        <div class="small mt-1">Detay / Geçmiş alanından yeni izleme tarihi kaydedebilir veya yetkili yönetici olarak tarih düzeltmesi yapabilirsiniz.</div>
    </div>
    @endif
    <div class="table-responsive">
        <table class="table table-hover align-middle mk-method-table">
            <thead class="table-light"><tr>
                <th>Metot / Parametre</th><th>Yetkinlik</th><th>Yetki durumu</th>
                <th>Yetki tarihi</th><th>Geçerlilik</th><th>Sonraki izleme</th><th>İşlemler</th>
            </tr></thead>
            <tbody>
            @forelse($personnel->methodCompetencies->sortBy(fn ($r) => $r->labParameter?->method_tr) as $r)
                @php
                $expired = $r->status === 'authorized' && !$r->isActive();
                $reviewDays = ($r->isActive() && $r->next_review_on)
                    ? $mkToday->diffInDays($r->next_review_on->copy()->startOfDay(), false) : null;
                $reviewOverdue = !$expired && $reviewDays !== null && $reviewDays < 0;
                $reviewSoon = !$expired && $reviewDays !== null && $reviewDays >= 0 && $reviewDays <= 30;
                $statusText = ['planned'=>'Planlandı','needs_training'=>'Tekrar Eğitim','evaluated'=>'Değerlendirildi','authorized'=>'Yetkili','suspended'=>'Askıda'][$r->status] ?? $r->status;
                $statusColor = $expired ? 'bg-danger' : ($reviewOverdue ? 'bg-danger' : ($reviewSoon ? 'bg-warning text-dark' : match($r->status) {
                    'authorized'=>'bg-success', 'evaluated'=>'bg-info text-dark',
                    'suspended'=>'bg-danger', 'needs_training'=>'bg-warning text-dark', default=>'bg-secondary'
                }));
                @endphp
                <tr data-mk-method-row data-mk-status="{{ $r->status }}">
                    <td>
                        <strong>{{ $r->labParameter?->method_tr ?? 'Parametre kaydı bulunamadı' }}</strong><br>
                        <small>{{ $r->labParameter?->parameter }} · {{ $r->labParameter?->scope }} · #{{ $r->lab_parameter_id }}</small>
                    </td>
                    <td>{{ ['observer'=>'Gözlem','supervised'=>'Gözetimli','independent'=>'Bağımsız'][$r->level] ?? '-' }}</td>
                    <td><span class="badge {{ $statusColor }}">{{ $expired ? 'Süresi Dolmuş' : ($reviewOverdue ? 'İzleme Gecikti' : ($reviewSoon ? 'İzleme Yaklaşıyor' : $statusText)) }}</span></td>
                    <td>{{ $r->authorized_at?->format('d.m.Y') ?? '-' }}</td>
                    <td>{{ $r->valid_until?->format('d.m.Y') ?? 'Süre belirtilmedi' }}</td>
                    <td>
                        {{ $r->next_review_on?->format('d.m.Y') ?? '-' }}
                        @if($reviewOverdue)<div class="small text-danger fw-semibold">{{ abs((int) $reviewDays) }} gün gecikti</div>
                        @elseif($reviewSoon)<div class="small text-warning-emphasis fw-semibold">{{ (int) $reviewDays }} gün kaldı</div>@endif
                    </td>
                    <td>
                        <details>
                            <summary class="btn btn-sm btn-outline-primary mk-details-trigger">Detay / Geçmiş</summary>
                            <div class="border rounded p-3 mt-2 mk-details-content">
                                <p class="small mb-1"><strong>Yetki tarihi:</strong> {{ $r->authorized_at?->format('d.m.Y') ?? 'Henüz yetki verilmedi' }} | <strong>Sonraki izleme:</strong> {{ $r->next_review_on?->format('d.m.Y') ?? '-' }}</p>
                                <p class="small mb-1"><strong>Değerlendirme:</strong> {{ $r->evaluated_at?->format('d.m.Y') ?? '-' }} / {{ $r->evaluation_result === 'passed' ? 'Başarılı' : ($r->evaluation_result === 'failed' ? 'Başarısız' : '-') }}</p>
                                <p class="small mb-1"><strong>Kanıt referansı:</strong> {{ $r->evidence_reference ?: '-' }}</p>
                                <p class="small mb-2"><strong>Not:</strong> {{ $r->evaluation_notes ?: '-' }}</p>
                                <strong class="small">İşlem geçmişi</strong>
                                <ul class="small ps-3">
                                @foreach($r->events as $evt)
                                    <li>{{ $evt->created_at?->format('d.m.Y H:i') }} — {{ $evt->action }} — {{ $evt->changedBy?->name ?? 'Sistem' }}</li>
                                @endforeach
                                </ul>

                                @if($canManageMethods)
                                @if($r->status === 'authorized')
                                <form action="{{ route('personnel.methods.dates.update', [$personnel->id, $r->id]) }}" method="POST" class="border-top pt-2 mt-2">
                                    @csrf @method('PUT')
                                    <strong class="small">Yetki / izleme tarihlerini düzelt</strong>
                                    <div class="row g-2 mt-1">
                                        <div class="col-sm-6"><label class="form-label small">Yetki tarihi</label><input type="date" name="authorized_at" class="form-control form-control-sm" value="{{ $r->authorized_at?->format('Y-m-d') }}" required></div>
                                        <div class="col-sm-6"><label class="form-label small">Geçerlilik bitişi</label><input type="date" name="valid_until" class="form-control form-control-sm" value="{{ $r->valid_until?->format('Y-m-d') }}"></div>
                                        <div class="col-sm-6"><label class="form-label small">Sonraki izleme tarihi</label><input type="date" name="next_review_on" class="form-control form-control-sm" value="{{ $r->next_review_on?->format('Y-m-d') }}" required></div>
                                        <div class="col-12"><label class="form-label small">Değişiklik gerekçesi</label><textarea name="change_reason" class="form-control form-control-sm" required rows="2" placeholder="Örn. tarih düzeltmesi / yeni izleme planı"></textarea></div>
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-outline-primary mt-2">Tarihleri Güncelle</button>
                                </form>
                                @endif
                                @if(in_array($r->status, ['planned','needs_training','evaluated','suspended']) || $expired)
                                <form action="{{ route('personnel.methods.assess', [$personnel->id,$r->id]) }}" method="POST" class="border-top pt-2 mt-2">
                                    @csrf
                                    <strong class="small">Eğitim / Yetkinlik değerlendirmesi</strong>
                                    <div class="row g-2 mt-1">
                                        <div class="col-sm-6"><label class="form-label small">Eğitim tarihi</label><input type="date" name="training_at" class="form-control form-control-sm" required></div>
                                        <div class="col-sm-6"><label class="form-label small">Değerlendirme tarihi</label><input type="date" name="evaluated_at" class="form-control form-control-sm" required></div>
                                        <div class="col-sm-6"><label class="form-label small">Sonuç</label><select name="evaluation_result" class="form-select form-select-sm" required><option value="passed">Başarılı</option><option value="failed">Başarısız</option></select></div>
                                        <div class="col-sm-6"><label class="form-label small">Seviye</label><select name="level" class="form-select form-select-sm" required><option value="observer">Gözlem</option><option value="supervised">Gözetimli</option><option value="independent">Bağımsız</option></select></div>
                                        <div class="col-12"><label class="form-label small">Kanıt/sertifika/tutanak referansı</label><input name="evidence_reference" class="form-control form-control-sm" maxlength="2000" required></div>
                                        <div class="col-12"><label class="form-label small">Değerlendirme notu</label><textarea name="evaluation_notes" class="form-control form-control-sm" rows="2"></textarea></div>
                                    </div>
                                    <button class="btn btn-sm btn-primary mt-2" type="submit">Değerlendirmeyi Kaydet</button>
                                </form>
                                @endif
                                @if($r->status === 'evaluated' && $r->evaluation_result === 'passed' && $r->level === 'independent')
                                <form action="{{ route('personnel.methods.authorize', [$personnel->id,$r->id]) }}" method="POST" class="border-top pt-2 mt-2">
                                    @csrf
                                    <strong class="small">Yetkili yönetici onayı — bağımsız işlem</strong>
                                    <div class="row g-2 mt-1">
                                        <div class="col-sm-6"><label class="form-label small">Yetki tarihi</label><input name="authorized_at" type="date" class="form-control form-control-sm" required></div>
                                        <div class="col-sm-6"><label class="form-label small">Geçerlilik bitişi (isteğe bağlı)</label><input name="valid_until" type="date" class="form-control form-control-sm"></div>
                                        <div class="col-sm-6"><label class="form-label small">Sonraki izleme tarihi</label><input name="next_review_on" type="date" class="form-control form-control-sm" required></div>
                                        <div class="col-12"><label class="form-label small">Yetki gerekçesi</label><textarea name="notes" class="form-control form-control-sm" required rows="2"></textarea></div>
                                    </div>
                                    <button class="btn btn-sm btn-success mt-2" type="submit">Yetki Ver</button>
                                </form>
                                @endif
                                @if($r->status === 'authorized' && !$expired)
                                <form action="{{ route('personnel.methods.review', [$personnel->id,$r->id]) }}" method="POST" class="border-top pt-2 mt-2">
                                    @csrf
                                    <strong class="small">Periyodik yetkinlik izlemesi</strong>
                                    <div class="row g-2 mt-1">
                                        <div class="col-sm-6"><label class="form-label small">İzleme tarihi</label><input name="reviewed_at" type="date" class="form-control form-control-sm" required></div>
                                        <div class="col-sm-6"><label class="form-label small">İzleme sonucu</label><select name="review_result" class="form-select form-select-sm"><option value="satisfactory">Yeterli</option><option value="unsatisfactory">Yetersiz - askıya al</option></select></div>
                                        <div class="col-sm-6"><label class="form-label small">Sonraki izleme</label><input name="next_review_on" type="date" class="form-control form-control-sm" value="{{ $r->next_review_on?->format('Y-m-d') }}"><div class="form-text">Yeterli değerlendirmesinde yeni tarih girilmelidir.</div></div>
                                        <div class="col-12"><label class="form-label small">İzleme kanıtı / açıklama</label><textarea name="review_notes" class="form-control form-control-sm" required rows="2"></textarea></div>
                                    </div>
                                    <button class="btn btn-sm btn-outline-primary mt-2" type="submit">İzlemeyi Kaydet</button>
                                </form>
                                @endif
                                @if(in_array($r->status, ['authorized','evaluated'], true))
                                <form action="{{ route('personnel.methods.suspend', [$personnel->id,$r->id]) }}" method="POST" class="border-top pt-2 mt-2">
                                    @csrf
                                    <label class="form-label small">Yetki askıya alma gerekçesi</label>
                                    <textarea name="reason" class="form-control form-control-sm" required rows="2"></textarea>
                                    <button class="btn btn-sm btn-outline-danger mt-2" type="submit">Yetkiyi Askıya Al</button>
                                </form>
                                @endif
                                @endif
                            </div>
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">Henüz atanmış metot bulunmuyor. Yukarıdan Lab Parameters kaydı seçerek başlayabilirsiniz.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>


        <div class="mk-legacy">
    @if($personnel->competencies->isNotEmpty())
    <details class="mt-3 mb-4">
        <summary class="text-muted">Eski Competency kayıtları (yalnızca geçmiş / salt okunur)</summary>
        <ul class="small mt-2">@foreach($personnel->competencies as $legacy)
            <li>{{ $legacy->method }} — Seviye: {{ $legacy->pivot->level }} — Tarih: {{ $legacy->pivot->granted_at }}</li>
        @endforeach</ul>
    </details>
    @endif

        </div>
    </section>

    <div class="mk-helper" style="text-align:right">MKWeP · Personel Yönetimi · Metot yetkinlikleri Lab Parameters ile bağlantılıdır.</div>
</div>
<script>
(function(){
    var root = document.getElementById('mk-personnel-detail');
    if (!root) return;
    var search = root.querySelector('#mk-method-search');
    var status = root.querySelector('#mk-method-status');
    if (!search || !status) return;
    function filterMethods(){
        var query = (search.value || '').toLocaleLowerCase('tr-TR').trim();
        var selected = status.value;
        var rows = root.querySelectorAll('[data-mk-method-row]');
        rows.forEach(function(row){
            var text = (row.textContent || '').toLocaleLowerCase('tr-TR');
            var matchesQuery = !query || text.indexOf(query) !== -1;
            var matchesStatus = !selected || row.getAttribute('data-mk-status') === selected;
            row.classList.toggle('mk-hidden-method', !(matchesQuery && matchesStatus));
        });
    }
    search.addEventListener('input', filterMethods);
    status.addEventListener('change', filterMethods);
})();
</script>
@endsection
