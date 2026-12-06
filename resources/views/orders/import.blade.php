@extends('layouts.admin')
@section('title', 'Excel ile Sipariş İçe Aktarma')
@section('content')
<div class="container-fluid py-2">
    <div class="d-flex justify-content-between flex-wrap gap-2 align-items-center mb-3">
        <div><h4 class="mb-1">Excel ile Sipariş İçe Aktarma</h4><p class="text-muted mb-0">Her farklı grup kodu ayrı, kalıcı bir MK sipariş ID'si oluşturur.</p></div>
        <div class="d-flex gap-2"><a href="{{ route('orders.template') }}" class="btn btn-outline-danger">Ürün Listeli Excel Şablonunu İndir</a><a href="{{ route('orders.index') }}" class="btn btn-outline-secondary">Listeye Dön</a></div>
    </div>
    @if($errors->any()) <div class="alert alert-danger"><strong>Önizleme oluşturulamadı:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div> @endif
    @if(session('error')) <div class="alert alert-danger">{{ session('error') }}</div> @endif
    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card shadow-sm">
                <div class="card-header bg-white"><strong>1 · Excel Dosyasını Yükle</strong></div>
                <div class="card-body">
                    <form method="POST" enctype="multipart/form-data" action="{{ route('orders.import.preview') }}">
                        @csrf
                        <label for="import-file" class="form-label">Excel dosyası (.xlsx) *</label>
                        <input class="form-control mb-3" type="file" id="import-file" name="file" accept=".xlsx" required>
                        <button type="submit" class="btn btn-danger">Kontrol Et ve Önizle</button>
                    </form>
                </div>
            </div>
            <div class="card mt-3 shadow-sm"><div class="card-body small">
                <h6>Şablon kuralları</h6>
                <p class="mb-2"><strong>grup_kodu:</strong> Bir siparişin bütün ürün satırlarında aynı; farklı siparişlerde farklı olmalı.</p>
                <p class="mb-2"><strong>urun_id:</strong> Ürün kodu değil, şablonun <em>URUNLER</em> sayfasında bulunan ürün ID'si.</p>
                <p class="mb-2"><strong>TL / USD:</strong> Fiyat boşsa ürün kartından alınır; girilen rakam o siparişe özel kullanılır.</p>
                <p class="mb-2"><strong>Durum:</strong> pending, approved veya rejected. Sipariş kabulü ile üretim tamamlanması farklı aşamalardır.</p>
                <p class="mb-0 text-muted">Önizleme veritabanına kayıt yapmaz. Aynı dosyayı farklı zamanlarda tekrar içe aktarmak yeni siparişler oluşturur; yükleme öncesi kontrol edin.</p>
            </div></div>
        </div>
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header bg-white"><strong>2 · Önizleme ve Onay</strong></div>
                <div class="card-body">
                    @if(!empty($previewGroups))
                        <div class="alert alert-success">{{ count($previewGroups) }} ayrı sipariş · {{ array_sum(array_map(fn($g) => count($g['items']), $previewGroups)) }} ürün satırı doğrulandı.</div>
                        <div class="table-responsive" style="max-height:480px;overflow:auto"><table class="table table-sm table-hover align-middle">
                            <thead class="table-light"><tr><th>Excel Grup Kodu</th><th>Müşteri</th><th>Satır</th><th class="text-end">TL</th><th class="text-end">USD</th></tr></thead>
                            <tbody>
                            @foreach($previewGroups as $code => $group)
                            <tr><td><strong>{{ $code }}</strong></td><td>{{ $group['header']['customer_name'] }}<br><small class="text-muted">{{ $group['header']['customer_reference'] }}</small></td><td>{{ count($group['items']) }}</td><td class="text-end">{{ number_format($group['total_try'],2,',','.') }}</td><td class="text-end">{{ number_format($group['total_usd'],2,',','.') }}</td></tr>
                            @endforeach
                            </tbody>
                        </table></div>
                        <form action="{{ route('orders.import.commit') }}" method="POST" class="mt-3" onsubmit="return confirm('Önizlemedeki siparişler kaydedilecek. Devam edilsin mi?')">
                            @csrf <input type="hidden" name="preview_token" value="{{ $previewToken }}">
                            <button type="submit" class="btn btn-success">{{ count($previewGroups) }} Ayrı Siparişi Kaydet</button>
                        </form>
                    @else
                        <div class="text-muted py-5 text-center">Şablonu doldurup yükledikten sonra, ürün ve tutar kontrolleri burada gösterilecek. Onay verene kadar kayıt yapılmayacak.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
