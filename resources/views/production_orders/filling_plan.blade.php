@extends('layouts.admin')
@section('title','Dolum Planı ve Yönetici Onayı')
@section('content')
<div class="container-fluid py-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div><h4 class="mb-1">Dolum Planı · {{ $productionOrder->batch_number }}</h4>
    <small class="text-muted">Sipariş: {{ $productionOrder->orderItem?->order?->tracking_code ?? 'Bağımsız' }} · Cari: {{ $productionOrder->productionCustomer?->name ?? '-' }}</small></div>
    <a href="{{ route('production_orders.index') }}" class="btn btn-outline-secondary">İş Emirlerine Dön</a>
  </div>
  @if(session('success'))<div class="alert alert-success">{{session('success')}}</div>@endif
  @if(session('error'))<div class="alert alert-danger">{{session('error')}}</div>@endif
  @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
  <div class="alert {{ $labApproved ? 'alert-success' : 'alert-warning' }}"><strong>Laboratuvar:</strong> {{ $labMessage }}
    @unless($labApproved)
      <div class="small mt-1"><strong>Yapılması gereken:</strong> Aynı batch numarasına ait numune <strong>reported</strong> durumuna ulaştığında üretim yöneticisi doluma sevk edebilir. Numune henüz reported değilse mevcut onay kontrolü uygulanır. Numune reddedildiyse sevk engellenir. Laboratuvar kaydını kontrol ettikten sonra sayfayı yenileyin.</div>
    @endunless
  </div>
  <div class="card mb-3"><div class="card-body">
    <div class="row g-2">
      <div class="col-md-6"><strong>Ürün:</strong> {{ $productionOrder->stockCard?->stock_name ?? $productionOrder->product?->name ?? '-' }}</div>
      <div class="col-md-6"><strong>Stok:</strong> {{ $productionOrder->stockCard?->stock_code ?? '-' }}</div>
      <div class="col-md-4"><strong>Harmanlanan:</strong> {{ number_format((float)$productionOrder->quantity_kg,2,',','.') }} kg</div>
      <div class="col-md-4"><strong>İş emri adedi:</strong> {{ $productionOrder->planned_quantity ?? '-' }}</div>
      <div class="col-md-4"><strong>Fiziksel reçete:</strong> {{ $physicalFormula?->formula_name ?? $physicalFormula?->product_name ?? 'Stok kartına bağlı değil' }}</div>
    </div>
  </div></div>
  @if(!$physicalFormula)<div class="alert alert-danger">Stok kartına fiziksel reçete bağlanmadan dolum planı oluşturulamaz.</div>@endif
  @php $editable = in_array($productionOrder->status,['planned','produced'],true) && (!$filling || $filling->status === 'pending') && ($productionOrder->status === 'planned' || auth()->user()?->hasRole('admin') || auth()->user()?->can('production-orders.start')); @endphp
  <div class="card mb-3"><div class="card-header"><strong>Dolum Planı</strong></div><div class="card-body">
    <form method="POST" action="{{ route('production_orders.filling-plan.save',$productionOrder) }}">@csrf
      <div class="row g-3">
        <div class="col-lg-4"><label class="form-label">Dolum Hattı</label><select class="form-select" name="filling_line_id" required @disabled(!$editable)>
          <option value="">Seçiniz</option>@foreach($lines as $line)
          <option value="{{ $line->id }}" @selected(old('filling_line_id',$filling?->filling_line_id)==$line->id)>{{ $line->name }}</option>
          @endforeach</select></div>
        <div class="col-lg-3"><label class="form-label">Planlanan Adet</label><input class="form-control" type="number" min="1" name="filled_quantity" required value="{{ old('filled_quantity', $filling?->filled_quantity ?? $productionOrder->planned_quantity) }}" @disabled(!$editable)></div>
        <div class="col-lg-3"><label class="form-label">Dolum baslangic</label><input class="form-control" name="filling_start_at" type="date" value="{{old('filling_start_at',$filling?->planned_start_at ? \Carbon\Carbon::parse($filling->planned_start_at)->format('Y-m-d') : ($recoveredDates['start'] ?? ''))}}" required @disabled(!$editable)></div>
        <div class="col-lg-3"><label class="form-label">Dolum bitis</label><input class="form-control" name="filling_end_at" type="date" value="{{old('filling_end_at',$filling?->planned_end_at ? \Carbon\Carbon::parse($filling->planned_end_at)->format('Y-m-d') : ($recoveredDates['end'] ?? ''))}}" required @disabled(!$editable)></div>
        <div class="col-lg-2"><label class="form-label">Ambalaj (L)</label><input class="form-control" readonly value="{{ $productionOrder->stockCard?->packaging_liters ?? '-' }}"></div>
        <div class="col-lg-3"><label class="form-label">Yoğunluk (kg/L)</label><input class="form-control" readonly value="{{ $productionOrder->stockCard?->density_kg_l ?? '-' }}"></div>
        <div class="col-12"><div id="mk-capacity-host" data-volume="{{ $productionOrder->stockCard?->packaging_liters }}" data-exclude="{{ $productionOrder->id }}">@include('production_orders.partials.filling_capacity')</div></div>
        <div class="col-12"><label class="form-label">Revizyon gerekcesi (hat, tarih veya adet degisikliginde zorunlu)</label><textarea name="change_reason" class="form-control" rows="2" @disabled(!$editable)>{{ old('change_reason') }}</textarea></div>
        <div class="col-12"><label class="form-label">Plan Notları / Hat Değişikliği Gerekçesi</label><textarea class="form-control" name="notes" rows="2" @disabled(!$editable)>{{old('notes',$filling?->notes)}}</textarea></div>
      </div>
      @if($editable)<div class="mt-3"><button type="submit" class="btn btn-primary" @disabled(!$physicalFormula)>{{ $filling ? 'Planı Güncelle' : 'Dolum Planını Kaydet' }}</button></div>@endif
    </form>
  </div></div>
  @if($filling && (!$filling->planned_start_at || !$filling->planned_end_at))
  <div class="alert alert-info">İlk plan tarihleri eksikse sistem işlem geçmişinden kontrol edecektir.
  @if($recoveredDates) Mevcut ilk plan: {{ $recoveredDates['start'] }} - {{ $recoveredDates['end'] }}. @endif</div>
  @endif
  @if($filling)
  <div class="card mb-3"><div class="card-header"><strong>Fiziksel Reçete · {{ $filling->filled_quantity }} Ürün İçin İhtiyaç</strong></div><div class="card-body table-responsive">
    <table class="table table-sm table-striped"><thead><tr><th>Malzeme</th><th>Seçim</th><th>1 ürün için</th><th>Toplam</th></tr></thead><tbody>
      @foreach(($filling->calculated_materials ?? []) as $m)<tr><td>{{ $m['parameter'] ?? '-' }}</td><td>{{ $m['label'] ?? '-' }}</td><td>{{ $m['per_unit'] ?? '-' }}</td><td><strong>{{ $m['calculated_quantity'] ?? '-' }}</strong></td></tr>@endforeach
    </tbody></table>
  </div></div>
  @if($productionOrder->status === 'produced')
    <div class="card border-warning"><div class="card-body"><h5>Üretim Yöneticisi Kontrolü</h5>
      <p class="text-muted small">Hat, adet ve fiziksel reçete kontrol edildikten sonra doluma sevk edilir. Onaylayan kullanıcı üretim geçmişine kaydedilir.</p>
      @if(auth()->user()?->hasRole('admin') || auth()->user()?->can('production-orders.start'))
        <form action="{{ route('production_orders.filling-plan.approve',$productionOrder) }}" method="POST" onsubmit="return confirm('Numune durumu, dolum hattı ve planlanan miktar kontrol edildi mi? Doluma gönderilsin mi?')">@csrf
          <button type="submit" class="btn btn-success" @disabled(!$labApproved)>Doluma Gönder · Yönetici Onayı</button>
          @unless($labApproved)<div class="small text-danger mt-2">Buton pasif: aynı batch için numune reported değil veya geçerli rapor onayı bulunamadı. Numunenin durumunu kontrol edin.</div>@endunless
        </form>
      @else<div class="alert alert-secondary mb-0">Doluma sevk yalnız üretim yöneticisi/admin yetkisindedir.</div>@endif
    </div></div>
  @else<div class="alert alert-info">Bu plan doluma gönderildi veya tamamlandı; değişiklikler kapalı.</div>@endif
  @endif
  <div class="card mt-3"><div class="card-header"><strong>İşlem Geçmişi</strong></div><div class="card-body"><ul class="list-group list-group-flush">
  @forelse($productionOrder->logs->sortByDesc('logged_at') as $log)<li class="list-group-item"><strong>{{ $log->event }}</strong> · {{ $log->description }} <small class="text-muted">{{ $log->user?->name ?? 'Sistem' }} / {{ $log->logged_at ? \Carbon\Carbon::parse($log->logged_at)->format('d.m.Y H:i') : '-' }}</small></li>@empty<li class="list-group-item">Kayıt yok</li>@endforelse
  </ul></div></div>
</div>
@endsection
