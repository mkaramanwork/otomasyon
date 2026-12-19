@extends('layouts.admin')
@section('title','VMS Kayıt Detayı')
@section('css') @include('vms.style') @endsection
@section('content')
@php
    $labels=config('vms_definitions');
    $m=$row->metadata??[];
    $fieldLabels=['category'=>'Kategori','symbol'=>'Formül sembolü','unit'=>'Ölçüm birimi','method'=>'Metot','matrix'=>'Matris','value_type'=>'Veri tipi','default_value'=>'Varsayılan değer','minimum'=>'Minimum','maximum'=>'Maksimum','resolution'=>'Çözünürlük','uncertainty'=>'Belirsizlik','notes'=>'Teknik not','brand'=>'Marka','model'=>'Model','serial_no'=>'Seri numarası','range_min'=>'Ölçüm aralığı alt sınırı','range_max'=>'Ölçüm aralığı üst sınırı','calibration_date'=>'Kalibrasyon tarihi','calibration_due_at'=>'Kalibrasyon termini','certificate'=>'Sertifika numarası','calibration_point'=>'Kalibrasyon noktası','coverage_factor'=>'Kapsam faktörü k','correction'=>'Düzeltme','manufacturer'=>'Üretici','supplier'=>'Tedarikçi','lot'=>'Lot','analyte'=>'Analit','reference_value'=>'Referans değer','expiry_date'=>'Son kullanım tarihi','received_date'=>'Kabul tarihi','opened_date'=>'Açılış tarihi','storage'=>'Saklama koşulları','traceability'=>'Metrolojik izlenebilirlik','url'=>'Kaynak bağlantısı','institution'=>'Yayımlayan kurum','revision'=>'Revizyon','publish_date'=>'Yayın tarihi','review_date'=>'Gözden geçirme tarihi','scope'=>'Kapsam','document_status'=>'Doküman durumu'];
@endphp
<div class="vms-ui container-fluid py-2">
@include('vms.page-heading',['heading'=>$labels['vmsTitles'][$type],'icon'=>$labels['vmsIcons'][$type],'backUrl'=>route('vms.definitions.index',$type),'backLabel'=>'Kütüphaneye dön'])
<div class="vms-hero d-flex justify-content-between align-items-start flex-wrap gap-3"><div><h1>{{ $row->name }}</h1><p>{{ $row->code }} · {{ $row->source_key??'Bağımsız VMS kaydı' }}</p><span class="vms-chip {{ $row->is_active?'ready':'' }} mt-3">{{ $row->is_active?'Aktif':'Pasif' }}</span></div>@if($canManage)<a class="btn btn-outline-primary" href="{{ route('vms.definitions.edit',[$type,$row]) }}">Düzenle</a>@endif</div>
@include('vms.messages')
<div class="vms-panel"><div class="vms-panel-head">Teknik bilgiler</div><div class="vms-panel-body"><dl class="row mb-0">
@forelse($m as $key=>$value)
@continue($key==='attachment')
<dt class="col-md-4 py-2 border-bottom">{{ $fieldLabels[$key]??$key }}</dt><dd class="col-md-8 py-2 border-bottom mb-0 text-break">
@if($key==='category'){{ $labels['vmsCategories'][$type][$value??'']??'—' }}
@elseif($key==='document_status'){{ $labels['vmsDocumentStatuses'][$value??'']??'—' }}
@elseif($key==='url' && is_string($value) && preg_match('~^https?://~i',$value))<a href="{{ $value }}" target="_blank" rel="noopener noreferrer">{{ $value }}</a>
@else{{ is_scalar($value) && $value!==''?$value:'—' }}@endif
</dd>
@empty<div class="col-12 vms-empty">Teknik bilgi girilmemiş.</div>@endforelse
</dl>@if(!empty($m['attachment']) && in_array($type,['reference','reference_material'],true))<div class="mt-3"><a class="btn btn-outline-primary" href="{{ route('vms.definitions.attachment',[$type,$row]) }}"><i class="bi bi-file-earmark-pdf me-1"></i>{{ $m['attachment']['name']??'PDF indir' }}</a><div class="vms-muted mt-2 text-break">SHA-256: {{ $m['attachment']['sha256']??'—' }}</div></div>@endif</div></div>
@if($row->source_snapshot)<div class="vms-panel"><div class="vms-panel-head">Kaynak kayıt anlık görüntüsü</div><div class="vms-panel-body"><dl class="row mb-0">@foreach($row->source_snapshot as $key=>$value)<dt class="col-md-4">{{ $key }}</dt><dd class="col-md-8 text-break">{{ is_scalar($value)?$value:'—' }}</dd>@endforeach</dl></div></div>@endif
</div>
@endsection
