@extends('qdms._top')
@section('title','MK QDMS Studio | Onay İş Akışı')
@section('qdms_content')
@php
$cfg = json_decode($workflow->settings ?? 'null',true) ?: [];
$byAction = collect($steps)->keyBy('action_type');
@endphp
<div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">
  <div><h4>Doküman Onay İş Akışı</h4><p class="text-muted mb-0">{{ $system->name }} — Hazırlayan → Kontrol Eden → Onaylayan → Yayınlayan</p></div>
  <a class="btn btn-outline-secondary" href="{{ route('qdms.systems.show',$system) }}">← KYS'ye Dön</a>
</div>
<div class="alert alert-info small">Her adımın yetkilisini seçebilirsiniz. Seçilmezse KYS sahibi veya yönetici rolündeki kullanıcılar bu aşamayı tamamlayabilir. Gerçek kullanımda farklı kişileri atayıp görevler ayrılığını etkinleştirin. Buradaki onay işlem kaydıdır; nitelikli elektronik imza yerine geçmez.</div>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ route('qdms.workflow.update',$system) }}" class="card"><div class="card-body">
@csrf @method('PUT')
<div class="row g-3">
  <div class="col-md-3"><div class="p-3 border rounded bg-light h-100"><strong>1. Hazırlayan</strong><p class="small mb-0 mt-2">Doküman taslağını hazırlayan yetkili editör kontrol aşamasına gönderir.</p></div></div>
  @foreach(['review'=>'2. Kontrol Eden','approve'=>'3. Onaylayan','publish'=>'4. Yayınlayan'] as $action => $label)
    @php
      $config = json_decode($byAction->get($action)?->assignee_config ?? 'null',true) ?: [];
      $selected = old($action.'_user_id', $config['user_id'] ?? '');
    @endphp
    <div class="col-md-3"><label class="form-label fw-semibold">{{ $label }}</label><select class="form-select" name="{{ $action }}_user_id"><option value="">KYS sahibi / yöneticiler</option>
      @foreach($users as $user)<option value="{{ $user->id }}" @selected((string)$selected === (string)$user->id)>{{ $user->name }}</option>@endforeach
    </select><div class="form-text">İstenirse kullanıcıya özel atanır.</div></div>
  @endforeach
</div>
<hr>
<label class="form-check"><input class="form-check-input" type="checkbox" name="separation_enabled" value="1" @checked(old('separation_enabled',$cfg['separation_enabled']??false))><span class="form-check-label">Görevler ayrılığı: hazırlayan kendi belgesini kontrol/onay/yayın yapamasın; kontrol eden aynı sürümü onaylamasın, onaylayan yayınlamasın.</span></label>
<div class="small text-warning mt-2">Yerelde tek kullanıcıyla tüm adımları deniyorsanız bu seçeneği şimdilik kapalı tutabilirsiniz. Gerçek kullanım öncesinde farklı yetkililer tanımlayın.</div>
<div class="d-flex justify-content-end mt-4"><button class="btn btn-primary">Akış Ayarlarını Kaydet</button></div>
</div></form>
@endsection
