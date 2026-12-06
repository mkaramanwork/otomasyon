@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-end mb-2"><a class="btn btn-outline-primary btn-sm" href="{{ route('qdms.workflow.settings',$system) }}">Onay Akışı / Yetkililer</a></div>
<div class="card"><div class="card-body"><div class="d-flex gap-3 align-items-start flex-wrap">
 @if($logo)<img src="{{route('qdms.systems.logo',$system)}}" alt="KYS Logo" style="max-width:160px;max-height:95px;object-fit:contain">@endif
 <div class="flex-grow-1"><h4>{{$system->name}} <small class="text-muted">({{$system->code}})</small></h4><p>{{ $system->scope }}</p><div>@forelse($system->standards as $standard)<span class="badge bg-primary me-1">{{$standard->code}} {{$standard->edition}}</span>@empty<span class="text-muted">Standart atanmamış</span>@endforelse</div></div>
 <a class="btn btn-outline-secondary" href="{{route('qdms.systems.edit',$system)}}">KYS Ayarları</a>
 </div></div></div>
<div class="row g-3 mt-1">
 @foreach([['types.index','Doküman Türleri','Prosedür, talimat, form, plan'],['templates.index','Şablonlar','Kayıtlı taslak şablonlar'],['documents.index','Dokümanlar','Doküman kayıtları'],['registers.index','Canlı Liste ve Planlar','Operasyonel kayıtlar ve kontrollü sürümler'],['dynamic_lists.create','Veritabanı / JOIN Eşleştirici','İlişkili tablolar ve canlı liste kaynağı'],['control.index','Doküman Kontrol Merkezi','Dağıtım, gözden geçirme, dış kaynaklar, saklama'],['manuals.index','El Kitapları','KEK / LEK derleme'],['reports.document_register','Doküman Listesi Çıktısı','Başlık belirle ve PDF / yazdır'],['audit.index','İşlem Geçmişi','Kim, neyi, ne zaman değiştirdi?']] as $item)
 <div class="col-md-4"><div class="card h-100"><div class="card-body"><h5>{{$item[1]}}</h5><p class="text-muted">{{$item[2]}}</p><a class="btn btn-outline-primary" href="{{route('qdms.'.$item[0],$system)}}">Aç</a></div></div></div>
 @endforeach
 <div class="col-md-4"><div class="card h-100"><div class="card-body"><h5>Canlı Dolu Formlar</h5><p class="text-muted">Yayınlı dinamik form oluşturma ve kayıt yönetimi</p><a class="btn btn-outline-primary" href="{{route('qdms.documents.index',[$system,'section'=>'filled_forms'])}}">Aç</a></div></div></div>
@php
 $qdmsMemberRole = \Illuminate\Support\Facades\DB::table('qdms_members')->where('system_id',$system->id)->where('user_id',auth()->id())->value('role');
 $qdmsManageMembers = (int)$system->owner_user_id === (int)auth()->id() || in_array($qdmsMemberRole,['owner','manager'],true);
@endphp
@if($qdmsManageMembers)
<div class="col-md-4"><div class="card h-100"><div class="card-body"><h5>KYS Üye Yönetimi</h5><p class="text-muted">Üyeler ve rol atamaları</p><a class="btn btn-outline-primary" href="{{route('qdms.members.index',$system)}}">Aç</a></div></div></div>
@endif
</div>
@if((int)$system->owner_user_id===(int)auth()->id())
<details class="card border-danger mt-4"><summary class="card-header text-danger">KYS'yi kullanım dışı bırak</summary><div class="card-body">
<form method="post" action="{{route('qdms.systems.archive',$system)}}" onsubmit="return confirm('Bu KYS arşivlensin mi? Geri yüklenebilir; kayıtlar silinmez.')">@csrf @method('DELETE')
<label class="form-label">Arşiv gerekçesi</label><textarea class="form-control mb-2" name="reason" required minlength="5" maxlength="1000"></textarea>
<label class="form-check mb-2"><input type="checkbox" class="form-check-input" name="confirmed" value="1" required> <span class="form-check-label">KYS erişimlerinin kapanacağını anladım.</span></label>
<button class="btn btn-outline-danger">KYS'yi arşivle</button></form></div></details>
@endif
@endsection
