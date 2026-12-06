
@extends('layouts.admin')

@section('title', 'Fiziksel Reçeteler')

@section('content')

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>Fiziksel Reçeteler</h4>

        <a href="{{ route('physcial_formula.create') }}"
           class="btn btn-primary">
            <i class="fas fa-plus"></i> Yeni Reçete Oluştur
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
                        id="recipeSearch"
                        class="form-control"
                        placeholder="Reçete kodu, formülasyon adı, açıklama veya revizyon ara..."
                        autocomplete="off"
                        oninput="filterRecipes()">
                </div>

                <div class="col-md-4 text-md-right mt-2 mt-md-0">
                    <span id="recipeCount" class="text-muted"></span>
                </div>

            </div>
        </div>

        <div class="card-body">

            <div class="table-responsive">
                <table class="table table-bordered table-striped table-hover"
                       id="recipeTable">

                    <thead class="thead-light">
                        <tr>
                            <th>#</th>
                            <th>Reçete Kodu</th>
                            <th>Formülasyon Adı</th>
                            <th>Açıklama</th>
                            <th>Revizyon</th>
                            <th>Durum</th>
                            <th>İşlemler</th>
                        </tr>
                    </thead>

                    <tbody>
                        @forelse($formulas as $formula)
                            <tr class="recipe-row">

                                <td>{{ $loop->iteration }}</td>

                                <td>
                                    <strong>
                                        {{ $formula->recipe_code ?? '-' }}
                                    </strong>
                                </td>

                                <td>
                                    {{ $formula->formula_name ?? $formula->product_name ?? '-' }}
                                </td>

                                <td>
                                    {{ $formula->description ?? '-' }}
                                </td>

                                <td>
                                    {{ $formula->revision ?? '00' }}
                                </td>

                                <td>
                                    @if($formula->is_active ?? true)
                                        <span class="badge bg-success">
                                            Aktif
                                        </span>
                                    @else
                                        <span class="badge bg-secondary">
                                            Pasif
                                        </span>
                                    @endif
                                </td>

                                <td class="text-nowrap">

                                    <a href="{{ route('physcial_formula.edit', ['physcial_formula' => $formula->id]) }}"
                                       class="btn btn-sm btn-warning">
                                        <i class="fas fa-edit"></i>
                                        Düzenle
                                    </a>

                                    <a href="{{ route('physcial_formula.details', $formula->id) }}"
                                       class="btn btn-sm btn-info">
                                        <i class="fas fa-list"></i>
                                        Detaylar
                                    </a>

                                    <a href="{{ route('physcial_formula.addDetail', $formula->id) }}"
                                       class="btn btn-sm btn-success">
                                        <i class="fas fa-plus"></i>
                                        Malzeme Ekle
                                    </a>

                                    <form action="{{ route('physcial_formula.destroy', ['physcial_formula' => $formula->id]) }}"
                                          method="POST"
                                          class="d-inline"
                                          onsubmit="return confirm('Bu fiziksel reçeteyi silmek istediğinize emin misiniz?')">

                                        @csrf
                                        @method('DELETE')

                                        <button type="submit" class="btn btn-sm btn-danger">
                                            <i class="fas fa-trash"></i>
                                            Sil
                                        </button>
                                    </form>

                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted">
                                    Henüz fiziksel reçete tanımlanmadı.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div id="noRecipeResults"
                 class="alert alert-warning text-center mt-3"
                 style="display:none;">
                Aramanıza uygun fiziksel reçete bulunamadı.
            </div>

        </div>
    </div>
</div>

<script>
function filterRecipes() {

    const input = document.getElementById('recipeSearch');
    const table = document.getElementById('recipeTable');
    const counter = document.getElementById('recipeCount');
    const noResults = document.getElementById('noRecipeResults');

    if (!input || !table) return;

    const query = input.value.toLocaleLowerCase('tr-TR').trim();
    const rows = table.querySelectorAll('tbody tr.recipe-row');

    let visibleCount = 0;

    rows.forEach(function(row) {

        const rowText = row.textContent
            .toLocaleLowerCase('tr-TR')
            .trim();

        const matches = query === '' || rowText.includes(query);

        row.style.display = matches ? '' : 'none';

        if (matches) {
            visibleCount++;
        }
    });

    if (counter) {
        counter.textContent =
            visibleCount + ' / ' + rows.length + ' reçete gösteriliyor';
    }

    if (noResults) {
        noResults.style.display =
            rows.length > 0 && visibleCount === 0
                ? 'block'
                : 'none';
    }
}

document.addEventListener('DOMContentLoaded', filterRecipes);
</script>

@endsection
