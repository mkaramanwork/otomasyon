<div class="row g-3 mb-3">
<div class="col-md-6"><label class="form-label">Matris / uygulama alanı</label><input class="form-control" name="matrix" required value="{{ old('matrix',$details['matrix']??'') }}"></div>
<div class="col-md-6"><label class="form-label">Ölçüm aralığı ve birimi</label><input class="form-control" name="range" value="{{ old('range',$details['range']??'') }}"></div>
<div class="col-12"><label class="form-label">Kapsam / teknik açıklama</label><textarea class="form-control" name="notes" rows="3">{{ old('notes',$details['notes']??'') }}</textarea></div>
</div>
<div class="row g-3 mb-3">
@foreach(['parameter'=>'Parametreler','equipment'=>'Cihazlar','reference_material'=>'Referans malzemeler','reference'=>'Standart ve rehberler'] as $type=>$label)
<div class="col-md-6"><div class="card h-100"><div class="card-header">{{ $label }}</div><div class="card-body" style="max-height:240px;overflow:auto">
<input type="search" class="form-control form-control-sm mb-2" placeholder="Ara" oninput="this.parentElement.querySelectorAll('.vms-choice').forEach(x=>x.style.setProperty('display',x.textContent.toLocaleLowerCase('tr').includes(this.value.toLocaleLowerCase('tr'))?'block':'none','important'))" >
@forelse($definitions->get($type,collect()) as $item)
<label class="vms-choice d-block mb-2"><input class="form-check-input me-2" type="checkbox" name="{{ $type }}_ids[]" value="{{ $item->id }}" @checked(in_array($item->id,old($type.'_ids',$details[$type.'_ids']??[])))>{{ $item->code }} · {{ $item->name }}</label>
@empty <span class="text-secondary">Aktif tanımlama bulunamadı.</span> @endforelse
</div></div></div>
@endforeach
<div class="col-md-6"><div class="card h-100"><div class="card-header">Çalışmaya bağlı kişiler</div><div class="card-body" style="max-height:240px;overflow:auto">@forelse($members as $member)<label class="d-block mb-2"><input class="form-check-input me-2" type="checkbox" name="member_ids[]" value="{{ $member->id }}" @checked(in_array($member->id,old('member_ids',$details['member_ids']??[])))>{{ $member->user->name }} <small class="text-secondary">{{ implode(', ',array_map(fn($r)=>config('vms.roles.'.$r,$r),$member->roles??[])) }}</small></label>@empty Aktif üye yok. @endforelse</div></div></div>
<div class="col-md-6"><div class="card h-100"><div class="card-header">Performans ve istatistik planı</div><div class="card-body">@foreach(config('vms_workspace.characteristics') as $key=>$label)<label class="d-block mb-1"><input class="form-check-input me-2" type="checkbox" name="characteristics[]" value="{{ $key }}" @checked(in_array($key,old('characteristics',$details['characteristics']??[])))>{{ $label }}</label>@endforeach</div></div></div>
</div>
