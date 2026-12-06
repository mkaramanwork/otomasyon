@extends('layouts.admin')
@section('title', 'Stok Kartı Detayı')
@section('content')
@php
  $card = $stockCard;
  $chem = $card->chemicalFormula;
  $phys = $card->physicalFormula;
  $moneySymbols = ['TRY'=>'₺', 'USD'=>'$', 'EUR'=>'€', 'GBP'=>'£'];
  $symbol = $moneySymbols[$card->currency] ?? $card->currency;
  $density = $card->density_kg_l !== null ? (float) $card->density_kg_l : null;
  $liters = $card->packaging_liters !== null ? (float) $card->packaging_liters : null;
@endphp
<div class="container-fluid py-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <div class="text-muted small">Stok Kartı / Detay</div>
      <h4 class="mb-1">{{ $card->stock_code }} — {{ $card->stock_name }}</h4>
      <span class="badge {{ $card->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $card->is_active ? 'Aktif' : 'Pasif' }}</span>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="{{ route('stock-cards.index') }}">← Listeye Dön</a>
      @if(auth()->user()?->hasRole('admin'))
        <a class="btn btn-primary" href="{{ route('stock-cards.edit', $card) }}">Kartı Düzenle</a>
      @endif
      <button type="button" class="btn btn-outline-secondary" onclick="window.print()">Yazdır</button>
    </div>
  </div>

  <div class="row g-3 mb-3">
    <div class="col-lg-7">
      <div class="card h-100">
        <div class="card-header"><strong>Stok ve Ürün Bilgileri</strong></div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-sm-6"><small class="text-muted d-block">Stok kodu</small><strong>{{ $card->stock_code }}</strong></div>
            <div class="col-sm-6"><small class="text-muted d-block">Stok adı</small><strong>{{ $card->stock_name }}</strong></div>
            <div class="col-sm-6"><small class="text-muted d-block">Mevcut ürün kodu</small>{{ $card->product?->code ?? '—' }}</div>
            <div class="col-sm-6"><small class="text-muted d-block">Mevcut ürün adı</small>{{ $card->product?->name ?? '—' }}</div>
            <div class="col-sm-4"><small class="text-muted d-block">Ana birim</small>{{ $card->base_unit ?? '—' }}</div>
            <div class="col-sm-4"><small class="text-muted d-block">Ambalaj hacmi</small>{{ $liters !== null ? number_format($liters, 3, ',', '.') . ' L' : '—' }}</div>
            <div class="col-sm-4"><small class="text-muted d-block">Yoğunluk</small>{{ $density !== null ? number_format($density, 6, ',', '.') . ' kg/L' : '—' }}</div>
            <div class="col-sm-6"><small class="text-muted d-block">GTİP</small>{{ $card->gtip ?: '—' }}</div>
            <div class="col-sm-6"><small class="text-muted d-block">Stok türü</small>{{ $card->stock_type ?? '—' }}</div>
          </div>
          <hr>
          <small class="text-muted d-block">Açıklama</small>
          <div style="white-space:pre-wrap">{{ $card->description ?: 'Açıklama girilmemiş.' }}</div>
        </div>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="card h-100">
        <div class="card-header"><strong>Fiyat ve Hesap Bilgileri</strong></div>
        <div class="card-body">
          <div class="mb-3"><small class="text-muted d-block">Birim fiyat</small><strong>{{ number_format((float)$card->unit_price, 4, ',', '.') }} {{ $symbol }}</strong> <span class="text-muted">({{ $card->currency }})</span></div>
          @if($density !== null && $density > 0)
            <div class="mb-2"><small class="text-muted d-block">1 L karşılığı</small>{{ number_format($density, 6, ',', '.') }} kg</div>
            <div class="mb-2"><small class="text-muted d-block">1 kg karşılığı</small>{{ number_format(1 / $density, 6, ',', '.') }} L</div>
            @if($liters !== null && $liters > 0)
              <div class="mb-2"><small class="text-muted d-block">1 ambalajın teorik dolum ağırlığı</small><strong>{{ number_format($liters * $density, 3, ',', '.') }} kg</strong></div>
            @endif
          @else
            <div class="text-muted">Yoğunluk tanımlanmadığı için L/kg dönüşümü gösterilemiyor.</div>
          @endif
          <hr>
          <div><small class="text-muted d-block">Oluşturma</small>{{ $card->created_at?->format('d.m.Y H:i') ?? '—' }}</div>
          <div><small class="text-muted d-block">Son güncelleme</small>{{ $card->updated_at?->format('d.m.Y H:i') ?? '—' }}</div>
        </div>
      </div>
    </div>
  </div>

  <div class="card mb-3">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2"><strong>Kimyasal Reçete</strong>
      @if($chem)<span class="badge {{ $chem->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $chem->is_active ? 'Aktif' : 'Pasif' }}</span>@endif
    </div>
    <div class="card-body">
      @if(!$chem)
        <div class="text-muted">Bu stok kartına kimyasal reçete bağlanmamış.</div>
      @else
        <div class="row g-2 mb-3">
          <div class="col-md-4"><small class="text-muted d-block">Reçete kodu</small><strong>{{ $chem->recipe_code ?? '#'.$chem->id }}</strong></div>
          <div class="col-md-5"><small class="text-muted d-block">Reçete adı</small>{{ $chem->name }}</div>
          <div class="col-md-3"><small class="text-muted d-block">Revizyon</small>{{ $chem->revision ?? '00' }}</div>
        </div>
        @if($chem->description)<p class="text-muted" style="white-space:pre-wrap">{{ $chem->description }}</p>@endif
        <div class="table-responsive"><table class="table table-sm table-bordered align-middle">
          <thead class="table-light"><tr><th>#</th><th>Hammadde stok kodu</th><th>Hammadde adı</th><th class="text-end">Oran (%)</th></tr></thead>
          <tbody>
            @forelse($chem->details as $detail)
              <tr><td>{{ $loop->iteration }}</td><td>{{ $detail->rawMaterial?->stock_code ?? '—' }}</td><td>{{ $detail->rawMaterial?->name ?? 'Kayıt bulunamadı' }}</td><td class="text-end">{{ number_format((float)$detail->percentage, 3, ',', '.') }}</td></tr>
            @empty <tr><td colspan="4" class="text-center text-muted">Reçete malzemesi bulunmuyor.</td></tr>
            @endforelse
          </tbody>
          <tfoot><tr><th colspan="3" class="text-end">Toplam oran</th><th class="text-end">{{ number_format((float)$chem->details->sum('percentage'), 3, ',', '.') }} %</th></tr></tfoot>
        </table></div>
        @if(abs((float)$chem->details->sum('percentage') - 100) > 0.01)
          <div class="alert alert-warning mb-0">Kimyasal reçetenin toplam oranı %100 değil. Üretim öncesi kontrol edilmelidir.</div>
        @endif
      @endif
    </div>
  </div>

  <div class="card mb-3">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2"><strong>Fiziksel Reçete (1 ürün bazında)</strong>
      @if($phys)<span class="badge {{ $phys->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $phys->is_active ? 'Aktif' : 'Pasif' }}</span>@endif
    </div>
    <div class="card-body">
      @if(!$phys)
        <div class="text-muted">Bu stok kartına fiziksel reçete bağlanmamış.</div>
      @else
        <div class="row g-2 mb-3">
          <div class="col-md-4"><small class="text-muted d-block">Reçete kodu</small><strong>{{ $phys->recipe_code ?? '#'.$phys->id }}</strong></div>
          <div class="col-md-5"><small class="text-muted d-block">Formülasyon adı</small>{{ $phys->formula_name ?: ($phys->product_name ?: '—') }}</div>
          <div class="col-md-3"><small class="text-muted d-block">Revizyon</small>{{ $phys->revision ?? '00' }}</div>
        </div>
        @if($phys->description)<p class="text-muted" style="white-space:pre-wrap">{{ $phys->description }}</p>@endif
        <div class="table-responsive"><table class="table table-sm table-bordered align-middle">
          <thead class="table-light"><tr><th>#</th><th>Malzeme stok kodu</th><th>Fiziksel malzeme adı</th><th>Grup</th><th>Seçim etiketi</th><th class="text-end">1 ürün için miktar</th><th>Birim</th></tr></thead>
          <tbody>
            @forelse($phys->details as $detail)
              <tr><td>{{ $loop->iteration }}</td><td>{{ $detail->parameter?->stock_code ?? '—' }}</td><td>{{ $detail->parameter?->name ?? 'Kayıt bulunamadı' }}</td><td>{{ $detail->parameter?->group ?? '—' }}</td><td>{{ $detail->selection_label ?? '—' }}</td><td class="text-end">{{ number_format((float)$detail->quantity, 3, ',', '.') }}</td><td>{{ $detail->parameter?->unit ?? '—' }}</td></tr>
            @empty <tr><td colspan="7" class="text-center text-muted">Fiziksel malzeme bulunmuyor.</td></tr>
            @endforelse
          </tbody>
        </table></div>
        <div class="small text-muted">Fiziksel malzeme miktarlarının toplamı 1 olmak zorunda değildir. Her satır, 1 bitmiş ürün için gereken miktarı gösterir.</div>
      @endif
    </div>
  </div>
</div>
@endsection
