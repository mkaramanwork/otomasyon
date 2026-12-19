@extends('vms.workspace.shell')
@section('workspace')
@include('vms.partials.table-hotfix')
<div class="vms-table-hotfix">
<h2 class="h4">İzlenebilirlik ve Performans Merkezi</h2>
<p class="text-muted">Mevcut kayıtların anlık görünümü. Uyarılar teknik onay veya otomatik yeniden doğrulama kararı değildir. Rapor bilgileri erişim yetkisine göre gösterilir.</p>
<div class="row g-2 mb-3">
@foreach(['Yayındaki metotlar'=>$methods->count(),'Aktif çalışmalar'=>$studies->total(),'Erişilebilir onaylı raporlar'=>$approvedCount,'SPC kartları'=>count($cards),'OOS ölçümleri'=>array_sum(array_column($cards,'oos')),'OOC ölçümleri'=>array_sum(array_column($cards,'ooc')),'Açık SPC alarmları'=>array_sum(array_column($cards,'open'))] as $label=>$value)
<div class="col-6 col-xl-2"><div class="card p-3 mb-0"><small>{{ $label }}</small><strong class="fs-4">{{ $value }}</strong></div></div>
@endforeach
</div>
<div class="card mb-3"><div class="card-header">Çalışma performansı ve yeniden doğrulama</div><div class="card-body">
@forelse($rows as $row)
@php $s=$row['s']; $ev=$row['evaluation']; $d=$row['decision']; @endphp
<details class="border rounded p-3 mb-2"><summary><strong>{{ $s->title }}</strong> · {{ $s->method_snapshot['code']??'—' }} · Rev. {{ $s->method_snapshot['revision']??'—' }} <span class="badge text-bg-{{ $ev['status']==='review'?'warning':'success' }}">{{ $ev['status']==='review'?'İnceleme gerekli':'Rutin takip' }}</span></summary>
<div class="mt-3"><a href="{{ route('vms.studies.show',$s->id) }}">Çalışmayı aç</a> · Güncel metot revizyonu: {{ $row['latest']?->revision??'—' }}</div>
<ul class="mt-2">@forelse($ev['issues'] as $issue)<li>{{ $issue }}</li>@empty<li>İncelenen göstergelerde açık uyarı bulunmadı; teknik uygunluk garantisi değildir.</li>@endforelse</ul>
@foreach(['missing'=>'Eksikler','failed'=>'Karşılanmayan kriterler','unknown'=>'Değerlendirilemeyen kriterler','notes'=>'Teknik notlar'] as $key=>$label)
@if(!empty($row['assessment'][$key]))<details class="mb-2"><summary>{{ $label }} ({{ count($row['assessment'][$key]) }})</summary><ul>@foreach($row['assessment'][$key] as $item)<li>{{ $item }}</li>@endforeach</ul></details>@endif
@endforeach
<div class="mb-2">Raporlar: @forelse($row['reports'] as $p)<a class="me-2" href="{{ route('vms.reporting.show',$p['id']) }}">#{{ $p['id'] }} · {{ $p['status'] }} / {{ $p['decision'] }} / {{ $p['current']?'güncel':'eski kaynak' }}</a>@empty — @endforelse</div>
<div class="mb-2">Bağlı SPC: @forelse($row['linked'] as $c)<a class="me-2" href="{{ route('vms.spc.show',$c['id']) }}">{{ $c['title'] }} ({{ $c['open'] }} açık alarm)</a>@empty — @endforelse</div>
@if($d)<p class="small">Son takip kararı: {{ ['monitor'=>'Takibe devam','investigate'=>'İnceleme','reverify'=>'Yeniden verifikasyon','revalidate'=>'Yeniden validasyon'][$d['decision']??'']??'—' }} · {{ $d['reason']??'' }} · {{ $row['last']->created_at }} · Kullanıcı #{{ $row['last']->actor_id }} @if(($d['fingerprint']??'')!==$row['fingerprint'])<strong class="text-warning">Kaynak değişti; karar yeniden değerlendirilmeli.</strong>@endif</p>@endif
<form method="POST" action="{{ route('vms.trace.decision',$s->id) }}">@csrf<input type="hidden" name="fingerprint" value="{{ $row['fingerprint'] }}"><div class="row g-2"><div class="col-md-4"><label>Takip kararı</label><select class="form-select" name="decision" required><option value="monitor">Takibe devam</option><option value="investigate">İnceleme</option><option value="reverify">Yeniden verifikasyon</option><option value="revalidate">Yeniden validasyon</option></select></div><div class="col-md-8"><label>Karar gerekçesi</label><textarea class="form-control" name="reason" maxlength="4000" required></textarea></div></div><button class="btn btn-outline-primary mt-2">Kararı kaydet</button></form>
</details>
@empty<p>Aktif çalışma bulunamadı.</p>@endforelse
{{ $studies->withQueryString()->links() }}
</div></div>
<details class="card mb-3 vms-disclosure"><summary class="card-header">Güncel yayınlanmış metot revizyonları</summary><div class="table-responsive vms-table-scroll" tabindex="0" role="region" aria-label="Kaydırılabilir kayıt tablosu"><table class="table vms-table table-hover mb-0"><thead><tr><th>Kod</th><th>Metot</th><th>Revizyon</th></tr></thead><tbody>@foreach($methods as $m)<tr><td><a href="{{ route('vms.methods.show',$m->id) }}">{{ $m->code }}</a></td><td>{{ $m->name }}</td><td>{{ $m->revision }}</td></tr>@endforeach</tbody></table></div></details>
<details class="card mb-3 vms-disclosure"><summary class="card-header">SPC izleme</summary><div class="table-responsive vms-table-scroll" tabindex="0" role="region" aria-label="Kaydırılabilir kayıt tablosu"><table class="table vms-table table-hover mb-0"><thead><tr><th>Kart</th><th>Metot</th><th>Kaynak</th><th>Takip</th><th>OOS</th><th>OOC</th><th>Açık alarm</th></tr></thead><tbody>@foreach($cards as $c)<tr><td><a href="{{ route('vms.spc.show',$c['id']) }}">{{ $c['title'] }}</a></td><td>{{ $c['method'] }}</td><td>{{ $c['study_id']?'Çalışma #'.$c['study_id']:'Manuel / bağımsız' }}</td><td>{{ $c['total'] }}</td><td>{{ $c['oos'] }}</td><td>{{ $c['ooc'] }}</td><td>{{ $c['open'] }}</td></tr>@endforeach</tbody></table></div></details>
<details class="card mb-3 vms-disclosure"><summary class="card-header">İşlem geçmişi</summary><div class="card-body"><div class="table-responsive vms-table-scroll" tabindex="0" role="region" aria-label="Kaydırılabilir kayıt tablosu"><table class="table vms-table table-hover mb-0"><thead><tr><th>Tarih</th><th>Kullanıcı ID</th><th>Olay</th><th>Kayıt</th></tr></thead><tbody>@foreach($audit as $a)<tr><td>{{ $a->created_at }}</td><td>{{ $a->actor_id }}</td><td>{{ $a->event }}</td><td>{{ $a->subject }}</td></tr>@endforeach</tbody></table></div>{{ $audit->withQueryString()->links() }}</div></details>
</div>
@endsection
