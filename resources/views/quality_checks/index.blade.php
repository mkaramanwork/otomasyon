@extends('layouts.admin')
@section('title', 'Kalite Kontrol Kayıtları')
@section('content')
<div class="container-fluid py-3">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div><h4 class="mb-1">Kalite Kontrol ve Mal Kabul</h4><small class="text-muted">Sunucu tarafında filtreleme ve 25 kayıtlık sayfalama</small></div>
    <a href="{{ route('quality-checks.create') }}" class="btn btn-primary">+ Yeni Mal Kabul</a>
  </div>
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
  <form method="GET" action="{{ route('quality-checks.index') }}" class="card p-3 mb-4">
    <div class="row g-2">
      <div class="col-lg-2 col-md-4"><label class="form-label">Malzeme türü</label>
        <select class="form-select" name="kind">
          @foreach(['all'=>'Tümü','raw'=>'Ham Madde','physical'=>'Fiziksel Malzeme'] as $v=>$label)
            <option value="{{ $v }}" @selected(($kind ?? 'all')===$v)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-lg-2 col-md-4"><label class="form-label">Durum</label>
        <select class="form-select" name="status"><option value="">Tümü</option>
          @foreach(['bekliyor','onaylandı','reddedildi'] as $status)
          <option value="{{ $status }}" @selected(request('status')===$status)>{{ ucfirst($status) }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-lg-4 col-md-4"><label class="form-label">Stok kodu / Malzeme adı / Batch</label>
        <input class="form-control" name="q" value="{{ request('q') }}" maxlength="120" placeholder="Ara...">
      </div>
      <div class="col-lg-2 col-md-4"><label class="form-label">Tedarikçi</label>
        <input class="form-control" name="supplier" value="{{ request('supplier') }}" maxlength="120"></div>
      <div class="col-lg-2 col-md-4"><label class="form-label">İrsaliye No</label>
        <input class="form-control" name="delivery" value="{{ request('delivery') }}" maxlength="120"></div>
      <div class="col-lg-2 col-md-4"><label class="form-label">Başlangıç Tarihi</label>
        <input class="form-control" name="start_date" type="date" value="{{ request('start_date') }}"></div>
      <div class="col-lg-2 col-md-4"><label class="form-label">Bitiş Tarihi</label>
        <input class="form-control" name="end_date" type="date" value="{{ request('end_date') }}"></div>
      <div class="col-lg-3 col-md-4 d-flex align-items-end gap-2"><button class="btn btn-primary" type="submit">Filtrele</button>
        <a class="btn btn-outline-secondary" href="{{ route('quality-checks.index') }}">Temizle</a></div>
    </div>
  </form>

  @php
    $groups = [];
    if ($physicalChecks !== null) $groups[] = ['physical', 'Fiziksel Malzeme Kalite Kayıtları', $physicalChecks];
    if ($checks !== null) $groups[] = ['raw', 'Ham Madde Kalite Kayıtları', $checks];
  @endphp
  @foreach($groups as [$type, $heading, $rows])
    <div class="card mb-4">
      <div class="card-header d-flex justify-content-between align-items-center"><strong>{{ $heading }}</strong>
        <span class="text-muted small">{{ number_format($rows->total(),0,',','.') }} kayıt</span></div>
      <div class="table-responsive">
        <table class="table table-sm table-bordered table-hover align-middle mb-0">
          <thead class="table-light"><tr>
            <th>#</th><th>Stok Kodu</th><th>Malzeme</th><th>Miktar</th><th>İrsaliye / Batch</th>
            <th>Tedarikçi</th><th>Geliş</th><th>Durum</th><th>Stok Hareketi</th><th>Kontrol Eden</th><th>İşlemler</th>
          </tr></thead>
          <tbody>
          @forelse($rows as $check)
            @php $material = $type==='physical' ? $check->physicalParameter : $check->rawMaterial; @endphp
            <tr>
              <td>{{ $check->id }}</td>
              <td>{{ $material->stock_code ?? '-' }}</td>
              <td><strong>{{ $material->name ?? '-' }}</strong></td>
              <td class="text-nowrap">{{ number_format((float)$check->amount, 2, ',', '.') }} {{ $check->unit }}</td>
              <td>{{ $check->delivery_note_number ?: '-' }}<br><small class="text-muted">{{ $check->batch_number ?: '-' }}</small></td>
              <td>{{ $check->supplier_name ?: '-' }}</td>
              <td class="text-nowrap">{{ $check->received_at ? \Carbon\Carbon::parse($check->received_at)->format('d.m.Y') : '-' }}</td>
              <td>
                <span class="badge bg-{{ $check->status === 'onaylandı' ? 'success' : ($check->status === 'reddedildi' ? 'danger' : 'secondary') }}">
                  {{ $check->status === 'reddedildi' ? 'Reddedildi' : ucfirst($check->status) }}
                </span>
              </td>
              <td>{{ $check->stock_movement_id ? '#'.$check->stock_movement_id : 'Yok' }}</td>
              <td>{{ $check->user->name ?? '-' }}</td>
              <td>
                @if($check->status==='bekliyor' && !$check->stock_movement_id)
                  <div class="d-flex flex-wrap gap-1">
                    <a href="{{ route('quality-checks.entry.edit',['kind'=>$type,'id'=>$check->id]) }}" class="btn btn-sm btn-outline-primary">Güncelle</a>
                    <form method="POST" action="{{ route('quality-checks.decide',['kind'=>$type,'id'=>$check->id]) }}" onsubmit="return confirm('Onaylansin ve stoga eklensin mi?')">@csrf @method('PATCH')
                      <input type="hidden" name="status" value="onaylandı"><button class="btn btn-sm btn-success">Onayla</button></form>
                    <form method="POST" action="{{ route('quality-checks.decide',['kind'=>$type,'id'=>$check->id]) }}" onsubmit="return confirm('Kayit reddedilsin mi?')">@csrf @method('PATCH')
                      <input type="hidden" name="status" value="reddedildi"><button class="btn btn-sm btn-warning">Reddet</button></form>
                    <form method="POST" action="{{ route('quality-checks.entry.destroy',['kind'=>$type,'id'=>$check->id]) }}" onsubmit="return confirm('Bekleyen kayit kalici olarak kaldirilacak. Emin misiniz?')">@csrf @method('DELETE')
                      <button class="btn btn-sm btn-outline-danger">Kaldır</button></form>
                  </div>
                @elseif($check->status==='reddedildi')
                  <span class="text-danger small">Reddedildi — kayıt korunuyor</span>
                @else
                  <span class="text-success small">Onaylandı — kilitli</span>
                @endif
              </td>
            </tr>
          @empty
            <tr><td colspan="11" class="text-center text-muted py-4">Bu filtreye uygun kayıt bulunamadı.</td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
      <div class="card-footer">{{ $rows->links() }}</div>
    </div>
  @endforeach
</div>
@endsection
