@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div><h4 class="mb-1">Liste ve Planlar</h4><div class="text-muted small">Günlük kayıtları bu ekrandan yönetin. Kontrollü dokümanlarınızı Dokümanlar bölümünden izleyin.</div></div>
  <div class="d-flex gap-2 flex-wrap"><a href="{{route('qdms.registers.quick.create',[$system,'type'=>'LS'])}}" class="btn btn-primary">+ Kolay Liste</a><a href="{{route('qdms.registers.quick.create',[$system,'type'=>'PL'])}}" class="btn btn-outline-primary">+ Kolay Plan</a><a href="{{route('qdms.documents.index',$system)}}" class="btn btn-outline-secondary">Dokümanlara dön</a></div>
</div>
@if(session('success'))<div class="alert alert-success">{{session('success')}}</div>@endif
@if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{$error}}</div>@endforeach</div>@endif
@if($canEdit)
<details class="card mb-3"><summary class="card-header fw-semibold" role="button">Gelişmiş oluşturma seçenekleri (isteğe bağlı)</summary><div class="card-body">
<form method="post" action="{{route('qdms.registers.store',$system)}}">@csrf
  <div class="row g-2">
    <div class="col-md-3"><label class="form-label">Tür</label><select name="type_code" class="form-select"><option value="LS">Liste</option><option value="PL">Plan / Takvim</option></select></div>
    <div class="col-md-5"><label class="form-label">Başlık</label><input class="form-control" name="title" value="{{old('title')}}" required maxlength="255" placeholder="Örn. Cihaz Bakım Planı"></div>
    <div class="col-md-4"><label class="form-label">Veri kaynağı</label><select name="source_key" class="form-select"><option value="manual">Kendi satırlarım</option><option value="qdms_documents">Yayınlı dokümanlardan otomatik liste</option></select></div>
  </div>
  <details class="mt-3 mb-2"><summary class="small text-primary" role="button">Sütunları özelleştir (isteğe bağlı)</summary>
    <div class="row g-2 mt-1"><div class="col-md-8"><label class="form-label small">Her satıra bir sütun adı yaz. Boş bırakırsan türün hazır sütunları gelir.</label>
      <textarea class="form-control" name="columns" rows="5" placeholder="Cihaz No&#10;Cihaz Adı&#10;Seri No&#10;Durum">{{old('columns')}}</textarea></div>
    <div class="col-md-4"><label class="form-label small">İsteğe bağlı iç kayıt kodu</label><input name="code" value="{{old('code')}}" class="form-control" maxlength="100" placeholder="Boşsa otomatik üretilir">
      <div class="form-text">Kontrollü doküman numarasını yayın taslağı oluştururken ayrıca belirlersin.</div></div></div>
  </details>
  <button class="btn btn-primary mt-2">Liste / Plan Oluştur</button>
</form></div></details>
@endif
<div class="card"><div class="card-header fw-semibold">Aktif Liste ve Planlar</div><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Başlık</th><th>Tür</th><th>Kaynak</th><th>Kontrollü Doküman</th><th>İşlem</th></tr></thead><tbody>
@forelse($registers as $r)
<tr><td><strong>{{$r->title}}</strong><div class="small text-muted">{{$r->code}}</div></td><td>{{$r->type_code==='PL'?'Plan':'Liste'}}</td><td>{{$r->source_key==='qdms_documents'?'Doküman sicili':'Manuel / Bağlanabilir'}}</td>
<td>@if($r->controlled_document_id)<a href="{{route('qdms.documents.show',[$system,$r->controlled_document_id])}}">Kontrollü belge #{{$r->controlled_document_id}}</a>@else<span class="text-muted">Henüz yayın taslağı yok</span>@endif</td>
<td><a class="btn btn-sm btn-outline-primary" href="{{route('qdms.registers.show',[$system,$r->id])}}">Düzenle / Kullan</a></td></tr>
@empty<tr><td colspan="5">Henüz liste veya plan oluşturulmadı.</td></tr>@endforelse
</tbody></table></div></div>
@if($archived->isNotEmpty())<details class="card mt-3"><summary class="card-header">Arşivlenen kayıtlar ({{$archived->count()}})</summary><div class="card-body">
@foreach($archived as $r)<div class="border-bottom py-2 d-flex align-items-center justify-content-between"><span>{{$r->title}}</span><form method="post" action="{{route('qdms.registers.restore',[$system,$r->id])}}">@csrf<button class="btn btn-sm btn-outline-success">Geri Yükle</button></form></div>@endforeach
</div></details>@endif
@endsection
