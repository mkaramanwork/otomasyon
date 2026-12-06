@extends('layouts.admin')
@section('content')
@php $perms=\App\Support\MkwepPurchaseAccess::PERMISSIONS; $roles=\App\Support\MkwepPurchaseAccess::ASSIGNMENTS; $assigned=$current?json_decode($current->assignments,true):[]; @endphp
<div class="container"><h3>Satın Alma Yetki ve Sorumlu Ayarları</h3>

@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<h5>Kullanıcı Satın Alma Yetkileri</h5><p class="text-muted small">Talep Oluştur izni birden fazla kullanıcıya verilebilir. Talep eden, kaydı açan oturum kullanıcısıdır; varsayılan talep eden seçilmez.</p><div class="table-responsive"><table class="table table-bordered"><thead><tr><th>Kullanıcı</th><th>Aktif Yetkiler</th><th>Yetki Seçimi</th><th>İşlem</th></tr></thead><tbody>
@foreach($users as $u)<tr><td>{{ $u->name }}<br><small>{{ $u->email }}</small></td><td>@php $saved=\App\Support\MkwepPurchaseAccess::permissions($u); @endphp @forelse($saved as $key)<span class="badge bg-success me-1">{{ $perms[$key]??$key }}</span>@empty<span class="text-muted">Yetki yok</span>@endforelse</td><td><form method="POST" action="{{ route('purchase-settings.permissions',$u->id) }}" id="pu-{{ $u->id }}">@csrf
@foreach($perms as $key=>$label)<label class="d-inline-block me-3"><input type="checkbox" name="purchase_permissions[]" value="{{ $key }}" @checked(in_array($key,$saved,true))> {{ $label }}</label>@endforeach</form></td>
<td><button class="btn btn-sm btn-primary" form="pu-{{ $u->id }}">Kaydet</button></td></tr>@endforeach</tbody></table></div>
<h5 class="mt-4">Varsayılan Sorumlular <small class="text-muted">R{{ $current->revision??'0' }}</small></h5>
<form method="POST" action="{{ route('purchase-settings.assignments') }}" class="card card-body">@csrf<div class="row">
@foreach($roles as $key=>$label)<div class="col-md-6 mb-3"><label class="form-label">{{ $label }}</label><select name="{{ $key }}" class="form-control"><option value="">Atanmadı</option>
@foreach($users as $u)<option value="{{ $u->id }}" @selected((int)($assigned[$key]??0)===(int)$u->id)>{{ $u->name }} ({{ $u->email }})</option>@endforeach</select></div>@endforeach
</div><label class="form-label">Revizyon Gerekçesi</label><input name="reason" maxlength="1000" class="form-control mb-3" placeholder="Değişiklik yapılıyorsa açıklama zorunlu"><button class="btn btn-primary">Sorumlu Ayarlarını Kaydet</button></form>
<h5 class="mt-4">Ayar Revizyon Geçmişi</h5><table class="table table-sm"><tr><th>Revizyon</th><th>Tarih</th><th>Gerekçe</th></tr>@foreach($history as $h)<tr><td>R{{ $h->revision }}</td><td>{{ $h->created_at }}</td><td>{{ $h->change_reason }}</td></tr>@endforeach</table>
</div>@endsection
