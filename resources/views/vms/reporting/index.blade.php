@extends('vms.workspace.shell')
@section('workspace')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
 <div><h2 class="h4 mb-1">{{ request()->routeIs('vms.reporting.approvals')?'Onay Merkezi':'Teknik Raporlar / Rapor Tasarım Merkezi' }}</h2><p class="text-secondary mb-0">QDMS kontrollü kaynak · ANKA deney kayıtları · revizyonlu raporlar</p></div>
 <div><a class="btn btn-outline-primary" href="{{ route('vms.reporting.index') }}">Rapor Tasarım Merkezi</a> <a class="btn btn-outline-secondary" href="{{ route('vms.reporting.approvals') }}">Onay bekleyenler</a></div>
</div>
<div class="card mb-3"><div class="card-header">Metot çalışması seç</div><div class="card-body">
 @forelse($canCreate as $study)
 <div class="d-flex flex-wrap align-items-center justify-content-between border-bottom py-2 gap-2"><div><strong>{{ $study->title }}</strong><div class="small text-secondary">VMS-{{ str_pad($study->id,6,'0',STR_PAD_LEFT) }} · {{ $study->method_snapshot['code']??'' }}</div></div><form method="POST" class="d-flex flex-wrap gap-2" action="{{ route('vms.reporting.create',$study) }}">@csrf<select class="form-select form-select-sm w-auto" name="kind" aria-label="Rapor türü">@foreach(\App\Services\Vms\ReportData::KINDS as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select><button class="btn btn-sm btn-primary">Rapor tasarla / devam et</button></form></div>
 @empty <p class="text-secondary mb-0">Rapor düzenleme yetkili çalışmanız bulunmuyor.</p> @endforelse
</div></div>
<div class="card"><div class="card-header">Rapor kayıtları</div><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Rapor</th><th>Çalışma</th><th>Revizyon</th><th>QDMS kaynağı</th><th>Durum</th><th></th></tr></thead><tbody>
@forelse($reports as $report)
<tr><td>{{ $report->design['code']??'' }}<div class="small text-secondary">{{ \App\Services\Vms\ReportData::KINDS[$report->design['kind']??'method']??'' }}</div></td><td>{{ $report->snapshot['title']??'' }}</td><td>{{ $report->revision }}</td><td>{{ $report->design['qdms']['doc_no']??'—' }} @if(isset($report->design['qdms']['revision'])) / Rev. {{ $report->design['qdms']['revision'] }} @endif</td><td>{{ ['draft'=>'Taslak','submitted'=>'Teknik kontrol bekliyor','reviewed'=>'Onay bekliyor','approved'=>'Onaylı','returned'=>'İade edildi'][$report->status]??$report->status }}</td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('vms.reporting.show',$report) }}">Aç</a></td></tr>
@empty <tr><td colspan="6" class="text-secondary">Kayıt bulunmuyor.</td></tr> @endforelse
</tbody></table></div></div>
@endsection
