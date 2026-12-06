@extends('layouts.admin')

@section('title','Laboratuvar Raporlama')

@section('content')
<div class="container">
    <h4>📑 Laboratuvar Raporlama</h4>

    <!-- Tarih Aralığı ve Excel Aktar -->
    <div class="row mb-3">
        <div class="col-md-3">
            <label for="start_date">Başlangıç Tarihi</label>
            <input type="date" id="start_date" name="start_date" class="form-control">
        </div>
        <div class="col-md-3">
            <label for="end_date">Bitiş Tarihi</label>
            <input type="date" id="end_date" name="end_date" class="form-control">
        </div>
        <div class="col-md-3 d-flex align-items-end">
            <form action="{{ route('samples.datetoexcel') }}" method="GET">
                <input type="hidden" id="start_date_input" name="start_date">
                <input type="hidden" id="end_date_input" name="end_date">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-file-excel"></i> Excel’e Aktar
                </button>
            </form>
        </div>
    </div>

    <form method="POST" action="{{ route('samples.reports.bulk-finalize') }}" class="mb-3"
          onsubmit="return confirm('Analizi tamamlanan ve rapor tarihi boş tüm numunelere son analiz tarihi atanacak. Onaylıyor musunuz?');">
        @csrf
        <button type="submit" class="btn btn-primary">
            <i class="fas fa-check-double"></i> Tamamlanan Raporları Güncelle
        </button>
        <small class="text-muted d-block mt-2">Rapor tarihi boş olan ve analizleri tamamlanan tüm numuneler tek tıkla Raporlandı yapilir. Mevcut rapor tarihleri korunur.</small>
    </form>

    <!-- ✅ Analizi Tamamlanan Numuneler -->
    <h5>✔ Analizi Tamamlanan Numuneler</h5>

    <!-- Arama kutusu -->
    <input type="text" id="sampleSearch" class="form-control mb-2" placeholder="Firma, Ürün Adı veya Batch No ile ara...">

    <table class="table table-bordered table-striped" id="samplesTable">
        <thead>
            <tr>
                <th>#</th>
                <th>Firma</th>
                <th>Ürün Adı</th>
                <th>Batch No</th>
                <th>Rapor No</th>
                <th>Rapor Tarihi</th>
                <th>Durum</th>
                <th class="text-center">İşlemler</th>
            </tr>
        </thead>
        <tbody>
            @forelse($samples as $sample)
                @php
                    $total   = $sample->parameters->count();
                    $done    = $sample->parameters->filter(fn ($p) => $p->pivot->result !== null
                        && trim((string) $p->pivot->result) !== ''
                        && $p->pivot->result_date !== null)->count();
                    $percent = $total > 0 ? round(($done / $total) * 100) : 0;
                @endphp
                @if($percent == 100)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $sample->company_name }}</td>
                    <td>{{ $sample->labProduct->product_name ?? '-' }}</td>
                    <td>{{ $sample->batch_no }}</td>
                    <td>{{ $sample->report_no ?? '-' }}</td>
                    <td>{{ $sample->report_date ? $sample->report_date->format('d.m.Y') : '-' }}</td>
                    <td><span class="badge bg-success">Tamamlandı</span></td>
                    <td class="text-center">
                        <!-- Görüntüle -->
                        <a href="{{ route('samples.show',$sample->id) }}" class="btn btn-sm btn-info">
                            <i class="fas fa-eye"></i> Görüntüle
                        </a>

                      @if($sample->report_date)
                            <a href="{{ route('samples.report.preview', $sample->id) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-file-alt"></i> Önizle / PDF
                            </a>
                        @endif

                        <!-- Rapor Yaz Butonları -->
                        @if($sample->report_date)
                            <a href="{{ route('samples.report.generate',['sample'=>$sample->id,'lang'=>'TR']) }}" class="btn btn-sm btn-primary">TR</a>
                            <a href="{{ route('samples.report.generate',['sample'=>$sample->id,'lang'=>'EN']) }}" class="btn btn-sm btn-secondary">EN</a>
                            <a href="{{ route('samples.report.generate',['sample'=>$sample->id,'lang'=>'RU']) }}" class="btn btn-sm btn-dark">RU</a>
                            <!-- Mail Gönder -->
                            <form action="{{ route('samples.sendMail',$sample->id) }}" method="POST" style="display:inline-block;">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-success">
                                    <i class="fas fa-envelope"></i> Mail Gönder
                                </button>
                            </form>
                        @else
                            <span class="badge bg-warning">Önce rapor kaydedilmeli</span>
                        @endif
                    </td>
                </tr>
                @endif
            @empty
                <tr>
                    <td colspan="8" class="text-center">Henüz tamamlanan numune yok.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<!-- ✅ Toast Bildirimi -->
@if(session('success'))
    <div class="alert alert-success mt-3">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger mt-3">{{ session('error') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger mt-3"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<!-- JS: Arama ve Tarih Hidden Input -->
<script>
document.getElementById('sampleSearch').addEventListener('keyup', function() {
    let searchValue = this.value.toLowerCase();
    let rows = document.querySelectorAll('#samplesTable tbody tr');
    rows.forEach(row => {
        let firma   = row.cells[1]?.innerText.toLowerCase();
        let urun    = row.cells[2]?.innerText.toLowerCase();
        let batch   = row.cells[3]?.innerText.toLowerCase();
        if (firma.includes(searchValue) || urun.includes(searchValue) || batch.includes(searchValue)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
});

document.getElementById('start_date').addEventListener('change', function() {
    document.getElementById('start_date_input').value = this.value;
});
document.getElementById('end_date').addEventListener('change', function() {
    document.getElementById('end_date_input').value = this.value;
});
</script>
@endsection
