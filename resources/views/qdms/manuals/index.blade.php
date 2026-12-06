@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between mb-3 align-items-center"><h5 class="m-0">{{ $system->name }} / El Kitapları</h5><a href="{{route('qdms.systems.show',$system)}}" class="btn btn-outline-secondary">KYS Paneli</a></div>
<div class="mb-3"><a class="btn btn-primary" href="{{route('qdms.manuals.outline.create',$system)}}">+ Madde Tasarımcısıyla El Kitabı Hazırla</a><div class="small text-muted mt-2">Standart maddelerini ve başlıkları kendiniz girin. Yayınlı prosedürü sağ panelde açıp metnini seçerek kullanabilirsiniz.</div></div>
<div class="row g-3">@if($canEdit)<div class="col-lg-5"><details class="card"><summary class="card-header text-secondary" role="button">Eski kaynak derleme ekranı (önceki tanımlar için)</summary><div class="card-body">
<form method="post" action="{{route('qdms.manuals.store',$system)}}">@csrf
<label class="form-label">El kitabı türü</label><select name="manual_type" class="form-select mb-2"><option value="quality">Kalite El Kitabı (KEK)</option><option value="laboratory">Laboratuvar El Kitabı (LEK)</option><option value="environment">Çevre El Kitabı</option><option value="ohs">İSG El Kitabı</option></select>
<label class="form-label">Adı</label><input name="name" class="form-control mb-2" required maxlength="255" placeholder="Laboratuvar El Kitabı">
<label class="form-label">Doküman No</label><input name="doc_no" class="form-control mb-2" required maxlength="100" placeholder="LEK-001">
<label class="form-label">Giriş metni</label><textarea name="intro" class="form-control mb-2" rows="3" maxlength="4000"></textarea>
<label class="form-label">Yayınlı kaynak dokümanlar ve madde eşleştirmesi</label><div class="form-text mb-2">Seçilen kaynaklar madde numarasına göre sıralanır. Her kaynak ilgili maddede, alt başlıklarıyla birlikte derlenir. 8.3 veya 8.3.2 gibi sayısal kod gir.</div><div class="border p-2 mb-3" style="max-height:260px;overflow-y:auto">
@forelse($sources as $source)
<label class="d-block mb-1"><input type="checkbox" name="sources[]" value="{{$source->id}}"> <strong>{{$source->doc_no}}</strong> — {{$source->title}}<input class="form-control form-control-sm mt-1 mb-2" name="clauses[{{$source->id}}]" maxlength="40" placeholder="Madde no: 8.3.2 (sıralama ve bölüm numarası için)"></label>
@empty<div class="text-muted">Yayınlı kaynak doküman yok.</div>@endforelse</div>
<button class="btn btn-outline-primary" @if($sources->isEmpty()) disabled @endif>Eski Yöntemle Derle</button></form>
</div></details></div>@endif
<div class="col-lg-7"><div class="card"><div class="card-header">Kayıtlı El Kitapları</div><div class="card-body">
@forelse($manuals as $m)
@php
$map=json_decode($m->source_version_map??'{}',true)?:[];
$stale=false;
foreach($map as $docId=>$pin){if(($published[(int)$docId]??null)!==($pin['version_id']??null)){$stale=true;break;}}
@endphp
<div class="border-bottom pb-3 mb-3"><div class="d-flex justify-content-between gap-2 flex-wrap"><div><strong>{{$m->name}}</strong> <span class="badge bg-secondary">{{\App\Support\QdmsUi::status($m->manual_type)}}</span>
@if($stale)<span class="badge bg-warning text-dark">Kaynak güncellendi</span>@endif
@if($m->status==='archived')<span class="badge bg-dark">Arşivde</span>@endif</div>
<div class="d-flex gap-2 flex-wrap">
@if(is_array((json_decode($m->build_schema??'{}',true)??[])['outline']??null))<a class="btn btn-sm btn-primary" href="{{route('qdms.manuals.outline.edit',[$system,$m->id])}}">Madde ağacını düzenle</a>@endif
@if($m->document_id)<a href="{{route('qdms.documents.show',[$system,$m->document_id])}}" class="btn btn-sm btn-outline-primary">Dokümanı aç</a>@endif
@if($canEdit && $m->status!=='archived' && !is_array((json_decode($m->build_schema??'{}',true)??[])['outline']??null))<form method="post" action="{{route('qdms.manuals.rebuild',[$system,$m->id])}}">@csrf<button class="btn btn-sm btn-outline-success">Yeniden Derle</button></form>@endif
</div></div><div class="small text-muted">Kaynak sürüm sayısı: {{count($map)}} · Son güncelleme: {{$m->updated_at}}</div>
@if($canEdit && $m->status!=='archived' && !is_array((json_decode($m->build_schema??'{}',true)??[])['outline']??null))
@php $cfg=json_decode($m->build_schema??'{}',true)?:[]; $selected=array_map('intval',$cfg['source_document_ids']??[]); @endphp
<details class="mt-2"><summary class="text-primary" role="button">Kaynakları ve İçeriği Düzenle</summary>
<form method="post" action="{{route('qdms.manuals.configure',[$system,$m->id])}}" class="mt-2">@csrf @method('PUT')
<label class="form-label">El Kitabı Adı</label><input name="name" value="{{$m->name}}" class="form-control mb-2" required>
<label class="form-label">Giriş</label><textarea name="intro" class="form-control mb-2" rows="2">{{$cfg['intro']??''}}</textarea>
<div class="border p-2 mb-2" style="max-height:190px;overflow-y:auto">
@foreach($sources as $source)
<label class="d-block mb-2"><input type="checkbox" name="sources[]" value="{{$source->id}}" @checked(in_array((int)$source->id,$selected,true))> {{$source->doc_no}} — {{$source->title}}<input class="form-control form-control-sm mt-1" name="clauses[{{$source->id}}]" maxlength="40" value="{{$cfg['clause_map'][$source->id]??''}}" placeholder="Madde no: 8.3.2"></label>
@endforeach</div><button class="btn btn-sm btn-primary">Kaydet ve Yeniden Derle</button></form></details>@endif</div>
@empty<div class="text-muted">Henüz el kitabı yok.</div>@endforelse
</div></div></div></div>
@endsection
