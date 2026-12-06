@extends('layouts.admin')
@section('title','Fiziksel Stok Hareketleri')
@section('content')
<div class="container-fluid py-3">
 <h4>Fiziksel Malzeme Stok Hareketleri</h4>
 <form method="GET" action="{{ route('reports.physical_stoch') }}" class="card card-body mb-3"><div class="row g-2">
  <div class="col-md-2"><label>Başlangıç</label><input class="form-control" type="date" name="start_date" value="{{ request('start_date') }}"></div>
  <div class="col-md-2"><label>Bitiş</label><input class="form-control" type="date" name="end_date" value="{{ request('end_date') }}"></div>
  <div class="col-md-3"><label>Stok Kodu / Malzeme</label><input class="form-control" name="material" maxlength="120" value="{{ request('material') }}"></div>
  <div class="col-md-2"><label>Batch</label><input class="form-control" name="batch" maxlength="120" value="{{ request('batch') }}"></div>
  <div class="col-md-1"><label>Birim</label><select class="form-select" name="unit"><option value="">Tümü</option>@foreach(['adet','kg','L','m2'] as $v)<option value="{{ $v }}" @selected(request('unit')===$v)>{{ $v }}</option>@endforeach</select></div>
  <div class="col-md-2"><label>Hareket</label><select class="form-select" name="type"><option value="">Tümü</option>@foreach(['in'=>'Giriş','out'=>'Çıkış','düşüm'=>'Düşüm','adjustment'=>'Sayım'] as $v=>$label)<option value="{{ $v }}" @selected(request('type')===$v)>{{ $label }}</option>@endforeach</select></div>
  <div class="col-12 d-flex gap-2"><button class="btn btn-primary">Ara / Filtrele</button><a class="btn btn-outline-secondary" href="{{ route('reports.physical_stoch') }}">Temizle</a></div>
 </div></form>
 @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
 <div class="row g-2 mb-3">@foreach($totals->groupBy('unit') as $unit=>$rows)<div class="col-sm-6 col-lg-3"><div class="border rounded p-3"><strong>{{ $unit ?: 'Birim tanımsız' }}</strong><div class="text-success">Giriş: {{ number_format((float)$rows->where('movement_type','in')->sum('quantity'),2,',','.') }}</div><div class="text-danger">Çıkış: {{ number_format((float)$rows->whereIn('movement_type',['out','düşüm'])->sum('quantity'),2,',','.') }}</div><small class="text-muted">Sayım hariç hareket toplamı</small></div></div>@endforeach</div>
 <div class="table-responsive"><table class="table table-sm table-bordered table-striped align-middle"><thead class="table-dark"><tr><th>ID</th><th>Stok Kodu</th><th>Malzeme</th><th>Tür</th><th class="text-end">Miktar</th><th>Birim</th><th>Batch</th><th>Kullanıcı</th><th>Tarih</th></tr></thead><tbody>
 @forelse($movements as $m)<tr><td>{{ $m->id }}</td><td>{{ $m->material?->stock_code ?? '-' }}</td><td>{{ $m->material?->name ?? '-' }}</td><td><span class="badge {{ $m->type === 'in' ? 'bg-success' : (in_array($m->type, ['out','düşüm'], true) ? 'bg-danger' : 'bg-secondary') }}">{{ ['in'=>'Giriş','out'=>'Çıkış','düşüm'=>'Düşüm','adjustment'=>'Sayım'][$m->type] ?? $m->type }}</span></td><td class="text-end fw-semibold {{ $m->type === 'in' ? 'text-success' : (in_array($m->type, ['out','düşüm'], true) ? 'text-danger' : '') }}">{{ number_format((float)$m->amount,2,',','.') }}</td><td>{{ $m->material?->unit ?? '-' }}</td><td>{{ $m->productionOrder?->batch_number ?? '-' }}</td><td>{{ $m->triggeredBy?->name ?? '-' }}</td><td>{{ $m->created_at?->format('d.m.Y H:i') ?? '-' }}</td></tr>
 @empty<tr><td colspan="9" class="text-center">Sonuç yok</td></tr>@endforelse
 </tbody></table></div>{{ $movements->withQueryString()->links() }}
</div>
@endsection
