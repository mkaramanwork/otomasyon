<div class="row g-3 mt-1">
@foreach(['parameter'=>'Parametreler','equipment'=>'Cihazlar','reference_material'=>'Referans malzemeler','reference'=>'Standartlar','members'=>'Bağlı kişiler'] as $key=>$label)
<div class="col-md-6"><div class="card h-100"><div class="card-header">{{ $label }}</div><div class="card-body">@forelse($details['snapshots'][$key]??[] as $row)<div class="border-bottom py-1">{{ $row['code']??'' }} {{ $row['name']??'' }}</div>@empty <span class="text-secondary">Tanımlanmadı</span> @endforelse</div></div></div>
@endforeach
<div class="col-md-6"><div class="card h-100"><div class="card-header">Performans planı</div><div class="card-body">@forelse($details['characteristics']??[] as $key)<div>{{ config('vms_workspace.characteristics.'.$key,$key) }}</div>@empty Tanımlanmadı @endforelse</div></div></div>
</div>
