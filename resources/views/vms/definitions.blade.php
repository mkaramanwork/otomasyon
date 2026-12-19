@extends('layouts.admin')
@section('title','VMS Tanımlama Kütüphanesi')
@section('css') @include('vms.style') @endsection
@section('content')
@php
    $labels=config('vms_definitions');
    $title=$labels['vmsTitles'][$type];
    $headings=match($type){'parameter'=>['Kategori / Sembol','Birim / Metot'],'equipment'=>['Model / Seri no','Kalibrasyon termini'],'reference_material'=>['Tür / Lot / Analit','Referans değer / Son kullanım'],'reference'=>['Tür / Kurum','Revizyon / Doküman durumu']};
    $sourceLabel=$type==='reference'?'Dış kaynaklı dokümanlar (ExternalDocument)' :'Mevcut LAB kayıtları';
@endphp
<div class="vms-ui container-fluid py-2">
@include('vms.page-heading',['heading'=>$title,'icon'=>$labels['vmsIcons'][$type]])
<div class="vms-hero d-flex justify-content-between align-items-start flex-wrap gap-3"><div><h1>{{ $type==='reference'?'Teknik kaynaklar':$title }}</h1><p>{{ $labels['vmsDescriptions'][$type] }}</p><span class="badge text-bg-primary mt-3">{{ $rows->total() }} kayıt</span></div>@if($canManage)<a class="btn btn-outline-primary" href="{{ route('vms.definitions.create',$type) }}"><i class="bi bi-plus-lg me-1"></i> Yeni tanımlama</a>@endif</div>
@include('vms.messages')
@if($type!=='reference_material')
<div class="vms-panel"><div class="vms-panel-head d-flex justify-content-between align-items-center flex-wrap gap-2"><span><i class="bi bi-link-45deg me-2"></i>{{ $sourceLabel }}</span><form class="d-flex gap-2" method="GET" action="{{ route('vms.definitions.index',$type) }}"><input class="form-control form-control-sm" name="source_q" value="{{ $sq }}" placeholder="Ad, kod veya model ara" aria-label="Kaynak kayıt ara"><button class="btn btn-sm btn-outline-primary">Ara</button></form></div><div class="vms-panel-body pb-2"><p class="vms-muted mb-2">Kaynak salt okunurdur. Seçilen kayıt VMS'ye anlık kopya olarak alınır; kaynak değişmez. Otomatik eşitleme yoktur. Kaynak tablo: {{ $schema['table'] ?? '—' }}. @if($sourceRows) Toplam {{ $sourceRows->total() }} kayıt. @endif</p>@if($sourceError)<div class="alert alert-warning">Kaynak bağlantısı başarısız. Bağımsız VMS kayıtları kullanılabilir.</div>@elseif(!$schema)<div class="alert alert-secondary">Uyumlu kaynak tablo bulunamadı. Yeni VMS tanımlaması oluşturabilirsiniz.</div>@endif</div>
@if($schema && !$sourceError && $sourceRows)<div class="table-responsive"><table class="table table-hover vms-table mb-0"><thead><tr><th>ID</th><th>Kaynak kayıt</th><th>Bilgi</th><th>İşlem</th></tr></thead><tbody>@forelse($sourceRows as $s)<tr><td>{{ $s['id'] }}</td><td>{{ $s[$schema['name']] }}</td><td>@if($type==='parameter'){{ $s['method_tr']??'—' }} · {{ $s['unit']??'—' }}@elseif($type==='equipment'){{ $s['tag']??'—' }} · {{ $s['model']??'—' }}<div class="vms-muted">Seri: {{ $s['serial_no']??'—' }} · Durum: {{ $s['status']??'—' }} · Kalibrasyon: {{ $s['calibration_due_at']??'—' }}</div>@else{{ $s['document_code']??'—' }} · {{ $s['institution']??'—' }}@endif</td><td>@if(in_array($schema['table'].':'.$s['id'],$linked,true))<span class="vms-chip ready">VMS'de mevcut</span>@elseif($canManage)<form method="POST" action="{{ route('vms.definitions.import',$type) }}">@csrf<input type="hidden" name="source_id" value="{{ $s['id'] }}"><input type="hidden" name="source_table" value="{{ $schema['table'] }}"><button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-lg"></i> VMS'ye al</button></form>@else<span class="text-secondary">Salt okunur</span>@endif</td></tr>@empty<tr><td colspan="4" class="vms-empty">Kaynak kayıt bulunamadı.</td></tr>@endforelse</tbody></table></div><div class="px-3 pt-3">{{ $sourceRows->links('pagination::bootstrap-5') }}</div>@endif</div>
@endif
<div class="vms-panel"><div class="vms-panel-head d-flex justify-content-between align-items-center flex-wrap gap-2"><span>VMS kütüphanesi</span><form class="d-flex gap-2" method="GET" action="{{ route('vms.definitions.index',$type) }}"><input name="q" class="form-control form-control-sm" value="{{ $q }}" placeholder="Kod veya ad ara" aria-label="VMS kayıt ara"><button class="btn btn-sm btn-outline-primary">Ara</button><a class="btn btn-sm btn-outline-secondary" href="{{ route('vms.definitions.index',$type) }}">Temizle</a></form></div>
<div class="table-responsive"><table class="table table-hover vms-table align-middle mb-0"><thead><tr><th>Kod / Tanım</th><th>{{ $headings[0] }}</th><th>{{ $headings[1] }}</th><th>Kaynak</th><th>Durum</th><th>İşlemler</th></tr></thead><tbody>
@forelse($rows as $row)
@php
    $m=$row->metadata??[];
    $category=$labels['vmsCategories'][$type][$m['category']??'']??'—';
    $due=$type==='reference_material'?($m['expiry_date']??null):($m['calibration_due_at']??null);
@endphp
<tr><td><div class="fw-semibold">{{ $row->name }}</div><div class="vms-muted">{{ $row->code }}</div></td>
<td>
@if($type==='parameter'){{ $category }}<div class="vms-muted">{{ $m['symbol']??'—' }}</div>
@elseif($type==='equipment'){{ $m['model']??'—' }}<div class="vms-muted">{{ $m['serial_no']??'—' }}</div>
@elseif($type==='reference_material'){{ $category }}<div class="vms-muted">Lot: {{ $m['lot']??'—' }} · {{ $m['analyte']??'—' }}</div>
@else{{ $category }}<div class="vms-muted">{{ $m['institution']??'—' }}</div>
@endif
</td><td>
@if($type==='parameter'){{ $m['unit']??'—' }}<div class="vms-muted">{{ $m['method']??'' }}</div>
@elseif($type==='equipment')<span class="{{ $due && $due < now()->toDateString()?'text-danger':'' }}">{{ $due??'Tanımsız' }}</span><div class="vms-muted">Termin bilgisi, uygunluk onayı değildir.</div>
@elseif($type==='reference_material'){{ $m['reference_value']??'—' }} {{ $m['unit']??'' }}<div class="{{ $due && $due < now()->toDateString()?'text-danger':'vms-muted' }}">SKT: {{ $due??'Tanımsız' }}</div>
@else{{ $m['revision']??'Tanımsız' }}<div class="vms-muted">{{ $labels['vmsDocumentStatuses'][$m['document_status']??'unverified']??'Doğrulanmadı' }}</div>
@endif
</td><td><span class="vms-chip {{ $row->source_key?'source':'' }}">{{ $row->source_key?($type==='reference'?'Dış kaynak kopyası':'LAB kopyası'):'VMS' }}</span></td><td><span class="vms-chip {{ $row->is_active?'ready':'' }}">{{ $row->is_active?'Aktif':'Pasif' }}</span></td>
<td><div class="d-flex gap-2 flex-wrap"><a class="btn btn-sm btn-outline-secondary" href="{{ route('vms.definitions.show',[$type,$row]) }}">İncele</a>@if($canManage)<a class="btn btn-sm btn-outline-primary" href="{{ route('vms.definitions.edit',[$type,$row]) }}">Düzenle</a><form method="POST" action="{{ route('vms.definitions.status',[$type,$row]) }}">@csrf @method('PATCH')<input type="hidden" name="active" value="{{ $row->is_active?0:1 }}"><button type="submit" class="btn btn-sm btn-outline-secondary">{{ $row->is_active?'Pasifleştir':'Aktifleştir' }}</button></form>@endif</div></td></tr>
@empty<tr><td colspan="6"><div class="vms-empty"><i class="bi bi-inbox fs-2 d-block mb-2"></i>VMS kütüphanesinde kayıt bulunamadı.</div></td></tr>@endforelse
</tbody></table></div><div class="px-3 pt-3">{{ $rows->links('pagination::bootstrap-5') }}</div></div>

</div>
@endsection
