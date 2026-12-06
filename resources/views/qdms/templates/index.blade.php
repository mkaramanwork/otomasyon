@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap"><h5 class="mb-0">{{ $system->name }} / Şablonlar</h5>@if($canEdit)<a class="btn btn-primary" href="{{ route('qdms.templates.create',$system) }}">+ Yeni Şablon</a>@endif</div>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
<div class="alert alert-light border small">Şablonlar arşivlenebilir veya geri yüklenebilir.</div>
<div class="table-responsive"><table class="table table-bordered align-middle"><thead><tr><th>Kod</th><th>Şablon adı</th><th>Tür</th><th>Sürüm</th><th>Durum</th><th>İşlem</th></tr></thead><tbody>
@forelse($templates as $t)
<tr><td>{{ $t->code }}</td><td>{{ $t->name }}</td><td>{{ $t->type?->name }}</td><td>{{ $t->current_version }}</td><td>{{ $t->status }}</td><td>
<div class="d-flex gap-2 flex-wrap">@if($canEdit)<a class="btn btn-sm btn-outline-primary" href="{{ route('qdms.templates.edit',[$system,$t]) }}">Düzenle / Önizle</a>@endif
@if($canManage)<form method="post" action="{{ route('qdms.templates.destroy',[$system,$t]) }}" onsubmit="return confirm('Şablon arşive alınacak. Mevcut doküman sürümleri korunacak. Devam edilsin mi?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Arşivle</button></form>@endif</div>
</td></tr>
@empty<tr><td colspan="6" class="text-muted">Aktif şablon bulunmuyor.</td></tr>@endforelse
</tbody></table></div>
@if($canManage && $archivedTemplates->isNotEmpty())
<details class="card mt-3"><summary class="card-header" role="button">Arşivlenen şablonlar ({{ $archivedTemplates->count() }})</summary><div class="card-body">
@foreach($archivedTemplates as $t)<div class="d-flex justify-content-between align-items-center border-bottom py-2 gap-2"><span>{{ $t->code }} — {{ $t->name }}</span>
<form method="post" action="{{ route('qdms.templates.restore',[$system,$t->id]) }}">@csrf<button class="btn btn-sm btn-outline-success">Geri Yükle</button></form></div>@endforeach
</div></details>@endif
@endsection
