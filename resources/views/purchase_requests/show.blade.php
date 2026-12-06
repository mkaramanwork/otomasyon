@extends('layouts.admin')
@section('content')
@php
 $names=['pending_control'=>'Kontrol Bekliyor','pending_lab'=>'Laboratuvar Onayı Bekliyor','pending_gm'=>'Genel Müdür Onayı Bekliyor','approved'=>'Onaylandı','procurement'=>'Satın Alma İşleminde','ordered'=>'Sipariş Verildi','inspection'=>'Mal Kabul Kontrolünde','accepted'=>'Kabul Edildi','draft'=>'Düzeltme Taslağı','rejected'=>'Reddedildi'];
 $allowed=['pending_control'=>['review'=>'Kontrolü Tamamla','reject'=>'Düzeltmeye Gönder'],'pending_lab'=>['lab'=>'Laboratuvar Onayla','reject'=>'Düzeltmeye Gönder'],'pending_gm'=>['gm'=>'Genel Müdür Onayla','reject'=>'Düzeltmeye Gönder'],'approved'=>['procurement'=>'Satın Almaya Al'],'procurement'=>['order'=>'Siparişi Ver'],'ordered'=>['control'=>'Mal Kabul Kontrolüne Al'],'inspection'=>['acceptance'=>'Kabul Et','reject'=>'Reddet'],'draft'=>['submit'=>'Yeniden Onaya Gönder']];
 $roles=['review'=>['controller','review'],'lab'=>['approver','lab'],'gm'=>['gm_approver','gm'],'procurement'=>['buyer','procurement'],'order'=>['buyer','procurement'],'control'=>['receiver','receiving'],'acceptance'=>['receiver','receiving'],'reject'=>match($request->status){'pending_control'=>['controller','review'],'pending_lab'=>['approver','lab'],'pending_gm'=>['gm_approver','gm'],default=>['receiver','receiving']}];
@endphp
<div class="container"><h3>Satın Alma Talebi {{ $request->request_code }}</h3>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<p><strong>Teklif referansı:</strong> {{ $request->offer_reference ?: '—' }} · <strong>Yetki ayar revizyonu:</strong> R{{ $request->purchase_settings_revision??'—' }} · <strong>Atama revizyonu:</strong> {{ $request->assignment_revision??1 }}</p>
<h5>Sorumlular</h5><div class="row mb-3">@foreach(['requester'=>'Talep Eden','controller'=>'Kontrol Eden','approver'=>'Onaylayan (Laboratuvar Müdürü)','gm_approver'=>'Genel Müdür (İsteğe Bağlı)','buyer'=>'Satın Alma','receiver'=>'Mal Kabul'] as $role=>$label)<div class="col-md-4 mb-1"><b>{{ $label }}:</b> {{ $assignedNames[$role]??'Atanmadı' }}</div>@endforeach</div>
@if($waitingLabel)<div class="alert alert-info"><strong>Şu anda işlem beklenen:</strong> {{ $waitingLabel }} — {{ $waitingName }}.<br><small>İşlemi yapacak kişi kendi hesabıyla Satın Alma Talepleri &gt; Benim İşlemimi Bekleyenler &gt; bu talep &gt; Kontrol / Onay butonuna girer.</small></div>
@else<div class="alert alert-secondary">Bu talepte şu an bekleyen bir onay aşaması bulunmuyor.</div>@endif
<p><strong>Durum:</strong> {{ $names[$request->status]??$request->status }} · <strong>GM onayı:</strong> {{ $request->gm_approval_required?'Gerekli':'Talep edilmedi' }}</p>
<table class="table table-bordered"><thead><tr><th>Malzeme</th><th>Miktar</th><th>Tedarikçi</th><th>QDMS Teknik Şartname (Sabit Sürüm)</th></tr></thead><tbody>
@foreach($request->items as $item)<tr><td>{{ $item->inventory->product_name??'Silinmiş malzeme' }}</td><td>{{ $item->quantity }} {{ $item->unit }}</td><td>{{ $item->supplier->name??'-' }}</td><td>{{ $item->qdms_spec_label??'Bağlı şartname yok' }}
@if(isset($specLinks[$item->id]))<div class="mt-2"><a class="btn btn-sm btn-outline-primary" href="{{ $specLinks[$item->id] }}" target="_blank" rel="noopener noreferrer">QDMS PDF'yi Yeni Sekmede Aç ↗</a></div>@elseif($item->qdms_document_version_id)<div class="small text-muted mt-1">Bu sürüme erişim yok veya belge doğrulanamadı.</div>@endif</td></tr>@endforeach
</tbody></table>
<div class="alert alert-light border"><strong>Satın alma form şablonu:</strong> {{ $formDocumentLabel ?: 'Henüz QDMS formu bağlanmamış' }}
@if(!$formDocumentLabel && \App\Support\MkwepPurchaseAccess::manager())<a href="{{ route('purchase-form-settings.index') }}">QDMS formunu tanımla</a>@endif
</div>
<div class="d-flex flex-wrap gap-2 mb-3">
@if($request->approved_at)<a target="_blank" class="btn btn-outline-dark" href="{{ route('purchase-requests.form',$request->id) }}">QDMS Tanımlı Form / Yazdır</a>@endif
@if(in_array($request->status,['draft','pending_control']) && ((int)$request->requested_by===(int)auth()->id() || \App\Support\MkwepPurchaseAccess::manager()))<a class="btn btn-warning" href="{{ route('purchase-requests.edit',$request->id) }}">Talebi Düzenle</a>
<form method="POST" action="{{ route('purchase-requests.destroy',$request->id) }}" class="d-inline-flex align-items-center gap-2">@csrf @method('DELETE')
<input name="reason" class="form-control form-control-sm" required minlength="5" maxlength="1000" placeholder="Silme gerekçesi (zorunlu)">
<button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Talep arşivlensin mi? Geri alınması yönetici işlemi gerektirir.')">Talebi Sil / Arşivle</button></form>@endif
</div>
@foreach($allowed[$request->status]??[] as $step=>$label)
 @php $can=$step==='submit'?((int)$request->requested_by===(int)auth()->id()):\App\Support\MkwepPurchaseAccess::mayAct($request,$roles[$step][0],$roles[$step][1]); @endphp
 @if($can)<form class="mb-2" method="POST" action="{{ route('purchase-requests.approve',[$request->id,$step]) }}">@csrf
 @if($step==='reject')<input class="form-control mb-1" name="note" required minlength="5" maxlength="1000" placeholder="Ret/düzeltme gerekçesi">@else<input class="form-control mb-1" name="note" maxlength="1000" placeholder="İşlem notu (isteğe bağlı)">@endif
 <button class="btn {{ $step==='reject'?'btn-outline-danger':'btn-primary' }}" onclick="return confirm('İşlem kaydedilsin mi?')">{{ $label }}</button></form>@endif
@endforeach
@if(\App\Support\MkwepPurchaseAccess::manager() && !in_array($request->status,['accepted','rejected']))
<details class="border rounded p-3 mb-3" {{ $errors->any() ? 'open' : '' }}>
<summary style="cursor:pointer"><strong>Görevli Değiştir (Revizyonlu)</strong> <span class="text-muted small">— yalnızca yetkili kullanıcı seçilebilir</span></summary>
@if($errors->any())<div class="alert alert-warning mt-3"><strong>Görev değişikliği tamamlanamadı:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul><a href="{{ route('purchase-settings.index') }}" class="alert-link">Satın Alma Yetki Ayarlarına Git</a></div>@endif
<form method="POST" action="{{ route('purchase-requests.reassign',$request->id) }}" class="row g-3 mt-2" id="mkwep-reassign-form">@csrf
<div class="col-lg-3"><label for="pr-role" class="form-label">Değişecek görev</label><select id="pr-role" class="form-select form-control" name="role" required>
<option value="controller" {{ old('role')==='controller'?'selected':'' }}>Kontrol Eden</option>
<option value="approver" {{ old('role')==='approver'?'selected':'' }}>Onaylayan (Laboratuvar Müdürü)</option>
@if($request->gm_approval_required)<option value="gm_approver" {{ old('role')==='gm_approver'?'selected':'' }}>Genel Müdür (Ek Onay)</option>@endif
<option value="buyer" {{ old('role')==='buyer'?'selected':'' }}>Satın Alma</option><option value="receiver" {{ old('role')==='receiver'?'selected':'' }}>Mal Kabul</option></select></div>
<div class="col-lg-3"><label for="pr-user" class="form-label">Yeni sorumlu</label><select id="pr-user" name="user_id" class="form-select form-control" required><option value="">Önce görev seçin</option>
@foreach($purchaseUsers as $u)<option value="{{ $u->id }}" data-permissions="{{ implode(',', $purchaseUserPermissions[$u->id]??[]) }}" {{ (string)old('user_id')===(string)$u->id?'selected':'' }}>{{ $u->name }}</option>@endforeach</select><small id="pr-user-info" class="text-muted">Seçilen görev için yetkili kullanıcılar gösterilir.</small></div>
<div class="col-lg-4"><label for="pr-reason" class="form-label">Değişiklik gerekçesi</label><input id="pr-reason" name="reason" value="{{ old('reason') }}" minlength="5" maxlength="1000" class="form-control" placeholder="En az 5 karakter" required></div>
<div class="col-lg-2 d-flex align-items-end"><button class="btn btn-outline-primary w-100" onclick="return confirm('Yeni atama revizyonu oluşturulsun mu?')">Görevliyi Değiştir</button></div>
</form></details>
<script>
(function(){
 const role=document.getElementById('pr-role'),user=document.getElementById('pr-user'),info=document.getElementById('pr-user-info');
 if(!role||!user)return;
 const permissions={controller:'review',approver:'lab',gm_approver:'gm',buyer:'procurement',receiver:'receiving'};
 function refresh(){let visible=0;for(const option of user.options){if(!option.value)continue;
  const enabled=(option.dataset.permissions||'').split(',').includes(permissions[role.value]);
  option.hidden=!enabled;option.disabled=!enabled;if(enabled)visible++;
 }
 if(user.selectedOptions.length && user.selectedOptions[0].disabled)user.value='';
 info.textContent=visible?visible+' yetkili kullanıcı listelendi.':'Bu görev için yetkili kullanıcı yok. Satın Alma Yetki Ayarlarından yetki verin.';
 }
 role.addEventListener('change',refresh);refresh();
})();
</script>
@endif
<h5 class="mt-4">İşlem Geçmişi</h5><table class="table table-sm"><thead><tr><th>Tarih</th><th>Kişi</th><th>İşlem</th><th>Açıklama</th></tr></thead><tbody>
@foreach($events as $e)<tr><td>{{ $e->occurred_at }}</td><td>{{ $e->actor_name??'Kayıtlı kullanıcı' }}</td><td>{{ $e->action }}</td><td>{{ $e->note }}</td></tr>@endforeach
</tbody></table><a class="btn btn-secondary" href="{{ route('purchase-requests.index') }}">Listeye Dön</a></div>
@endsection
