@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between align-items-center flex-wrap mb-3 gap-2"><h5 class="mb-0">{{ $system->name }} / ISO/IEC 17025:2017 Kontrol Matrisi</h5><a href="{{route('qdms.control.index',$system)}}" class="btn btn-outline-secondary">Kontrol Merkezi</a></div>
@php
$rows=[
['8.2.4','Dokümantasyon bağlantıları ve el kitapları','El Kitapları / Kaynak sürüm eşleştirmeleri','manuals.index'],
['8.2.5','İlgili dokümana yetkili erişim','KYS üyeliği ve kontrollü dağıtım','control.index'],
['8.3.1','İç ve dış kaynaklı doküman kontrolü','Doküman ve dış kaynak sicili','control.index'],
['8.3.2(a)','Yayımdan önce yetkili onay','Kontrol → Onay → Yayın eylem günlüğü','workflow.settings'],
['8.3.2(b)','Periyodik kontrol ve güncelleme','Gözden geçirme planı ve kararları','control.index'],
['8.3.2(c)','Değişiklik ve revizyon tanımlama','Revizyon numarası, sürüm içeriği ve denetim günlüğü','documents.index'],
['8.3.2(d)','Güncel sürümün kullanım noktalarında bulunması','Dağıtım / teslim teyidi / geri çekme','control.index'],
['8.3.2(e)','Benzersiz doküman tanımlama','KYS bazında benzersiz doküman numarası','documents.index'],
['8.3.2(f)','Geçersiz sürümlerin yanlış kullanımını önleme','Eski sürüm işaretleme, arşiv ve dağıtım geri çekme','documents.index'],
['8.4.1','Okunabilir kalite kayıtları','Denetim ve iş akışı kayıtları','documents.index'],
['8.4.2','Koruma, saklama, erişim ve imha','Saklama planı; fiili yedekleme ayrıca doğrulanmalı','control.index'],
];
@endphp
<div class="row g-3 mb-3">
@foreach([['Aktif doküman',$stats['documents']],['Yayınlı doküman',$stats['published']],['Aktif dağıtım',$stats['distributions']],['Gecikmiş gözden geçirme',$stats['overdue']],['Dış kaynak',$stats['external']],['Saklama sınıfı',$stats['retention']],['Denetim kaydı',$stats['audit']]] as $m)
<div class="col-6 col-lg-3"><div class="card"><div class="card-body py-2"><div class="text-muted small">{{$m[0]}}</div><strong class="fs-4">{{$m[1]}}</strong></div></div></div>
@endforeach</div>
<div class="card"><div class="card-header">Doküman Kontrol Gerekleri ve Sistem Kayıtları</div><div class="table-responsive"><table class="table table-bordered align-middle mb-0"><thead><tr><th>Madde</th><th>Kontrol Konusu</th><th>Kayıt / Ekran</th><th>İşlem</th></tr></thead><tbody>
@foreach($rows as $row)<tr><td><strong>{{$row[0]}}</strong></td><td>{{$row[1]}}</td><td>{{$row[2]}}</td><td><a href="{{route('qdms.'.$row[3],$system)}}" class="btn btn-sm btn-outline-primary">Aç</a></td></tr>@endforeach
</tbody></table></div></div>
<div class="card mt-3"><div class="card-header">Doğrulama Gerektiren Konular</div><div class="card-body"><div class="row g-2"><div class="col-md-6"><label class="d-block"><input type="checkbox"> Yetki matrisi ve görevler ayrılığı doğrulandı</label><label class="d-block"><input type="checkbox"> Yayın ve revizyon örnekleri denetlendi</label><label class="d-block"><input type="checkbox"> Tüm kullanım noktalarında güncel sürüm doğrulandı</label></div><div class="col-md-6"><label class="d-block"><input type="checkbox"> Gerçek yedekleme ve geri yükleme denendi</label><label class="d-block"><input type="checkbox"> Mevzuat / sözleşme saklama süreleri onaylandı</label><label class="d-block"><input type="checkbox"> Dış kaynak belgelerin sürümleri doğrulandı</label></div></div>
</div></div>
@endsection
