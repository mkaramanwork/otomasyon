@extends('layouts.admin')
@section('title','Ham Madde Stok Hareketleri')
@section('content')
<div class="container-fluid py-3">
 <h4>Ham Madde Stok Hareketleri</h4>
 <form method="GET" action="{{ route('reports.stoch') }}" class="card card-body mb-3"><div class="row g-2">
  <div class="col-md-2"><label>Başlangıç</label><input class="form-control" type="date" name="start_date" value="{{ request('start_date') }}"></div>
  <div class="col-md-2"><label>Bitiş</label><input class="form-control" type="date" name="end_date" value="{{ request('end_date') }}"></div>
  <div class="col-md-3"><label>Stok Kodu / Ham Madde</label><input class="form-control" name="material" maxlength="120" value="{{ request('material') }}"></div>
  <div class="col-md-2"><label>Batch</label><input class="form-control" name="batch" maxlength="120" value="{{ request('batch') }}"></div>
  <div class="col-md-2"><label>Hareket</label><select class="form-select" name="type"><option value="">Tümü</option>@foreach(['in'=>'Giriş','out'=>'Çıkış','düşüm'=>'Eski Düşüm','adjustment'=>'Sayım'] as $v=>$label)<option value="{{ $v }}" @selected(request('type')===$v)>{{ $label }}</option>@endforeach</select></div>
  <div class="col-md-1 d-flex align-items-end"><button class="btn btn-primary w-100">Ara</button></div>
  <div class="col-12"><a class="btn btn-sm btn-outline-secondary" href="{{ route('reports.stoch') }}">Filtreleri Temizle</a></div>
 </div></form>
 @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
 <div class="alert alert-light border">Filtreli toplam — Giriş: <strong class="text-success">{{ number_format((float)($totals['in'] ?? 0),2,',','.') }} kg</strong> | Çıkış: <strong class="text-danger">{{ number_format((float)($totals['out'] ?? 0)+(float)($totals['düşüm'] ?? 0),2,',','.') }} kg</strong>. Sayım kayıtları toplamların dışındadır; bu rakamlar stok bakiyesi değildir.</div>
 <div class="table-responsive"><table class="table table-bordered table-striped table-sm align-middle"><thead class="table-dark"><tr><th>ID</th><th>Stok Kodu</th><th>Ham Madde</th><th>Hareket</th><th class="text-end">Miktar</th><th>İş Emri / Batch</th><th>Kullanıcı</th><th>Tarih</th></tr></thead><tbody>
 @forelse($movements as $m)<tr><td>{{ $m->id }}</td><td>{{ $m->material?->stock_code ?? '-' }}</td><td>{{ $m->material?->name ?? '-' }}</td><td><span class="badge {{ $m->type === 'in' ? 'bg-success' : (in_array($m->type, ['out','düşüm'], true) ? 'bg-danger' : 'bg-secondary') }}">{{ ['in'=>'Giriş','out'=>'Çıkış','düşüm'=>'Düşüm','adjustment'=>'Sayım'][$m->type] ?? $m->type }}</span></td><td class="text-end fw-semibold {{ $m->type === 'in' ? 'text-success' : (in_array($m->type, ['out','düşüm'], true) ? 'text-danger' : '') }}">{{ number_format((float)$m->amount,2,',','.') }} {{ $m->material?->unit ?? 'kg' }}</td><td>{{ $m->productionOrder?->batch_number ?? '-' }}</td><td>{{ $m->triggeredBy?->name ?? '-' }}</td><td>{{ $m->created_at?->format('d.m.Y H:i') ?? '-' }}</td></tr>
 @empty<tr><td colspan="8" class="text-center">Sonuç yok</td></tr>@endforelse
 </tbody></table></div>{{ $movements->withQueryString()->links() }}
</div>
@endsection
