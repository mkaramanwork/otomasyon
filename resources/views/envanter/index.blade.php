@extends('layouts.admin')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>Envanter Listesi</h4>
        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addInventoryModal">
            + Envanter Ekle
        </button>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
    <form method="GET" action="{{ route('inventories.index') }}" class="row g-2 mb-3">
      <div class="col-md-6"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Ürün kodu veya adına göre ara"></div>
      <div class="col-md-3"><select name="stock_filter" class="form-select">
        <option value="">Tüm planlama durumları</option>
        <option value="critical" @selected(request('stock_filter')==='critical')>Kritik / alt limit</option>
        <option value="normal" @selected(request('stock_filter')==='normal')>Normal</option>
        <option value="unknown" @selected(request('stock_filter')==='unknown')>Henüz belirlenmedi</option>
      </select></div>
      <div class="col-md-3"><button class="btn btn-outline-primary">Filtrele</button> <a class="btn btn-outline-secondary" href="{{ route('inventories.index') }}">Temizle</a></div>
    </form>
    <div class="alert alert-light border small">Planlama miktarları elle girilir; fiziksel depo / kalite stok bakiyesi değildir. QDMS canlı listesine bu alanlar ayrı kaynak verisi olarak sunulur.</div>
    <div class="table-responsive"><table class="table table-bordered table-sm align-middle">
        <thead>
            <tr>
                <th>Sıra No</th>
                <th>Ürün Kodu</th>
                <th>Ürün Adı</th>
                <th>Tür</th>
                <th>Açıklama</th>
                <th>Birim</th><th>Planlama miktarı</th><th>Alt limit</th><th>Planlama durumu</th><th>Satın alma kalemi</th>
                <th>Teknik Şartname</th>
                <th>İşlemler</th>
            </tr>
        </thead>
        <tbody>
            @foreach($inventories as $inv)
            <tr>
                <td>{{ $inventories->firstItem() + $loop->index }}</td>
                <td>{{ $inv->product_code }}</td>
                <td>{{ $inv->product_name }}</td>
                <td>
                    {{ $inv->type }}
                    @if($inv->type === 'Diğer')
                        ({{ $inv->type_other }})
                    @endif
                </td>
                <td>{{ $inv->description }}</td>
                <td>{{ $inv->stock_unit ?? '—' }}</td>
                <td>{{ $inv->planning_stock_quantity ?? '—' }}</td>
                <td>{{ $inv->minimum_stock_quantity ?? '—' }}</td>
                <td>@if($inv->planning_stock_status==='critical')<span class="badge bg-danger">Kritik</span>@elseif($inv->planning_stock_status==='normal')<span class="badge bg-success">Normal</span>@else<span class="badge bg-secondary">Belirsiz</span>@endif</td>
                <td>{{ $inv->purchase_request_items_count }}</td>
                <td>
                    @if($inv->qdms_document_id)
                        <span class="badge bg-info text-dark">QDMS Bağlı</span><br>
                        <small class="text-muted">Güncel revizyonu detaydan görüntüle</small>
                    @else
                        <a href="{{ route('inventories.qdms-spec.edit',$inv->id) }}" class="btn btn-sm btn-primary">QDMS'den Şartname Seç</a>
                    @endif
                </td>
                <td>
                    <a href="{{ route('inventories.show',$inv->id) }}" class="btn btn-info btn-sm">Detay</a>
                    <a href="{{ route('inventories.edit',$inv->id) }}" class="btn btn-warning btn-sm">Düzenle</a>
                    <form action="{{ route('inventories.destroy',$inv->id) }}" method="POST" class="d-inline">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-sm">Sil</button>
                    </form>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table></div>
    <div class="mt-3">{{ $inventories->links() }}</div>
</div>

<!-- Modal: Yeni Envanter -->
<div class="modal fade" id="addInventoryModal" tabindex="-1" aria-labelledby="addInventoryModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form action="{{ route('inventories.store') }}" method="POST">
        @csrf
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addInventoryModalLabel">Yeni Envanter Ekle</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label>Ürün Kodu</label>
                    <input type="text" name="product_code" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label>Ürün Adı</label>
                    <input type="text" name="product_name" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label>Tür</label>
                    <select name="type" class="form-select" required>
                        <option value="Kimyasal">Kimyasal</option>
                        <option value="CRM">CRM</option>
                        <option value="Cihaz">Cihaz</option>
                        <option value="Sarf Malzeme">Sarf Malzeme</option>
                        <option value="Diğer">Diğer</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label>Diğer Tür</label>
                    <input type="text" name="type_other" class="form-control">
                </div>
                <div class="mb-3">
                    <label>Açıklama</label>
                    <textarea name="description" class="form-control"></textarea>
                </div>
                <div class="row g-2">
                    <div class="col-md-4"><label class="form-label">Stok birimi</label><select class="form-select" name="stock_unit"><option value="">Belirtilmedi</option>@foreach(['kg','L','adet','g','mL','m','kutu','paket','set'] as $unit)<option value="{{ $unit }}">{{ $unit }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">Planlama miktarı</label><input type="number" min="0" step="0.001" name="planning_stock_quantity" class="form-control"></div>
                    <div class="col-md-4"><label class="form-label">Kritik alt limit</label><input type="number" min="0" step="0.001" name="minimum_stock_quantity" class="form-control"></div>
                </div>
                <div class="form-text">Miktarlar fiziksel stok hareketlerinden otomatik hesaplanmaz.</div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-success">Kaydet</button>
            </div>
        </div>
    </form>
  </div>
</div>
@endsection