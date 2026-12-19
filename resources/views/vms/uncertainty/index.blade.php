@extends('vms.workspace.shell')
@section('workspace')
@if($manage)
<div class="card mb-3"><div class="card-body"><h2 class="h6">Belirsizliği nasıl değerlendireceksiniz?</h2><div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-primary" href="{{ route('vms.profiles.create',['kind'=>'uncertainty','algorithm'=>'uncertainty_budget']) }}">Ölçüm kaynaklarını ayrı ayrı hesapla (GUM)</a><a class="btn btn-outline-primary" href="{{ route('vms.profiles.create',['kind'=>'uncertainty','algorithm'=>'nordtest']) }}">Laboratuvar performansını kullan (Nordtest)</a></div><small class="text-secondary">Seçim öneridir; ölçüm modeli ve verilerin uygunluğu teknik olarak değerlendirilmelidir.</small></div></div>
@endif
<div class="card"><div class="card-header d-flex flex-wrap gap-2 align-items-center"><h2 class="h5 mb-0">Ölçüm Belirsizliği Merkezi</h2><a class="btn btn-outline-primary btn-sm ms-auto" href="{{ route('vms.profiles.index',['kind'=>'uncertainty']) }}">Belirsizlik profilleri</a>
@if($manage)
<a class="btn btn-primary btn-sm" href="{{ route('vms.profiles.create',['kind'=>'uncertainty','algorithm'=>'uncertainty_budget']) }}">+ Yeni profil</a><a class="btn btn-outline-secondary btn-sm" href="{{ route('vms.studies.create') }}">+ Yeni çalışma</a>
@endif
</div><div class="card-body"><div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Çalışma</th><th>Bileşen</th><th>Durum</th><th></th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td>{{ $row['study']->title }} <small class="text-secondary">VMS-{{ sprintf('%06d',$row['study']->id) }}</small></td><td>{{ $row['component']['name']??'Tek bileşen' }}</td><td>{{ $row['study']->status==='draft'?'Taslak':$row['study']->status }}</td><td><a class="btn btn-outline-primary btn-sm" href="{{ route('vms.experiments.plan',['study'=>$row['study'],'performance'=>$row['key']]) }}">Belirsizlik çalışmasını aç</a></td></tr>
@empty
<tr><td colspan="4">Ölçüm belirsizliği seçili metot çalışması bulunmuyor.</td></tr>
@endforelse
</tbody></table></div></div></div>
@endsection
