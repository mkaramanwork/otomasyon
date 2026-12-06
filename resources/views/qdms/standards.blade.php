@extends('qdms._top')
@section('qdms_content')
<div class="row g-3"><div class="col-lg-5"><div class="card"><div class="card-header">Standart Tanımla</div><div class="card-body"><form method="post" action="{{route('qdms.standards.store')}}">@csrf
<label class="form-label">Standart kodu</label><input name="code" required class="form-control mb-2" placeholder="ISO 9001">
<label class="form-label">Baskı / Yıl</label><input name="edition" required class="form-control mb-2" placeholder="Doğrulanmış baskı yılı">
<label class="form-label">Adı</label><input name="name" required class="form-control mb-2">
<label class="form-label">Yayıncı</label><input name="publisher" class="form-control mb-3" placeholder="ISO / IEC / TSE"><button class="btn btn-primary">Ekle</button></form></div></div></div>
<div class="col-lg-7"><div class="card"><div class="card-header">Tanımlı Standartlar</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Kod</th><th>Baskı</th><th>Ad</th></tr></thead><tbody>@forelse($standards as $s)<tr><td>{{$s->code}}</td><td>{{$s->edition}}</td><td>{{$s->name}}</td></tr>@empty<tr><td colspan="3">Henüz standart yok</td></tr>@endforelse</tbody></table></div></div></div></div>
<div class="alert alert-info mt-3">Baskı yılını ve standardın uygulanabilirliğini doğrulayarak girin. Standart maddeleri ayrı aşamada tanımlanacak.</div>
@endsection
