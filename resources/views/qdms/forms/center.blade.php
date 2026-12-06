@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between align-items-center mb-3"><div><h4>Canlı Dolu Formlar</h4><p class="text-muted mb-0">{{$system->name}} · Yayınlı formlar ve operasyonel kayıtlar</p></div><a class="btn btn-outline-secondary" href="{{route('qdms.systems.show',$system)}}">KYS ana ekranı</a></div>
<form method="get" action="{{route('qdms.documents.index',$system)}}" class="d-flex gap-2 mb-3"><input type="hidden" name="section" value="filled_forms"><select class="form-select" name="module"><option value="">Tüm modüller</option>@foreach(\App\Support\QdmsFormModules::options() as $key=>$label)<option value="{{$key}}" @selected($module===$key)>{{$label}}</option>@endforeach</select><input class="form-control" name="search" value="{{$search}}" placeholder="Form veya kayıt no ara"><button class="btn btn-outline-primary">Filtrele</button><a class="btn btn-outline-secondary" href="{{route('qdms.documents.index',[$system,'section'=>'filled_forms'])}}">Temizle</a></form>
@if(!empty($formAssignments))
<details open class="card mb-3"><summary class="card-header fw-semibold">Yayınlı dinamik form atamaları ({{ count($formAssignments) }})</summary><div class="card-body">
<div class="form-text mb-2">Atamalar yayınlı formun ana kaynak tanımından okunur. Modül ekranları değiştirilmez; formu QDMS üzerinden çağırabilirsiniz.</div>
<div class="table-responsive"><table class="table table-sm table-bordered align-middle"><thead><tr><th>Modül ataması</th><th>Yayınlı form</th><th>Ana kaynak</th><th>Kimlik</th><th>İşlem</th></tr></thead><tbody>
@foreach($formAssignments as $fa)
<tr><td>{{ $fa['context']['module'] ?: 'Atanmamış' }}</td><td>{{ $fa['document']->doc_no }} — {{ $fa['document']->title }} · R{{ $fa['revision'] }}</td><td>{{ $fa['context']['source'] }}</td><td>{{ $fa['context']['key'] }}</td><td><a class="btn btn-sm btn-primary" href="{{ route('qdms.form_records.create',[$system,$fa['document'],'qdms_dynamic'=>1,'qdms_module'=>$fa['context']['module']]) }}">Form oluştur</a> <a class="btn btn-sm btn-outline-primary" href="{{ route('qdms.form_records.index',[$system,$fa['document']]) }}">Kayıtlar</a></td></tr>
@endforeach
</tbody></table></div></div></details>
@endif 
@if(empty($formAssignments))<div class="alert alert-light border">Erişilebilir yayınlı dinamik form bulunamadı.</div>@endif
<h5 class="mt-4">Oluşturulan form kayıtları</h5>
<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Kayıt No</th><th>Form</th><th>Ana kayıt</th><th>Oluşturulma</th><th>İşlem</th></tr></thead><tbody>
@forelse($records as $r)
 @php $snap=json_decode((string)$r->data_snapshot,true)?:[];$dyn=$snap['dynamic_form']??[];$doc=$dyn?collect($formAssignments)->first(fn($a)=>(int)$a['document']->id===(int)($snap['form_document_id']??0)):null;$canSee=$doc && (empty($dyn['requires_admin'])&&!\App\Support\QdmsStudioForm::needsAdmin($dyn['content']??[]) || \App\Support\QdmsStudioRead::dynamicAllowed($system)); @endphp
 @if($canSee)<tr><td>{{$r->record_no}}</td><td>{{$snap['doc_no']??''}} — {{$r->title}}</td><td>{{$dyn['record_id']??'—'}}</td><td>{{$r->created_at}}</td><td><a class="btn btn-sm btn-outline-primary" href="{{route('qdms.form_records.show',[$system,$r->id])}}">Aç</a> <a class="btn btn-sm btn-outline-success" href="{{route('qdms.documents.export.pdf',[$system,$doc['document'],$snap['version_id'],'qdms_form_record'=>$r->id])}}">PDF</a></td></tr>@endif
@empty<tr><td colspan="5">Kayıt bulunamadı.</td></tr>@endforelse
</tbody></table></div>{{$records->links()}}
@endsection
