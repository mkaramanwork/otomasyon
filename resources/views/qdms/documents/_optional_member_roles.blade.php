{{-- Bilgilendirme amaçlıdır: doküman imza/onay alanlarını ve PDF çıktısını değiştirmez. --}}
@php
$visibleMembers = \App\Models\Qdms\Member::query()->where('system_id',$system->id)->get()
  ->filter(fn($m) => !empty(($m->permissions ?? [])['show_document_roles']));
$visibleUsers = \App\Models\User::query()->with('roles:id,name,guard_name')
  ->whereIn('id',$visibleMembers->pluck('user_id'))->get()->keyBy('id');
@endphp
@if($visibleMembers->isNotEmpty())
<details class="card mb-3 no-print"><summary class="card-header"><strong>KYS Üyeleri — MKWeP Rol Bilgileri (Bilgi Amaçlı)</strong></summary>
<div class="card-body table-responsive"><table class="table table-sm"><thead><tr><th>İsim</th><th>MKWeP Rolleri</th><th>KYS Rolü</th></tr></thead><tbody>
@foreach($visibleMembers as $member)
@php $u=$visibleUsers->get($member->user_id); @endphp
@if($u)<tr><td>{{ $u->name }}</td><td>{{ $u->getRoleNames()->implode(', ') ?: 'Tanımlı değil' }}</td><td>{{ $member->role }}</td></tr>@endif
@endforeach
</tbody></table><div class="text-muted small">Bu tablo yetki veya resmî onay kanıtı değildir. Roller güncel MKWeP rolleridir.</div></div></details>
@endif
