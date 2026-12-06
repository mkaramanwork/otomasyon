@extends('qdms._top')
@section('qdms_content')
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><div><h4 class="mb-1">{{$register->title}}</h4><div class="small text-muted">{{$register->type_code==='PL'?'Plan':'Liste'}} · {{$register->code}} · {{$entries->count()}} satır</div></div>
<a href="{{route('qdms.registers.index',$system)}}" class="btn btn-outline-secondary">Liste ve Planlar</a></div>
<?php if (session('success')): ?><div class="alert alert-success">{{session('success')}}</div><?php endif; ?>
<?php if ($errors->any()): ?><div class="alert alert-danger"><?php foreach ($errors->all() as $error): ?><div>{{$error}}</div><?php endforeach; ?></div><?php endif; ?>
<div class="alert {{$isChanged?'alert-warning':'alert-light border'}} small">
<?php if ($snapshot): ?>Kontrollü doküman: <a href="{{route('qdms.documents.show',[$system,$snapshot])}}">{{$snapshot->doc_no}}</a>
({{\App\Support\QdmsUi::status($snapshot->status)}}). {{ $isChanged ? 'Canlı kayıt değişmiş; yayınlı doküman sürümü değişmedi.' : 'Kayıtlar son taslak anlık görüntüsüyle eşleşiyor.' }}
<?php else: ?>
Kontrollü doküman henüz oluşturulmadı. İstersen aşağıdaki kayıtları Dokümanlar bölümündeki şablonlara da bağlayabilirsin.
<?php endif; ?>
</div>
<?php if (($register->source_key??'manual')==='qdms_documents' && $canEdit): ?>
<div class="card mb-3"><div class="card-body"><strong>Yayınlı Doküman Ana Listesi</strong><div class="form-text mb-2">Yalnızca yayınlı doküman sürümlerinden otomatik yenilenir.</div>
<form method="post" action="{{route('qdms.registers.sync',[$system,$register->id])}}">@csrf
<div class="d-flex flex-wrap gap-2"><input name="reason" class="form-control" style="max-width:480px" required minlength="8" placeholder="Yenileme gerekçesi"><button class="btn btn-outline-primary">Dokümanlardan Yenile</button></div></form></div></div>
<?php endif; ?>
<?php if ($canEdit && ($register->source_key??'manual')==='manual'): ?>
<div class="card mb-3" id="qdms-v23-grid-panel"><div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between"><strong>Günlük Çalışma Tablosu</strong><div class="d-flex gap-2">
<button type="button" id="qdms-v23-add-row" class="btn btn-sm btn-outline-primary">+ Satır Ekle</button>
<button type="button" id="qdms-v23-toggle-columns" class="btn btn-sm btn-outline-secondary">Sütunları Düzenle</button>
</div></div><div class="card-body">
<form id="qdms-v23-grid-form" method="post" action="{{route('qdms.registers.grid.save',[$system,$register->id])}}">@csrf
<input type="hidden" name="rows_json" id="qdms-v23-grid-json">
<div class="table-responsive"><table class="table table-sm table-bordered align-middle" id="qdms-v23-grid"><thead><tr><th style="width:40px">↕</th>
<?php foreach ($columns as $col): ?><th style="min-width:130px">{{$col}}</th><?php endforeach; ?>
<th style="width:100px">İşlem</th></tr></thead><tbody>
<?php foreach ($entries as $entry): ?>
<?php $values=json_decode($entry->row_data,true)?:[]; ?>
<tr draggable="true" data-id="{{$entry->id}}"><td class="text-center"><span class="btn btn-sm btn-light qdms-v23-row-handle" title="Satırı sürükleyin">↕</span></td>
<?php foreach ($columns as $i=>$col): ?><td><input class="form-control form-control-sm" data-cell="1" value="{{$values[$i]??''}}" maxlength="1500" aria-label="{{$col}}"></td><?php endforeach; ?>
<td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row="1">Kaldır</button></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<label class="form-label small fw-semibold">Kaydetme / değiştirme gerekçesi</label><input name="reason" class="form-control mb-2" maxlength="1000" minlength="8" required placeholder="Günlük liste / plan kontrolü ve güncelleme">
<button type="submit" class="btn btn-primary">Tabloyu Kaydet</button>
</form>
<details class="card mt-3"><summary class="card-header" role="button">Basit Satır Ekle (JavaScript olmadan da çalışır)</summary>
<div class="card-body"><form method="post" action="{{route('qdms.registers.rows.add',[$system,$register->id])}}">@csrf
<div class="row g-2"><?php foreach ($columns as $i=>$col): ?>
<div class="col-sm-6"><label class="form-label small">{{$col}}</label><input class="form-control form-control-sm" name="values[{{$i}}]" maxlength="1500" value="{{old('values.'.$i)}}"></div>
<?php endforeach; ?></div><button class="btn btn-primary mt-3" type="submit">Satırı Kaydet</button></form>
</div></details>
<div class="card mt-3" id="qdms-v23-columns-panel" hidden><div class="card-header"><strong>Sütun Tasarımcısı</strong></div><div class="card-body">
<form id="qdms-v23-columns-form" method="post" action="{{route('qdms.registers.columns.save',[$system,$register->id])}}">@csrf @method('PUT')
<input type="hidden" name="columns_json" id="qdms-v23-columns-json"><div id="qdms-v23-column-inputs" class="vstack gap-2"></div>
<button type="button" id="qdms-v23-add-column" class="btn btn-sm btn-outline-primary mt-2">+ Sütun Ekle</button>
<label class="form-label small d-block mt-3">Değişiklik gerekçesi</label><input class="form-control mb-2" name="reason" required minlength="8" maxlength="1000" placeholder="Sütun yapısı güncellendi">
<button class="btn btn-primary" type="submit">Sütunları Kaydet</button></form>
<div class="form-text mt-2">Sütun silme veya yer değiştirme günlük kayıtları etkiler, onaylı eski doküman sürümlerini etkilemez.</div>
</div></div>
</div></div>
<?php else: ?>
<div class="card mb-3"><div class="card-header">Kayıtlar</div><div class="table-responsive"><table class="table table-sm table-bordered mb-0"><thead><tr><?php foreach ($columns as $col): ?><th>{{$col}}</th><?php endforeach; ?></tr></thead><tbody>
<?php if ($entries->count()): foreach ($entries as $entry): ?><?php $values=json_decode($entry->row_data,true)?:[]; ?>
<tr><?php foreach ($columns as $i=>$col): ?><td>{{$values[$i]??''}}</td><?php endforeach; ?></tr>
<?php endforeach; else: ?><tr><td colspan="{{count($columns)}}">Kayıt yok.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php if ($canEdit): ?>
<div class="card mb-3"><div class="card-header">Kontrollü Doküman Taslağı</div><div class="card-body">
<p class="small text-muted">Bu işlem liste veya planın mevcut satırlarını yeni bir doküman taslağına kopyalar. Onay/yayın için Dokümanlar bölümüne yönlendirir.</p>
<?php if ($snapshot && $snapshot->status!=='draft'): ?>
<div class="alert alert-warning">Kontrollü belge artık taslak değil. <a href="{{route('qdms.documents.show',[$system,$snapshot])}}">Dokümana gidip Yeni Revizyon Başlatın</a>; ardından burada yeni görüntü oluşturun.</div>
<?php else: ?>
<form method="post" action="{{route('qdms.registers.snapshot',[$system,$register->id])}}">@csrf
<div class="row g-2"><div class="col-md-4"><label class="form-label">Doküman No</label><input name="doc_no" class="form-control" required maxlength="100" value="{{old('doc_no',$snapshot?->doc_no ?? ($register->type_code.'-001'))}}" <?php if ($snapshot): ?>readonly<?php endif; ?>></div>
<div class="col-md-8"><label class="form-label">Taslak oluşturma gerekçesi</label><input name="reason" class="form-control" required minlength="8" maxlength="1000" placeholder="Liste veya planın kontrollü sürümü hazırlanıyor"></div></div>
<button class="btn btn-success mt-2">Kontrollü Taslak Oluştur</button></form>
<?php endif; ?></div></div>
<?php endif; ?>
<?php if ($canEdit): ?><details class="card border-danger"><summary class="card-header text-danger">Liste/planı kullanım dışı bırak</summary><div class="card-body"><form method="post" action="{{route('qdms.registers.archive',[$system,$register->id])}}">@csrf @method('DELETE')<input name="reason" class="form-control mb-2" required minlength="5" maxlength="1000" placeholder="Arşiv gerekçesi"><button class="btn btn-outline-danger">Arşivle</button></form></div></details><?php endif; ?>
<script type="application/json" id="qdms-v23-columns-data">{!!json_encode($columns,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)!!}</script>
<script src="{{asset('assets/qdms/qdms-v23-grid.js')}}?v=243"></script>
@endsection
