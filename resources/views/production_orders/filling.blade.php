@extends('layouts.admin')
@section('title','Aktif Dolum')
@section('content')
<div class="container-fluid py-3">
  <h4>Aktif Dolum</h4>
  <p class="text-muted">Farkli dolum adedi girilirse gerekce ile yonetici kararina gonderilir.</p>
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
  <div class="table-responsive">
  <table class="table table-bordered table-hover align-middle">
    <thead class="table-light"><tr><th>Is Emri / Siparis</th><th>Urun / Hat</th><th>Planlanan</th><th>Gerceklesen ve Gerekce</th></tr></thead>
    <tbody>
    @forelse($fillings as $filling)
      @php $order=$filling->productionOrder; $planned=(int)$filling->filled_quantity; @endphp
      <tr>
        <td><strong>{{ $order?->batch_number ?? '-' }}</strong><br><small>{{ $order?->orderItem?->order?->tracking_code ?? '-' }}</small></td>
        <td>{{ $order?->product?->name ?? '-' }}<br><small class="text-muted">{{ $filling->fillingLine?->name ?? '-' }}</small></td>
        <td><strong>{{ number_format($planned,0,',','.') }} adet</strong><br>{{ number_format($planned*(float)$filling->volume,2,',','.') }} L<br>{{ number_format($planned*(float)$filling->volume*(float)$filling->density,2,',','.') }} kg</td>
        <td>
          <form method="POST" action="{{ route('fillings.complete',$filling) }}" class="d-flex flex-column gap-2" onsubmit="return confirm('Dolum sonucunu kaydetmek istiyor musunuz?');">
            @csrf
            <div class="d-flex flex-wrap gap-2 align-items-center">
              <label for="qty-{{ $filling->id }}" class="form-label mb-0">Gerceklesen adet</label>
              <input id="qty-{{ $filling->id }}" type="number" name="filled_quantity" value="{{ old('filled_quantity',$planned) }}" min="0" step="1" required class="form-control" style="max-width:160px" data-plan="{{ $planned }}" oninput="toggleFillingReason(this)">
            </div>
            <div>
              <label for="reason-{{ $filling->id }}" class="form-label mb-1">Fark gerekcesi (eksik/fazla dolumda zorunlu)</label>
              <textarea id="reason-{{ $filling->id }}" name="difference_reason" rows="2" maxlength="1500" class="form-control" placeholder="Ornek: Ambalaj hasari, dolum kaybi, hat durusu">{{ old('difference_reason') }}</textarea>
            </div>
            <button class="btn btn-sm btn-success" type="submit">Sonucu Kaydet / Tamamla</button>
            <small class="text-muted">Planla ayniysa dogrudan kapanir; fark varsa yonetici onayina gider.</small>
          </form>
        </td>
      </tr>
    @empty
      <tr><td colspan="4" class="text-center text-muted py-4">Aktif dolum bulunmuyor. Sapma bildirilen isler Is Emirleri / Yonetici Karari Bekliyor listesindedir.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
</div>
<script>
function toggleFillingReason(input){
  const area=document.getElementById('reason-'+input.id.replace('qty-',''));
  if(area){ area.required=String(input.value)!==String(input.dataset.plan); }
}
document.querySelectorAll('input[data-plan]').forEach(toggleFillingReason);
</script>
@endsection
