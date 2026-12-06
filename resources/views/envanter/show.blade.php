@extends('layouts.admin')

@section('content')
<div class="container">
    <h4>Envanter Detayı</h4>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card mb-3">
        <div class="card-body">
            <p><strong>Ürün Kodu:</strong> {{ $inventory->product_code }}</p>
            <p><strong>Ürün Adı:</strong> {{ $inventory->product_name }}</p>
            <p><strong>Tür:</strong> {{ $inventory->type }}
                @if($inventory->type === 'Diğer')
                    ({{ $inventory->type_other }})
                @endif
            </p>
            <p><strong>Açıklama:</strong> {{ $inventory->description }}</p>
            <p><strong>Stok birimi:</strong> {{ $inventory->stock_unit ?? 'Belirtilmedi' }}</p>
            <p><strong>Planlama miktarı:</strong> {{ $inventory->planning_stock_quantity ?? 'Belirtilmedi' }} — <strong>Kritik alt limit:</strong> {{ $inventory->minimum_stock_quantity ?? 'Belirtilmedi' }}</p>
            <p><strong>Planlama durumu:</strong> @if($inventory->planning_stock_status==='critical')<span class="badge bg-danger">Kritik</span>@elseif($inventory->planning_stock_status==='normal')<span class="badge bg-success">Normal</span>@else<span class="badge bg-secondary">Belirsiz</span>@endif</p>
            <p><strong>İlişkili satın alma kalemi:</strong> {{ $inventory->purchase_request_items_count }}</p>
            <small class="text-muted">Planlama miktarı elle yönetilir; gerçek depo bakiyesi değildir.</small>
        </div>
    </div>

    <h5>Teknik Şartname (QDMS)</h5>
    @php
        $qdmsDoc = null; $qdmsVersion = null; $qdmsCanRead = false;
        if ($inventory->qdms_document_id && $inventory->qdms_system_id) {
            $qdmsSystem = \App\Models\Qdms\System::find($inventory->qdms_system_id);
            if ($qdmsSystem && \App\Support\QdmsAccess::can($qdmsSystem)) {
                $qdmsCanRead = true;
                $qdmsDoc = \App\Models\Qdms\Document::where('system_id', $qdmsSystem->id)->find($inventory->qdms_document_id);
                if ($qdmsDoc) {
                    $qdmsVersion = $qdmsDoc->versions()->where('status', 'published')->orderByDesc('id')->first();
                    if ($qdmsVersion && (!is_array($qdmsVersion->content) || !\App\Support\QdmsContentIntegrity::matches($qdmsVersion->content, $qdmsVersion->content_sha256))) {
                        $qdmsVersion = null;
                    }
                }
            }
        }
    @endphp
    <div class="card mb-3"><div class="card-body">
        @if($qdmsDoc && $qdmsVersion)
            <strong>{{ $qdmsDoc->doc_no }}</strong> — {{ $qdmsDoc->title }}<br>
            <span class="badge bg-success">Yayınlı / doğrulandı</span>
            Rev. {{ $qdmsVersion->revision_no }}
            <div class="mt-3 d-flex gap-2 flex-wrap">
                <a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener noreferrer"
                   href="{{ route('qdms.documents.versions.show', [$inventory->qdms_system_id, $qdmsDoc->id, $qdmsVersion->id]) }}">QDMS'de Aç</a>
                <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener noreferrer"
                   href="{{ route('qdms.documents.export.pdf', [$inventory->qdms_system_id, $qdmsDoc->id, $qdmsVersion->id]) }}?inline=1">PDF'yi Aç</a>
            </div>
            <details class="mt-3 border rounded p-3">
                <summary class="fw-semibold" style="cursor:pointer">Teknik Şartnameyi Burada Oku (QDMS kontrollü PDF)</summary>
                <p class="text-muted small mt-2 mb-2">İçerik doğrudan QDMS'den alınır. Dokümanın kopyası Envanter'e kaydedilmez. PDF görüntülemek için QDMS erişim izni gereklidir.</p>
                <iframe class="w-100 border rounded" loading="lazy" title="QDMS teknik şartname önizlemesi"
                    src="{{ route('qdms.documents.export.pdf', [$inventory->qdms_system_id, $qdmsDoc->id, $qdmsVersion->id]) }}?inline=1"
                    style="height:720px;min-height:420px;background:white"></iframe>
                <p class="small text-muted mt-2 mb-0">Tarayıcın PDF önizlemesini göstermiyorsa yukarıdaki PDF'yi Aç bağlantısını kullan.</p>
            </details>
        @elseif($inventory->qdms_document_id)
            <span class="text-warning">QDMS bağlantısı mevcut ancak geçerli yayınlı sürüm görünmüyor veya erişim izniniz yok.</span>
        @else
            <span class="text-muted">Henüz QDMS şartnamesi seçilmedi.</span>
        @endif
        <div class="mt-2">
            <a class="btn btn-sm btn-primary" href="{{ route('inventories.qdms-spec.edit', $inventory->id) }}">QDMS'den Şartname Seç / Değiştir</a>
        </div>
        @if($inventory->technicalSpecification)
            <hr>
            <small class="text-muted">Arşiv: eski Envanter şartnamesi: {{ $inventory->technicalSpecification->spec_title }}. Yeni şartname oluşturma burada kapatıldı.</small>
        @endif
    </div></div>

    <div class="mt-3">
        <a href="{{ route('inventories.edit',$inventory->id) }}" class="btn btn-warning">Düzenle</a>
        <a href="{{ route('inventories.index') }}" class="btn btn-secondary">Listeye Dön</a>
    </div>
</div>
@endsection