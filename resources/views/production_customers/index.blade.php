@extends('layouts.admin')
@section('title','Production Cari Kartları')
@section('content')
<div class="container-fluid py-3">
 <div class="d-flex justify-content-between align-items-center mb-3"><h4>Production Cari Kartları</h4><div><a class="btn btn-outline-secondary" href="{{ route('orders.index') }}">Siparişler</a> <a class="btn btn-primary" href="{{ route('production-customers.create') }}">+ Yeni Cari</a></div></div>
 @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
 <form class="d-flex gap-2 mb-3" method="GET"><input name="q" class="form-control" placeholder="Cari kodu, unvan veya ilgili kişi" value="{{ request('q') }}"><select class="form-select" name="status" style="max-width:180px"><option value="">Tümü</option><option value="active" @selected(request('status')==='active')>Aktif</option><option value="inactive" @selected(request('status')==='inactive')>Pasif</option></select><button class="btn btn-primary">Ara</button></form>
 <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Cari Kodu</th><th>Cari Adı</th><th>İlgili</th><th>Telefon</th><th>E-posta</th><th>Durum</th><th>Sipariş</th><th>İşlem</th></tr></thead><tbody>
 @forelse($customers as $c)<tr><td><strong>{{ $c->customer_code }}</strong></td><td>{{ $c->name }}</td><td>{{ $c->contact_person ?: '—' }}</td><td>{{ $c->phone ?: '—' }}</td><td>{{ $c->email ?: '—' }}</td><td>{{ $c->is_active ? 'Aktif':'Pasif' }}</td><td>{{ $c->orders_count }}</td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('production-customers.show',$c) }}">Görüntüle</a> <a class="btn btn-sm btn-outline-secondary" href="{{ route('production-customers.edit',$c) }}">Düzenle</a></td></tr>
 @empty<tr><td colspan="8" class="text-center py-4">Henüz cari kaydı bulunmuyor.</td></tr>@endforelse</tbody></table></div></div><div class="mt-3">{{ $customers->links() }}</div>
</div>
@endsection
