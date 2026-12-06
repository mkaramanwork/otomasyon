@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between align-items-center mb-3"><div><h4>{{$row->record_no}} — {{$snapshot['title']??'Form Kaydı'}}</h4><div class="small text-muted">{{$snapshot['doc_no']??''}} · R{{str_pad((string)($snapshot['revision']??0),2,'0',STR_PAD_LEFT)}} · {{$row->created_at}}</div></div>
@if($document)<a href="{{route('qdms.form_records.index',[$system,$document])}}" class="btn btn-outline-secondary">Kayıtlara dön</a>@endif</div>
@if(!empty($snapshot['dynamic_form']))
<div class="alert alert-light border small">Ana kayıt kimliği: {{ $snapshot['dynamic_form']['record_id']??'—' }} · Modül: {{ $snapshot['dynamic_form']['content']['layout']['page']['form_context']['module']??'—' }}</div>
@endif
<a class="btn btn-outline-secondary mb-3" href="{{route('qdms.documents.index',[$system,'section'=>'filled_forms'])}}">Canlı Dolu Formlar</a>
<div class="card"><div class="card-body"><div class="table-responsive"><table class="table table-sm table-bordered"><tbody>
@foreach(($snapshot['fields']??[]) as $f)<tr><th style="width:38%">{{$f['label']??'Alan'}}</th><td>{{is_bool($payload['answers'][$f['id']]??null) ? (!empty($payload['answers'][$f['id']])?'Evet':'Hayır') : ($payload['answers'][$f['id']]??'—')}}</td></tr>@endforeach
</tbody></table></div>
@if($document && !empty($snapshot['dynamic_form']['content']))
  <a class="btn btn-outline-success mb-3" target="_blank" rel="noopener" href="{{route('qdms.documents.export.pdf',[$system,$document,$snapshot['version_id'],'qdms_form_record'=>$row->id,'inline'=>1])}}">Doldurulan formun PDF çıktısı / Yazdır</a>
  <a class="btn btn-outline-secondary mb-3" href="{{route('qdms.documents.export.pdf',[$system,$document,$snapshot['version_id'],'qdms_form_record'=>$row->id])}}">PDF indir</a>
  @foreach(($snapshot['dynamic_form']['content']['blocks']??[]) as $db)
    @if(isset($snapshot['dynamic_form']['results'][$db['id']??'']) && ($db['type']??'')!=='field')
      @php $value=(string)($snapshot['dynamic_form']['content']['values'][$db['id']]??''); @endphp
      @if(($db['type']??'')==='table')
      @include('qdms.forms.related-table',['db'=>$db,'value'=>$value])
      @else <div class="border p-2" style="white-space:pre-wrap">{{$value}}</div> @endif
    @endif
  @endforeach
@endif
<div class="small text-muted">Bu kayıt doldurulduğu form sürümüne bağlanmıştır. Cevaplar ve sürüm kimliği kaydedildikten sonra otomatik olarak değiştirilmez.</div></div></div>
@endsection
