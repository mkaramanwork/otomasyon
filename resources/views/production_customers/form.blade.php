@extends('layouts.admin')
@section('title', $customer->exists ? 'Cari Düzenle' : 'Yeni Production Cari')
@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="mb-1">{{ $customer->exists ? 'Cari Düzenle — '.$customer->customer_code : 'Yeni Production Cari' }}</h4>
            <div class="text-muted small">Cari kodu sistem tarafından otomatik üretilir (örn. 26-CR0001).</div>
        </div>
        <a href="{{ route('production-customers.index') }}" class="btn btn-outline-secondary">Listeye Dön</a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>Bilgileri kontrol et:</strong>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $customer->exists ? route('production-customers.update', $customer) : route('production-customers.store') }}">
        @csrf
        @if ($customer->exists)
            @method('PUT')
        @endif
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="row g-3">
                    @php
                        $fields = [
                            ['name', 'Cari Adı *', 'text', 255],
                            ['contact_person', 'İlgili Kişi', 'text', 255],
                            ['phone', 'Telefon', 'tel', 50],
                            ['mobile', 'Cep Telefonu', 'tel', 50],
                            ['email', 'E-posta', 'email', 255],
                            ['tax_office', 'Vergi Dairesi', 'text', 255],
                            ['tax_number', 'Vergi Numarası', 'text', 30],
                            ['country', 'Ülke', 'text', 100],
                            ['city', 'Şehir', 'text', 100],
                        ];
                    @endphp
                    @foreach ($fields as $field)
                        <div class="col-md-6">
                            <label for="pc-{{ $field[0] }}" class="form-label">{{ $field[1] }}</label>
                            <input id="pc-{{ $field[0] }}"
                                   class="form-control @error($field[0]) is-invalid @enderror"
                                   type="{{ $field[2] }}"
                                   name="{{ $field[0] }}"
                                   maxlength="{{ $field[3] }}"
                                   value="{{ old($field[0], $customer->{$field[0]}) }}"
                                   {{ $field[0] === 'name' ? 'required' : '' }}>
                        </div>
                    @endforeach
                    <div class="col-md-6">
                        <label class="form-label" for="pc-currency">Para Birimi</label>
                        <select id="pc-currency" class="form-select" name="currency">
                            @foreach (['TRY', 'USD', 'EUR'] as $currency)
                                <option value="{{ $currency }}" {{ old('currency', $customer->currency ?? 'TRY') === $currency ? 'selected' : '' }}>{{ $currency }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="pc-active">Durum</label>
                        @php $active = (string) old('is_active', $customer->exists ? (int) $customer->is_active : 1); @endphp
                        <select id="pc-active" name="is_active" class="form-select">
                            <option value="1" {{ $active === '1' ? 'selected' : '' }}>Aktif</option>
                            <option value="0" {{ $active === '0' ? 'selected' : '' }}>Pasif</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="pc-address">Adres</label>
                        <textarea id="pc-address" class="form-control" name="address" rows="2" maxlength="5000">{{ old('address', $customer->address) }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="pc-notes">Notlar</label>
                        <textarea id="pc-notes" class="form-control" name="notes" rows="2" maxlength="5000">{{ old('notes', $customer->notes) }}</textarea>
                    </div>
                </div>
            </div>
        </div>
        <div class="mt-3 d-flex gap-2">
            <button type="submit" class="btn btn-success">Kaydet</button>
            <a href="{{ route('production-customers.index') }}" class="btn btn-outline-secondary">İptal</a>
        </div>
    </form>
</div>
@endsection
