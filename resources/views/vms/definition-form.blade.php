@extends('layouts.admin')
@section('title', 'VMS Tanımlama')
@section('css') @include('vms.style') @endsection
@section('content')
@php
    $labels = config('vms_definitions');
    $title = $labels['vmsTitles'][$type];
    $m = $row?->metadata ?? [];
    $fields = match($type) {
        'parameter' => ['symbol'=>['Formül sembolü','text'],'unit'=>['Ölçüm birimi','text'],'method'=>['Metot / standart','text'],'matrix'=>['Matris','text'],'default_value'=>['Varsayılan değer','text'],'minimum'=>['Minimum','number'],'maximum'=>['Maksimum','number'],'resolution'=>['Çözünürlük','number'],'uncertainty'=>['Belirsizlik değeri (türü notlarda)','number']],
        'equipment' => ['brand'=>['Marka','text'],'model'=>['Model','text'],'serial_no'=>['Seri numarası','text'],'unit'=>['Ölçüm birimi','text'],'range_min'=>['Ölçüm aralığı alt sınır','number'],'range_max'=>['Ölçüm aralığı üst sınır','number'],'resolution'=>['Çözünürlük','number'],'calibration_date'=>['Kalibrasyon tarihi','date'],'calibration_due_at'=>['Kalibrasyon termin tarihi','date'],'certificate'=>['Sertifika numarası','text'],'calibration_point'=>['Kalibrasyon noktası','number'],'uncertainty'=>['Genişletilmiş belirsizlik U','number'],'coverage_factor'=>['Kapsam faktörü k','number'],'correction'=>['Düzeltme değeri','number']],
        'reference_material' => ['manufacturer'=>['Üretici','text'],'supplier'=>['Tedarikçi','text'],'lot'=>['Lot / parti numarası','text'],'certificate'=>['Sertifika numarası','text'],'analyte'=>['Analit / özellik','text'],'matrix'=>['Matris','text'],'unit'=>['Ölçüm birimi','text'],'reference_value'=>['Referans değer','number'],'uncertainty'=>['Genişletilmiş belirsizlik U','number'],'coverage_factor'=>['Kapsam faktörü k','number'],'received_date'=>['Kabul tarihi','date'],'opened_date'=>['Açılış tarihi','date'],'expiry_date'=>['Son kullanım tarihi','date'],'storage'=>['Saklama koşulları','text'],'traceability'=>['Metrolojik izlenebilirlik','text'],'url'=>['Sertifika / kaynak bağlantısı (isteğe bağlı)','text']],
        'reference' => ['institution'=>['Yayımlayan kurum','text'],'revision'=>['Baskı / revizyon','text'],'publish_date'=>['Yayın tarihi','date'],'review_date'=>['Sonraki gözden geçirme tarihi','date'],'scope'=>['Uygulama kapsamı','text'],'url'=>['Teknik kaynak bağlantısı (isteğe bağlı)','text']],
    };
@endphp
<div class="vms-ui container-fluid py-2">
@include('vms.page-heading',['heading'=>$title,'icon'=>$labels['vmsIcons'][$type],'backUrl'=>route('vms.definitions.index',$type),'backLabel'=>'Kütüphaneye dön'])
<div class="vms-hero"><h1>{{ $title }} — {{ $row ? 'Düzenle' : 'Yeni kayıt' }}</h1><p>{{ $labels['vmsDescriptions'][$type] }}</p></div>
@include('vms.messages')
<form method="POST" enctype="multipart/form-data" action="{{ $row ? route('vms.definitions.update',[$type,$row]) : route('vms.definitions.store',$type) }}">
    @csrf
    @if($row) @method('PUT') @endif
    <div class="vms-panel"><div class="vms-panel-head">Kimlik bilgileri</div><div class="vms-panel-body">
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label" for="code">{{ $type==='reference'?'Doküman / standart kodu':'Kayıt kodu' }} *</label><input id="code" name="code" class="form-control" required maxlength="80" value="{{ old('code',$row?->code) }}"></div>
            <div class="col-md-8"><label class="form-label" for="name">{{ $type==='reference'?'Doküman başlığı':'Tanımlama adı' }} *</label><input id="name" name="name" class="form-control" required maxlength="200" value="{{ old('name',$row?->name) }}"></div>
        </div>
        @if($row?->source_key)<p class="vms-muted mt-3 mb-0">Kaynak: {{ $row->source_key }}. Düzenleme yalnızca VMS kopyasını etkiler.</p>@endif
    </div></div>
    <div class="vms-panel"><div class="vms-panel-head">{{ $type==='reference'?'Yayın ve teknik kaynak bilgileri':'Teknik özellikler' }}</div><div class="vms-panel-body"><div class="row g-3">
        @if(isset($labels['vmsCategories'][$type]))
            <div class="col-md-6"><label for="category" class="form-label">Kategori *</label><select id="category" class="form-select" name="metadata[category]" required><option value="">Seçiniz</option>@foreach($labels['vmsCategories'][$type] as $k=>$v)<option value="{{ $k }}" @selected(old('metadata.category',$m['category']??'')===$k)>{{ $v }}</option>@endforeach</select></div>
        @endif
        @if($type==='parameter')
            <div class="col-md-6"><label class="form-label" for="value_type">Veri tipi *</label><select id="value_type" name="metadata[value_type]" class="form-select" required>@foreach(['number'=>'Ondalık sayı','integer'=>'Tam sayı','text'=>'Metin','boolean'=>'Evet / Hayır'] as $k=>$v)<option value="{{ $k }}" @selected(old('metadata.value_type',$m['value_type']??'number')===$k)>{{ $v }}</option>@endforeach</select></div>
        @elseif($type==='reference')
            <div class="col-md-6"><label class="form-label" for="document_status">Doküman durumu *</label><select id="document_status" name="metadata[document_status]" class="form-select" required>@foreach($labels['vmsDocumentStatuses'] as $k=>$v)<option value="{{ $k }}" @selected(old('metadata.document_status',$m['document_status']??'unverified')===$k)>{{ $v }}</option>@endforeach</select></div>
        @endif
        @foreach($fields as $key=>[$label,$inputType])
            <div class="{{ in_array($key,['url','scope','traceability','storage'],true)?'col-md-6':'col-md-4' }}">
                <label for="f-{{ $key }}" class="form-label">{{ $label }}</label>
                <input id="f-{{ $key }}" name="metadata[{{ $key }}]" type="{{ $inputType }}" @if($inputType==='number') step="any" @endif class="form-control @error('metadata.'.$key) is-invalid @enderror" value="{{ old('metadata.'.$key,$m[$key]??'') }}">
                @error('metadata.'.$key)<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        @endforeach
        @if(in_array($type,['reference','reference_material'],true))
        <div class="col-md-6"><label class="form-label" for="attachment">{{ $type==='reference'?'Doküman PDF':'Sertifika PDF' }} (isteğe bağlı)</label><input id="attachment" name="attachment" type="file" accept="application/pdf,.pdf" class="form-control @error('attachment') is-invalid @enderror"><small class="text-secondary">PDF · En fazla 20 MB</small>@error('attachment')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @if($row && !empty($m['attachment']))<div class="mt-2"><a href="{{ route('vms.definitions.attachment',[$type,$row]) }}"><i class="bi bi-file-earmark-pdf"></i> {{ $m['attachment']['name']??'Mevcut PDF' }}</a></div>@endif</div>
        @endif
        <div class="col-12"><label class="form-label" for="notes">Teknik not / kaynak / kullanım koşulları</label><textarea id="notes" name="metadata[notes]" class="form-control" rows="4" maxlength="2000">{{ old('metadata.notes',$m['notes']??'') }}</textarea></div>
    </div></div></div>
    @if($row?->source_snapshot)<div class="vms-panel"><div class="vms-panel-head">Kaynak kayıt anlık görüntüsü</div><div class="vms-panel-body"><div class="row g-2">@foreach($row->source_snapshot as $key=>$val)<div class="col-md-4 text-break"><span class="vms-muted">{{ $key }}</span><div>{{ is_scalar($val)?$val:'—' }}</div></div>@endforeach</div></div></div>@endif
    <div class="d-flex gap-2 pb-4"><button type="submit" class="btn btn-primary px-4"><i class="bi bi-check2 me-1"></i> Kaydet</button><a class="btn btn-outline-secondary" href="{{ route('vms.definitions.index',$type) }}">Vazgeç</a></div>
</form>
</div>
@endsection
