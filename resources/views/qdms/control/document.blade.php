@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between flex-wrap align-items-center gap-2 mb-3"><h5 class="m-0">{{$document->doc_no}} / Dağıtım ve Gözden Geçirme</h5><div class="d-flex gap-2"><a href="{{route('qdms.documents.show',[$system,$document])}}" class="btn btn-outline-primary">Dokümanı Aç</a><a href="{{route('qdms.control.index',$system)}}" class="btn btn-outline-secondary">Kontrol Merkezi</a></div></div>
<div class="card mb-3"><div class="card-body"><strong>{{$document->title}}</strong><div class="text-muted">Durum: {{\App\Support\QdmsUi::status($document->status)}} @if($currentPublished) · Güncel yayın: R{{str_pad($currentPublished->revision_no,2,'0',STR_PAD_LEFT)}} (Sürüm #{{$currentPublished->id}})@endif</div></div></div>
<div class="row g-3"><div class="col-lg-6"><div class="card h-100"><div class="card-header">Kontrollü Dağıtım</div><div class="card-body">
@if($manager && $currentPublished && $document->status==='published')
<form method="post" action="{{route('qdms.control.distribute',[$system,$document])}}" class="mb-3">@csrf
<label class="form-label">KYS Kullanıcısı</label><select class="form-select mb-2" name="recipient_user_id"><option value="">Harici / basılı dağıtım</option>@foreach($members as $u)<option value="{{$u->id}}">{{$u->name}}</option>@endforeach</select>
<label class="form-label">Alıcı Adı (harici ise)</label><input name="recipient_label" class="form-control mb-2" maxlength="180">
<label class="form-label">Kullanım Noktası</label><input name="point_of_use" class="form-control mb-2" required maxlength="180" placeholder="Laboratuvar / Cihaz Bölümü">
<label class="form-label">Dağıtım Şekli</label><select class="form-select mb-2" name="channel"><option value="digital">Dijital</option><option value="printed">Basılı</option></select>
<label class="form-label">Not</label><input name="notes" class="form-control mb-2" maxlength="2000"><button class="btn btn-primary">Dağıtım Kaydet</button></form>
@endif
<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Alıcı / Konum</th><th>Durum</th><th>İşlem</th></tr></thead><tbody>
@forelse($distributions as $d)<tr><td>{{$d->recipient_label?:'Kullanıcı #'.$d->recipient_user_id}}<div class="small text-muted">{{$d->point_of_use}} · #{{$d->version_id}} · {{$d->channel==='digital'?'Dijital':($d->channel==='printed'?'Basılı':$d->channel)}}</div></td><td>{{\App\Support\QdmsUi::status($d->status)}}<div class="small text-muted">{{$d->acknowledged_at?'Teyit: '.$d->acknowledged_at:''}}</div></td><td>
@if($d->status==='active' && !$d->acknowledged_at && (int)$d->recipient_user_id===(int)auth()->id())<form method="post" action="{{route('qdms.control.acknowledge',[$system,$document,$d->id])}}">@csrf<button class="btn btn-sm btn-outline-success">Teslim Aldım</button></form>@endif
@if($manager && $d->status==='active')<form method="post" action="{{route('qdms.control.withdraw',[$system,$document,$d->id])}}" class="mt-1">@csrf<input class="form-control form-control-sm mb-1" name="reason" placeholder="Geri çekme gerekçesi" required minlength="5"><button class="btn btn-sm btn-outline-danger">Geri Çek</button></form>@endif
</td></tr>@empty<tr><td colspan="3">Dağıtım yapılmamış.</td></tr>@endforelse</tbody></table></div>
</div></div></div>
<div class="col-lg-6"><div class="card h-100"><div class="card-header">Periyodik Gözden Geçirme</div><div class="card-body">
@if($manager && $currentPublished)<form class="mb-3" method="post" action="{{route('qdms.control.review.schedule',[$system,$document])}}">@csrf
<label class="form-label">Gözden Geçirme Tarihi</label><input type="date" name="due_date" class="form-control mb-2" required>
<label class="form-label">Sorumlu</label><select name="assigned_user_id" class="form-select mb-2"><option value="">KYS Yöneticisi</option>@foreach($members as $u)<option value="{{$u->id}}">{{$u->name}}</option>@endforeach</select><button class="btn btn-primary">Planla</button></form>@endif
@forelse($reviews as $r)
<div class="border rounded p-2 mb-2"><strong>Hedef: {{$r->due_date}}</strong> · {{\App\Support\QdmsUi::status($r->status)}}<div class="small text-muted">Sürüm #{{$r->version_id}} @if($r->decision) · {{\App\Support\QdmsUi::decision($r->decision)}} @endif</div>
@if($r->notes)<p class="small mt-2 mb-1">{{$r->notes}}</p>@endif
@if($r->status==='pending' && ($manager || (int)$r->assigned_user_id === (int)auth()->id()))
<form method="post" action="{{route('qdms.control.review.complete',[$system,$document,$r->id])}}" class="mt-2">@csrf
<select name="decision" class="form-select form-select-sm mb-1" required><option value="no_change">Değişiklik yok</option><option value="revision_required">Revizyon gerekli</option><option value="withdraw_required">Yürürlükten kaldırma gerekli</option></select>
<textarea name="notes" class="form-control form-control-sm mb-1" rows="2" required minlength="5" placeholder="İnceleme sonucu"></textarea><button class="btn btn-sm btn-outline-primary">Sonucu Kaydet</button></form>@endif</div>
@empty<div class="text-muted">Gözden geçirme planı yok.</div>@endforelse
</div></div></div></div>
@if($manager)<div class="card mt-3"><div class="card-body"><div class="d-flex justify-content-between align-items-center flex-wrap gap-2"><div><strong>Doküman Arşivleme</strong><div class="small text-muted">Onay geçmişi ve revizyonlar korunur.</div></div>
<form method="post" action="{{route('qdms.documents.destroy',[$system,$document])}}" class="d-flex gap-2 flex-wrap">@csrf @method('DELETE')<input name="reason" class="form-control" minlength="5" required maxlength="1000" placeholder="Arşivleme gerekçesi"><button class="btn btn-outline-danger" onclick="return confirm('Doküman arşivlenecek ve aktif dağıtımlar geri çekilecek. Devam edilsin mi?')">Arşivle</button></form></div></div></div>@endif
@endsection
