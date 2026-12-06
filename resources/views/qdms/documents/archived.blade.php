@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><h5 class="m-0">Arşiv / {{$document->doc_no}} — {{$document->title}}</h5><a href="{{route('qdms.documents.index',$system)}}" class="btn btn-outline-secondary">Doküman Listesi</a></div>
<div class="alert alert-warning">Arşivlenmiş doküman. Yayınlı veya taslak hiçbir sürüm kullanımda değildir.</div>
<div class="card mb-3"><div class="card-header">Korunan Sürümler</div><div class="table-responsive"><table class="table table-bordered align-middle mb-0"><thead><tr><th>Revizyon</th><th>İterasyon</th><th>Durum</th><th>Oluşturulma</th><th>Çıktı</th></tr></thead><tbody>
@foreach($versions as $v)<tr><td>R{{$v->revision_no}}</td><td>{{$v->draft_iteration}}</td><td>{{\App\Support\QdmsUi::status($v->status)}}</td><td>{{$v->created_at}}</td><td><div class="d-flex gap-2 flex-wrap"><a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="{{route('qdms.documents.archived.print',[$system,$document->id,$v->id])}}">Görüntüle</a><a class="btn btn-sm btn-outline-primary" href="{{route('qdms.documents.archived.pdf',[$system,$document->id,$v->id])}}">PDF</a></div></td></tr>@endforeach
</tbody></table></div></div>
<div class="card"><div class="card-header">İşlem Geçmişi</div><div class="table-responsive"><table class="table table-sm table-bordered mb-0"><thead><tr><th>Tarih</th><th>İşlem</th><th>Kullanıcı ID</th></tr></thead><tbody>
@forelse($audit as $entry)<tr><td>{{$entry->occurred_at}}</td><td>{{\App\Support\QdmsUi::action($entry->action)}}</td><td>{{$entry->actor_user_id}}</td></tr>@empty<tr><td colspan="3">İşlem kaydı yok.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
