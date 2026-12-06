
@extends('layouts.admin')

@section('title', 'Fiziksel Parametreler')

@section('content')

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>Fiziksel Parametreler</h4>

        <a href="{{ route('physical_parameter.create') }}"
           class="btn btn-primary">
            <i class="fas fa-plus"></i> Yeni Parametre Ekle
        </a>
    </div>

    {{-- Başarı mesajı --}}
    @if(session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif

    {{-- Hata mesajları --}}
    @if($errors->any())
        <div class="alert alert-danger">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="card">

        <div class="card-header">
            <div class="row align-items-center">

                <div class="col-md-8">
                    <input
                        type="search"
                        id="physicalParameterSearch"
                        class="form-control"
                        placeholder="Stok kodu, malzeme adı, grup, açıklama, revizyon ara..."
                        autocomplete="off">
                </div>

                <div class="col-md-4 text-md-right mt-2 mt-md-0">
                    <span id="searchResultCount" class="text-muted"></span>
                </div>

            </div>
        </div>

        <div class="card-body">

            <div class="table-responsive">
                <table class="table table-bordered table-striped table-hover"
                       id="physicalParameterTable">

                    <thead class="thead-light">
                        <tr>
                            <th>#</th>
                            <th>Stok Kodu</th>
                            <th>Malzeme Adı</th>
                            <th>Grup</th>
                            <th>Açıklama</th>
                            <th>Revizyon</th>
                            <th>Durum</th>
                            <th>İşlemler</th>
                        </tr>
                    </thead>

                    <tbody>
                        @forelse($parameters as $parameter)
                            <tr class="parameter-row">
                                <td>{{ $loop->iteration }}</td>

                                <td>
                                    <strong>
                                        {{ $parameter->stock_code ?? '-' }}
                                    </strong>
                                </td>

                                <td>{{ $parameter->name }}</td>

                                <td>{{ $parameter->group }}</td>

                                <td>{{ $parameter->description ?? '-' }}</td>

                                <td>{{ $parameter->revision ?? '00' }}</td>

                                <td>
                                    @if($parameter->is_active ?? true)
                                        <span class="badge bg-success">
                                            Aktif
                                        </span>
                                    @else
                                        <span class="badge bg-secondary">
                                            Pasif
                                        </span>
                                    @endif
                                </td>

                                <td>
                                    <a href="{{ route('physical_parameter.edit', $parameter->id) }}"
                                       class="btn btn-sm btn-warning">
                                        Düzenle
                                    </a>

                                    <form
                                        action="{{ route('physical_parameter.destroy', $parameter->id) }}"
                                        method="POST"
                                        class="d-inline"
                                        onsubmit="return confirm('Bu fiziksel malzemeyi silmek istediğinize emin misiniz?')">

                                        @csrf
                                        @method('DELETE')

                                        <button type="submit" class="btn btn-sm btn-danger">
                                            Sil
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted">
                                    Kayıtlı fiziksel parametre bulunamadı.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>

                </table>
            </div>

            <div id="noSearchResults"
                 class="alert alert-warning text-center mt-3"
                 style="display:none;">
                Aramanıza uygun kayıt bulunamadı.
            </div>

        </div>
    </div>
</div>

@endsection

@push('javascript')
<script>
(function () {
    function initializePhysicalParameterSearch() {

        const searchInput = document.getElementById('physicalParameterSearch');
        const table = document.getElementById('physicalParameterTable');
        const resultCount = document.getElementById('searchResultCount');
        const noResults = document.getElementById('noSearchResults');

        if (!searchInput || !table) return;

        const rows = Array.from(
            table.querySelectorAll('tbody tr.parameter-row')
        );

        function normalizeText(value) {
            return String(value || '')
                .toLocaleLowerCase('tr-TR')
                .normalize('NFKC')
                .trim();
        }

        function filterRows() {

            const query = normalizeText(searchInput.value);

            let visibleCount = 0;

            rows.forEach(function (row) {

                const rowText = normalizeText(row.textContent);

                const matched = query === '' || rowText.includes(query);

                row.style.display = matched ? '' : 'none';

                if (matched) {
                    visibleCount++;
                }

            });

            if (resultCount) {
                resultCount.textContent =
                    visibleCount + ' / ' + rows.length + ' kayıt gösteriliyor';
            }

            if (noResults) {
                noResults.style.display =
                    query !== '' && visibleCount === 0 && rows.length > 0
                        ? 'block'
                        : 'none';
            }
        }

        searchInput.addEventListener('input', filterRows);

        filterRows();
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            initializePhysicalParameterSearch
        );
    } else {
        initializePhysicalParameterSearch();
    }
})();
</script>
@endpush
