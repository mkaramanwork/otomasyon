@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between mb-3 align-items-center flex-wrap gap-2"><h5 class="m-0">{{ $system->name }} / Dokümanlar</h5><div class="d-flex gap-2"><a href="{{route('qdms.reports.document_register',$system)}}" class="btn btn-outline-success">Doküman listesi çıktısı</a><a href="{{route('qdms.reports.document_register',[$system,'format'=>'xlsx'])}}" class="btn btn-outline-success">Excel İndir</a><a href="{{route('qdms.registers.quick.create',[$system,'type'=>'LS'])}}" class="btn btn-outline-primary">+ Liste</a><a href="{{route('qdms.registers.quick.create',[$system,'type'=>'PL'])}}" class="btn btn-outline-primary">+ Plan</a><a href="{{ route('qdms.documents.create',$system) }}" class="btn btn-primary">+ Doküman Hazırla</a></div></div>
<div class="alert alert-light border small mb-3">Prosedür, talimat, form, liste ve planları <strong>Doküman Hazırla</strong> üzerinden oluşturun. Günlük liste/plan satırları için <a href="{{route('qdms.registers.index',$system)}}">Liste ve Plan Kayıtları</a> alanını kullanabilirsiniz. Onaylı sürüm değişiklikleri yeni revizyonla yayınlanır.</div>
<div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-2">
  <div class="small text-muted">Son kontrol: {{ $scanTimestamp }} · Her açılışta kaynak farkları karşılaştırılır; yetkili yöneticide bağlı listeler önce yenilenir.</div>
  <a href="{{ route('qdms.documents.index',[$system,'check_sources'=>1]) }}" class="btn btn-outline-primary btn-sm">&#8635; Değişimleri Kontrol Et</a>
</div>
@if(isset($syncSummary) && $syncSummary)
<div class="alert alert-light border small">
 Kaynak kontrolü: {{ $syncSummary['checked'] }} bağlı liste incelendi,
 {{ $syncSummary['updated'] }} güncellendi,
 {{ $syncSummary['unchanged'] }} değişmedi.
 @if(count($syncSummary['errors']))
  <div class="text-danger mt-1">Kaynak yenileme hatası ({{ count($syncSummary['errors']) }}):
  @foreach($syncSummary['errors'] as $error)<div>{{ $error }}</div>@endforeach
  </div>
 @endif
</div>
@else
<div class="alert alert-secondary small">Kaynakların otomatik yazma/yeni satır yenileme yetkisi yöneticiye aittir. Bu ekranda belge karşılaştırması salt okunur çalışır.</div>
@endif
<div class="alert alert-light border small">Canlı formları <a href="{{route('qdms.documents.index',[$system,'section'=>'filled_forms'])}}">Canlı Dolu Formlar</a> alanından görüntüleyip oluşturabilirsiniz.</div>
<div class="table-responsive"><table class="table table-bordered table-hover align-middle"><thead><tr><th>Doküman No</th><th>Başlık</th><th>Tür</th><th>Revizyon</th><th>Durum</th><th>İşlem</th></tr></thead><tbody>
@forelse($documents as $doc)
@php $latest=$doc->latestVersion; @endphp
<tr><td>{{ $doc->doc_no }}</td><td>{{ $doc->title }}</td><td>{{ $doc->type?->name ?? '—' }}</td><td>{{ $latest ? 'R'.str_pad((string)$latest->revision_no,2,'0',STR_PAD_LEFT) : '—' }}</td><td>
  <span class="badge bg-secondary">{{ \App\Support\QdmsUi::status($doc->status) }}</span>
  @php $scan=$sourceStatuses[$doc->id] ?? ['state'=>'unlinked']; @endphp
  @if($scan['state']==='changed')
    <span class="badge bg-warning text-dark ms-1">Değişim var · Kontrol et</span>
  @elseif($scan['state']==='error')
    <span class="badge bg-danger ms-1">Kaynak kontrol hatası</span>
  @elseif($scan['state']==='ok')
    <span class="badge bg-success ms-1">Canlı kaynak güncel</span>
  @elseif(in_array(strtoupper((string)($doc->type?->code ?? '')),['LS','PL'],true))
    <span class="badge bg-light text-dark border ms-1">Bağlı kaynak tespit edilmedi</span>
  @endif
</td>
<td><div class="d-flex gap-2 flex-wrap"><a href="{{ route('qdms.documents.show',[$system,$doc]) }}" class="btn btn-sm btn-outline-primary">Aç</a><a href="{{route('qdms.control.document',[$system,$doc])}}" class="btn btn-sm btn-outline-secondary">Kontrol</a>
@if(in_array(($sourceStatuses[$doc->id]['state']??''),['changed','error'],true))
<a href="{{route('qdms.documents.show',[$system,$doc])}}" class="btn btn-sm btn-outline-warning">Farkları incele</a>
@endif
</div></td></tr>
@empty<tr><td colspan="6" class="text-center text-muted">Henüz doküman yok.</td></tr>@endforelse</tbody></table></div>
@if($canManage && $archivedDocuments->isNotEmpty())<details class="card mt-3"><summary class="card-header">Arşivdeki dokümanlar ({{ $archivedDocuments->count() }})</summary><div class="card-body">
@foreach($archivedDocuments as $doc)
<div class="d-flex gap-2 align-items-center justify-content-between border-bottom py-2"><span><a href="{{route('qdms.documents.archived',[$system,$doc->id])}}">{{ $doc->doc_no }} — {{ $doc->title }}</a></span><form method="post" action="{{route('qdms.documents.restore',[$system,$doc->id])}}">@csrf<input type="hidden" name="confirmed" value="1"><button class="btn btn-sm btn-outline-success" onclick="return confirm('Arşivden geri yüklensin mi? Dağıtım yeniden açılmaz.')">Geri Yükle</button></form></div>
@endforeach</div></details>@endif
@endsection
