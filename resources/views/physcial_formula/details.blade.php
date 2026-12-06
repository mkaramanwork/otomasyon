@extends('layouts.admin')
@section('title', 'Reçete Detayları')

@section('content')
<div class="container">
  <h4 class="mb-4">Reçete: {{ $formula->formula_name ?: $formula->product_name }} <small class="text-muted">({{ $formula->recipe_code }})</small></h4>

  <a href="{{ route('physcial_formula.addDetail', $formula->id) }}" class="btn btn-primary mb-3">Yeni Parametre Ekle</a>

  @if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif

  <table class="table table-bordered table-striped">
    <thead class="table-light">
      <tr>
        <th>#</th>
        <th>Stok Kodu / Malzeme</th>
        <th>Parametre</th>
        <th>Grup</th><th>Miktar</th>
      </tr>
    </thead>
    <tbody>
      @forelse($details as $detail)
        <tr>
          <td>{{ $loop->iteration }}</td>
          <td>{{ $detail->parameter?->stock_code ?: "KODSUZ" }} - {{ $detail->parameter?->name ?? "Silinen malzeme" }}</td>
          <td>{{ $detail->parameter?->name ?? "Silinmiş malzeme" }}</td>
          <td>{{ $detail->parameter?->group ?? "-" }}</td><td>{{ number_format($detail->quantity,3,",",".") }} {{ $detail->parameter?->unit ?? "" }}</td>
        </tr>
      @empty
        <tr>
          <td colspan="5" class="text-center text-muted">Henüz parametre eklenmedi.</td>
        </tr>
      @endforelse
    </tbody>
  </table>

  <a href="{{ route('physcial_formula.index') }}" class="btn btn-secondary mt-3">Reçetelere Dön</a>
</div>
@endsection