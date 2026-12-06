@extends('layouts.admin')
@section('title', 'Doküman Yönetimi')
@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h4 class="mb-1">Doküman Kontrol</h4>
            <p class="text-muted mb-0">Güncel dokümanlar ve arşiv kayıtları ayrı görüntülenir. Arşivleme kalıcı silme değildir.</p>
        </div>
        <a href="{{ route('documents.create') }}" class="btn btn-primary">+ Doküman Ekle</a>
    </div>

    @foreach(['success' => 'success', 'warning' => 'warning', 'error' => 'danger'] as $flash => $style)
        @if(session($flash))
            <div class="alert alert-{{ $style }}" role="alert">{{ session($flash) }}</div>
        @endif
    @endforeach
    @if($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="d-flex gap-2 mb-3 flex-wrap" role="navigation" aria-label="Doküman görünümü">
        <a href="{{ route('documents.index', ['view' => 'guncel']) }}"
           class="btn {{ $view === 'guncel' ? 'btn-primary' : 'btn-outline-primary' }}">
            Güncel Dokümanlar <span class="badge bg-light text-dark">{{ $counts['guncel'] ?? 0 }}</span>
        </a>
        <a href="{{ route('documents.index', ['view' => 'arsiv']) }}"
           class="btn {{ $view === 'arsiv' ? 'btn-secondary' : 'btn-outline-secondary' }}">
            Arşiv <span class="badge bg-light text-dark">{{ $counts['arsiv'] ?? 0 }}</span>
        </a>
    </div>

    @if($view === 'arsiv')
        <div class="alert alert-info">
            Bu bölümdeki dokümanlar ve tüm revizyon dosyaları korunur.
            Geri almak için <strong>Güncelle</strong> ekranından durumu <strong>Güncel</strong> seçip kaydedin.
            Yeniden yürürlüğe alma öncesinde dokümanın geçerliliğini ayrıca kontrol edin.
        </div>
    @endif

    <div class="table-responsive">
      <table class="table table-bordered table-hover align-middle">
        <thead class="table-light">
          <tr>
            <th>Doküman No</th><th>Adı</th><th>Revizyon</th><th>Yayın Tarihi</th>
            <th>Son Revizyon</th><th>Gözden Geçirme</th><th>Durum</th><th>Dosya</th><th>İşlemler</th>
          </tr>
        </thead>
        <tbody>
          @forelse($documents as $doc)
          <tr>
            <td>{{ $doc->doc_no }}</td>
            <td>{{ $doc->title }}</td>
            <td>R{{ $doc->revision_no }}</td>
            <td>{{ $doc->publish_date }}</td>
            <td>{{ $doc->last_revision_date ?? '—' }}</td>
            <td>{{ $doc->review_date ?? '—' }}</td>
            <td><span class="badge {{ $doc->status === 'guncel' ? 'bg-success' : 'bg-secondary' }}">{{ $doc->status === 'guncel' ? 'Güncel' : 'Arşiv' }}</span></td>
            <td>
              @if($doc->latestRevision)
                @if(\Illuminate\Support\Facades\Route::has('documents.file.view'))
                    <a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener noreferrer"
                       href="{{ route('documents.file.view', $doc->id) }}">Dosyayı Aç</a>
                @else
                    <span class="text-muted" title="Kontrollü dosya görüntüleme route'u tanımlı değil">Dosya bağlantısı yapılandırılmadı</span>
                @endif
              @else
                <span class="text-muted">Dosya yok</span>
              @endif
            </td>
            <td>
              <div class="d-flex gap-1 flex-wrap">
                <a class="btn btn-sm btn-info" href="{{ route('documents.show', $doc->id) }}">Detay</a>
                <a class="btn btn-sm btn-warning" href="{{ route('documents.edit', $doc->id) }}">{{ $view === 'arsiv' ? 'Geri Yükle / Düzenle' : 'Güncelle' }}</a>
                @if($view === 'guncel')
                  <form method="POST" action="{{ route('documents.destroy', $doc->id) }}" class="d-inline"
                        onsubmit="return confirm('Bu doküman arşive alınacak. Revizyon geçmişi ve dosyalar korunacak. Devam edilsin mi?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-secondary">Arşive Al</button>
                  </form>
                @endif
              </div>
            </td>
          </tr>
          @empty
          <tr><td colspan="9" class="text-center text-muted py-4">{{ $view === 'arsiv' ? 'Arşivde doküman bulunmuyor.' : 'Güncel doküman bulunmuyor.' }}</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
</div>
@endsection
