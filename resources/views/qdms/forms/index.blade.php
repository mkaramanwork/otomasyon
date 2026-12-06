@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between align-items-center mb-3"><div><h4>{{$document->title}} — Form Kayıtları</h4><div class="text-muted">{{$document->doc_no}}</div></div><a href="{{route('qdms.form_records.create',[$system,$document])}}" class="btn btn-primary">+ Yeni kayıt doldur</a></div>
<a class="btn btn-outline-secondary mb-3" href="{{route('qdms.documents.index',[$system,'section'=>'filled_forms'])}}">Canlı Dolu Formlar</a>
<form method="get" action="{{route('qdms.form_records.index',[$system,$document])}}"><input type="hidden" name="export" value="zip"><div class="d-flex gap-2 mb-2"><button class="btn btn-sm btn-outline-success" name="scope" value="selected">Seçilen PDF'leri ZIP indir</button><button class="btn btn-sm btn-outline-success" name="scope" value="all">Tüm PDF'leri ZIP indir (en çok 40)</button></div><div class="table-responsive"><table class="table table-bordered table-hover"><thead><tr><th>Seç</th><th>Kayıt No</th><th>Form Sürümü</th><th>Ana kayıt kimliği</th><th>Doldurulma</th><th>İşlem</th></tr></thead><tbody>
@forelse($records as $r)
@php $snap=json_decode((string)$r->data_snapshot,true)?:[]; $dyn=$snap['dynamic_form']??[]; $canSee=empty($dyn['requires_admin'])||\App\Support\QdmsStudioRead::dynamicAllowed($system); @endphp
<tr><td>@if($canSee)<input type="checkbox" name="record_ids[]" value="{{$r->id}}" aria-label="{{$r->record_no}}">@endif</td><td>{{$r->record_no}}</td><td>#{{$r->document_version_id}} · R{{$snap['revision']??'—'}}</td><td>{{ $canSee ? ($dyn['record_id']??'—') : '—' }}</td><td>{{$r->created_at}}</td><td><a href="{{route('qdms.form_records.show',[$system,$r->id])}}" class="btn btn-sm btn-outline-primary">Aç</a></td></tr>
@empty<tr><td colspan="6">Henüz doldurulmuş kayıt yok.</td></tr>@endforelse
</tbody></table></div></form>{{$records->links()}}
@endsection
