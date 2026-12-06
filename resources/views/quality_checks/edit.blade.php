@extends('layouts.admin')
@section('title', 'Bekleyen Kalite Kaydını Güncelle')
@section('content')
<div class="container py-3">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h4>Bekleyen Kalite Kaydını Güncelle #{{ $check->id }}</h4>
    <a class="btn btn-outline-secondary" href="{{ route('quality-checks.index') }}">Geri</a>
  </div>
  @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  <div class="alert alert-info">Malzeme: <strong>{{ $material->stock_code ?? '-' }} - {{ $material->name ?? '-' }}</strong>.
    Birim: {{ $check->unit }}. Onay/ret işlemi listeden yapılır. Onaylı kayıtlar değiştirilemez.</div>
  <form class="card p-4" action="{{ route('quality-checks.entry.update',['kind'=>$kind,'id'=>$check->id]) }}" method="POST">
    @csrf @method('PUT')
    <div class="row g-3">
      <div class="col-md-4"><label class="form-label">Batch No</label><input class="form-control" name="batch_number" value="{{ old('batch_number',$check->batch_number) }}"></div>
      <div class="col-md-4"><label class="form-label">İrsaliye No</label><input class="form-control" name="delivery_note_number" value="{{ old('delivery_note_number',$check->delivery_note_number) }}"></div>
      <div class="col-md-4"><label class="form-label">Geliş Tarihi</label><input type="date" class="form-control" name="received_at" value="{{ old('received_at',\Carbon\Carbon::parse($check->received_at)->format('Y-m-d')) }}" required></div>
      <div class="col-md-6"><label class="form-label">Tedarikçi</label><input class="form-control" name="supplier_name" value="{{ old('supplier_name',$check->supplier_name) }}"></div>
      <div class="col-md-3"><label class="form-label">Miktar ({{ $check->unit }})</label><input type="number" min="0.0001" step="any" class="form-control" name="amount" value="{{ old('amount',$check->amount) }}" required></div>
      <div class="col-12"><label class="form-label">Not</label><textarea class="form-control" rows="3" name="notes">{{ old('notes',$check->notes) }}</textarea></div>
    </div><button class="btn btn-primary mt-3" type="submit">Değişiklikleri Kaydet</button>
  </form>
</div>
@endsection
