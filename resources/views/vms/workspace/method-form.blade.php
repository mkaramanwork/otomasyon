@extends('vms.workspace.shell')
@section('workspace')
<h2 class="h4 mb-3">{{ $method?'Metot düzenle':'Yeni metot' }}</h2>
<form method="POST" action="{{ $method?route('vms.methods.update',$method):route('vms.methods.store') }}">@csrf @if($method) @method('PUT') @endif
@php $details=$method?->details??[]; @endphp
@if(!$method)
<div class="card"><div class="card-header">Mevcut analiz metodundan başlat</div><div class="card-body"><select class="form-select" id="vms-analysis"><option value="">Bağımsız şablon / seçim yapın</option>@foreach($definitions->get('parameter',collect()) as $item) @if(($item->metadata['category']??'')==='analysis')<option value="{{ $item->id }}">{{ $item->name }} · {{ $item->metadata['method']??'' }}</option>@endif @endforeach</select><small class="text-secondary">LAB kaydı önce mevcut Parametre Yönetimi ekranından VMS kütüphanesine alınabilir.</small></div></div>
@endif
<div class="card"><div class="card-body"><div class="row g-3 mb-3"><div class="col-md-4"><label class="form-label">Metot kodu</label><input class="form-control" name="code" required maxlength="80" value="{{ old('code',$method?->code) }}" @readonly($method)></div><div class="col-md-4"><label class="form-label">Metot adı</label><input class="form-control" name="name" required maxlength="255" value="{{ old('name',$method?->name) }}"></div><div class="col-md-4"><label class="form-label">Metot türü</label><select class="form-select" name="kind">@foreach(config('vms_workspace.kinds') as $kind)<option @selected(old('kind',$details['kind']??'')===$kind)>{{ $kind }}</option>@endforeach</select></div></div>@include('vms.workspace.fields')</div><div class="card-footer"><button class="btn btn-primary">Taslağı kaydet</button> <a class="btn btn-outline-secondary" href="{{ route('vms.methods.index') }}">İptal</a></div></div></form>
@if(!$method)
@php $analysisOptions=$definitions->get('parameter',collect())->keyBy('id'); @endphp
<script>(()=>{const sel=document.getElementById('vms-analysis');const data=@js($analysisOptions);sel.addEventListener('change',()=>{const x=data[sel.value];if(!x)return;const m=x.metadata||{};document.querySelector('[name="code"]').value=('TPL-'+x.id);document.querySelector('[name="name"]').value=(m.method?m.method+' — ':'')+x.name;document.querySelector('[name="matrix"]').value=m.matrix||'';document.querySelector('[name="range"]').value=m.unit||'';const box=document.querySelector('input[name="parameter_ids[]"][value="'+x.id+'"]');if(box)box.checked=true;});})();</script>
@endif
@endsection
