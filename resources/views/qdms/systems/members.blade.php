@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between align-items-center mb-3">
  <h4>KYS Üye Yönetimi — {{ $system->name }}</h4>
  <a class="btn btn-outline-secondary" href="{{ route('qdms.systems.show',$system) }}">KYS'ye Dön</a>
</div>
<div class="alert alert-info small">MKWeP kullanıcıları isimleriyle seçilir. Mevcut MKWeP rolleri yalnızca görüntülenir, değiştirilmez. QDMS rolü ayrıca atanır. Dokümanda rol gösterimi isteğe bağlıdır; onay/yetkilendirme mekanizmasını değiştirmez.</div>
@if($canManage)
<div class="card mb-3">
 <div class="card-header fw-semibold">MKWeP Kullanıcıları — Listeden Seçerek Toplu Ekle</div>
 <div class="card-body">
  <p class="small text-muted">Mevcut users tablosundaki kullanıcılar 50'şer kişi listelenir. Sayfa değiştirildiğinde seçimler sıfırlanır; her sayfada seçip ekleyebilirsiniz. MKWeP rolleri değişmez. Mevcut KYS üyeleri yeniden atanmaz.</p>
  <form method="get" action="{{ route('qdms.members.index',$system) }}" class="row g-2 mb-3">
   <div class="col-sm-9"><input type="search" name="q" value="{{ request('q') }}" placeholder="İstersen isme göre filtrele (zorunlu değil)" class="form-control" aria-label="İsim filtresi"></div>
   <div class="col-sm-3 d-flex gap-2"><button type="submit" class="btn btn-outline-secondary flex-fill">Filtrele</button><a class="btn btn-outline-secondary" href="{{route('qdms.members.index',$system)}}">Tümü</a></div>
  </form>
  <form method="post" action="{{route('qdms.members.bulk_store',$system)}}" id="qdms-bulk-member-form">@csrf
   <div class="table-responsive"><table class="table table-hover table-sm align-middle">
    <thead><tr><th><input type="checkbox" id="qdms-select-all" aria-label="Bu sayfadaki eklenebilir kullanıcıları seç"></th><th>Ad Soyad</th><th>Mevcut MKWeP Rolleri</th><th>KYS Durumu</th></tr></thead>
    <tbody>
    @forelse($allUsers as $user)
     @php $already=in_array((int)$user->id,$memberUserIds,true); $owner=(int)$user->id===(int)$system->owner_user_id; @endphp
     <tr><td><input type="checkbox" class="qdms-user-check" name="user_ids[]" value="{{$user->id}}" @disabled($already || $owner) aria-label="{{ $user->name }} seç"></td>
     <td>{{ $user->name }}</td><td>{{ $user->getRoleNames()->implode(', ') ?: 'Tanımlı değil' }}</td>
     <td>@if($owner) <span class="badge bg-secondary">KYS sahibi</span> @elseif($already) <span class="badge bg-secondary">Zaten üye</span> @else <span class="text-success">Eklenebilir</span> @endif</td></tr>
    @empty<tr><td colspan="4">Kullanıcı bulunamadı.</td></tr>@endforelse
    </tbody>
   </table></div>
   <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"><span class="small text-muted">Toplam {{ $allUsers->total() }} kullanıcı · Sayfa {{ $allUsers->currentPage() }} / {{ $allUsers->lastPage() }}</span><strong id="qdms-selected-count">0 kişi seçildi</strong></div>
   <div class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label">Seçilenlerin KYS rolü</label><select name="role" class="form-select"><option value="viewer">Viewer</option><option value="editor">Editor</option><option value="manager">Manager</option></select></div>
    <div class="col-md-5"><label class="form-label d-block">Doküman rol görünümü</label><label><input type="checkbox" name="show_document_roles" value="1"> MKWeP rollerini doküman detayında göster</label></div>
    <div class="col-md-3"><button class="btn btn-primary w-100" type="submit" id="qdms-bulk-submit" disabled>Seçilenleri KYS'ye Ekle</button></div>
   </div>
  </form>
  <div class="mt-3">{{ $allUsers->links() }}</div>
 </div>
</div>
<script>
(function(){
 const all=document.getElementById('qdms-select-all');
 const boxes=Array.from(document.querySelectorAll('.qdms-user-check:not(:disabled)'));
 const count=document.getElementById('qdms-selected-count');
 const submit=document.getElementById('qdms-bulk-submit');
 function refresh(){ const n=boxes.filter(b=>b.checked).length;count.textContent=n+' kişi seçildi';submit.disabled=n===0;all.checked=boxes.length>0&&n===boxes.length;all.indeterminate=n>0&&n<boxes.length; }
 all.addEventListener('change',()=>{boxes.forEach(b=>b.checked=all.checked);refresh();});
 boxes.forEach(b=>b.addEventListener('change',refresh));refresh();
 document.getElementById('qdms-bulk-member-form').addEventListener('submit',e=>{if(!boxes.some(b=>b.checked)){e.preventDefault();}});
})();
</script>
@endif
<div class="card"><div class="card-header">KYS Üyeleri</div><div class="card-body table-responsive"><table class="table table-striped align-middle"><thead><tr><th>Kullanıcı</th><th>MKWeP Rolleri (salt okunur)</th><th>KYS Rolü</th><th>Dokümanda göster</th><th>İşlem</th></tr></thead><tbody>
@forelse($members as $m)
@php $opts=json_decode((string)$m->permissions,true) ?: []; $formId='qdms-member-'.$m->id; @endphp
<tr><td>{{ $m->name }}</td><td>{{ implode(', ', $roleNames[$m->user_id] ?? []) ?: 'Tanımlı değil' }}</td>
<td>@if($canManage && (int)$m->user_id !== (int)$system->owner_user_id)
<select form="{{ $formId }}" name="role" class="form-select form-select-sm">@foreach(['viewer','editor','manager'] as $r)<option value="{{ $r }}" @selected($m->role===$r)>{{ $r }}</option>@endforeach</select>
@else {{ $m->role }} @endif</td>
<td>@if($canManage && (int)$m->user_id !== (int)$system->owner_user_id)
<input form="{{ $formId }}" type="checkbox" name="show_document_roles" value="1" @checked(!empty($opts['show_document_roles'])) aria-label="Dokümanda göster">
@else {{ !empty($opts['show_document_roles']) ? 'Evet' : 'Hayır' }} @endif</td>
<td>@if($canManage && (int)$m->user_id !== (int)$system->owner_user_id)
<form id="{{ $formId }}" method="post" action="{{route('qdms.members.update',[$system,$m->id])}}" class="d-inline">@csrf @method('PUT')<button class="btn btn-outline-primary btn-sm">Kaydet</button></form>
<form method="post" action="{{route('qdms.members.destroy',[$system,$m->id])}}" class="d-inline" onsubmit="return confirm('KYS üyeliği kaldırılsın mı?')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm">Çıkar</button></form>
@else — @endif</td></tr>
@empty<tr><td colspan="5">Üye bulunamadı.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
