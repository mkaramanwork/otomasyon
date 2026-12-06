@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between align-items-center mb-3"><h5 class="m-0">{{ $system->name }} / Doküman Türleri</h5><a class="btn btn-outline-secondary" href="{{route('qdms.systems.show',$system)}}">KYS Paneli</a></div>
@if($canManage)
<div class="card border-primary mb-3"><div class="card-body d-flex justify-content-between gap-3 align-items-center flex-wrap">
 <div><strong>Başlangıç şablon seti</strong><p class="text-muted small mb-0">PR, TL, FR, LS, PL, KEK ve LEK türlerinin eksik olanlarını oluşturur; mevcut şablonları değiştirmez.</p></div>
 <form method="post" action="{{route('qdms.presets.install',$system)}}" onsubmit="return confirm('Eksik tür ve başlangıç şablonları eklensin mi?')">@csrf<input type="hidden" name="confirmed" value="1"><button class="btn btn-outline-primary">Eksik şablonları kur</button></form>
</div></div>
@endif
<div class="row g-3">
@if($canEdit)<div class="col-lg-4"><div class="card"><div class="card-header">Yeni Tür</div><div class="card-body"><form method="post" action="{{route('qdms.types.store',$system)}}">@csrf
<label class="form-label">Tür kodu</label><input name="code" class="form-control mb-2" placeholder="PR" required maxlength="30">
<label class="form-label">Tür adı</label><input name="name" class="form-control mb-2" placeholder="Prosedür" required maxlength="255">
<label class="form-label">Numara ön eki</label><input name="number_prefix" class="form-control mb-3" placeholder="PR" maxlength="30"><button class="btn btn-primary">Ekle</button></form></div></div></div>@endif
<div class="col-lg-8"><div class="table-responsive"><table class="table table-bordered align-middle"><thead><tr><th>Kod</th><th>Tür</th><th>Ön ek</th><th>İşlem</th></tr></thead><tbody>
@forelse($types as $t)<tr><td>{{ $t->code }}</td><td>{{ $t->name }}</td><td>{{ $t->number_prefix }}</td><td>
@if($canManage)<form method="post" action="{{route('qdms.types.destroy',[$system,$t])}}" class="d-flex gap-2 align-items-center">@csrf @method('DELETE')
<input name="reason" class="form-control form-control-sm" placeholder="Arşiv gerekçesi" minlength="5" required maxlength="1000"><button class="btn btn-sm btn-outline-danger" onclick="return confirm('Tür arşivlensin mi?')">Arşivle</button></form>@endif
</td></tr>@empty<tr><td colspan="4">Doküman türü yok.</td></tr>@endforelse
</tbody></table></div></div></div>
@if($canManage && $archivedTypes->isNotEmpty())
<details class="card mt-3"><summary class="card-header">Arşivdeki türler ({{ $archivedTypes->count() }})</summary><div class="card-body">
@foreach($archivedTypes as $t)<div class="d-flex align-items-center justify-content-between border-bottom py-2"><span>{{ $t->code }} — {{ $t->name }}</span><form method="post" action="{{route('qdms.types.restore',[$system,$t->id])}}">@csrf<button class="btn btn-sm btn-outline-success">Geri yükle</button></form></div>@endforeach</div></details>
@endif
@endsection
