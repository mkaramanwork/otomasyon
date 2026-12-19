@extends('vms.workspace.shell')
@section('workspace')
@php
 $statusLabels=['draft'=>'Taslak','submitted'=>'Teknik kontrol bekliyor','reviewed'=>'Onay bekliyor','approved'=>'Onaylı','returned'=>'İade edildi'];
 $decisionLabels=['pending'=>'Henüz değerlendirilmedi','suitable'=>'Uygun','unsuitable'=>'Uygun değil','conditional'=>'Koşullu değerlendirme'];
 $layout=\App\Services\Vms\ReportDesign::clean($design['layout']??[]);
 $sectionLabels=\App\Services\Vms\ReportData::SECTIONS;
 $ordered=array_values(array_unique(array_merge(\App\Services\Vms\ReportData::visibleSections($design),array_keys($sectionLabels))));
@endphp
@if($errors->any())<div class="alert alert-danger" role="alert"><strong>Rapor kaydedilemedi.</strong><ul class="mb-0">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
<div class="card mb-3"><div class="card-body d-flex justify-content-between gap-3 flex-wrap"><div><h2 class="h4 mb-1">{{ $snapshot['title'] }}</h2><span class="badge text-bg-secondary">{{ $design['code'] }} / Rev. {{ $report->revision }}</span> <span>{{ $statusLabels[$report->status]??$report->status }}</span><div class="small text-secondary">{{ \App\Services\Vms\ReportData::KINDS[$design['kind']??'method']??'' }}</div></div><div class="d-flex flex-wrap gap-2 align-items-start"><a class="btn btn-sm btn-outline-primary" href="{{ route('vms.reporting.index') }}">Rapor listesi</a><a class="btn btn-sm btn-outline-primary" href="{{ route('vms.experiments.plan',$study) }}">Deney çalışma alanı</a></div></div></div>
<div class="card mb-3"><div class="card-body">
 @foreach(['anka'=>'ANKA taslağı ile bas','qdms'=>'QDMS ile bas'] as $output=>$label)
 <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
 <strong>{{ $label }}</strong>
 @if($output==='anka'||!empty($design['qdms']))
 <a class="btn btn-sm {{ $mode===$output?'btn-primary':'btn-outline-primary' }}" href="{{ route('vms.reporting.show',['report'=>$report,'mode'=>$output]) }}">Tasarımı düzenle</a>
 <a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="{{ route('vms.reporting.preview',['report'=>$report,'mode'=>$output]) }}">HTML</a>
 @foreach(['pdf'=>'PDF / Yazdır','docx'=>'Word','xlsx'=>'Excel'] as $format=>$name)
 <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="{{ route('vms.reporting.export',['report'=>$report,'format'=>$format,'mode'=>$output]) }}">{{ $name }}</a>
 @endforeach
 @else <span class="text-secondary small">Önce yayınlanmış QDMS dokümanını bağlayın.</span> @endif
 </div>
 @endforeach
 <div class="small text-secondary">Aktif tasarım: {{ $mode==='qdms'?'QDMS':'ANKA' }}. Tasarımlar ayrı, deney verileri ortaktır.</div>
 </div></div>
@if($stale && $report->status!=='approved')
<div class="alert alert-warning">Rapor taslağından sonra deney kaynakları değişti. Güncel sonuçları aktarın; önceki onaylı kayıtlar değişmez.</div>
@endif
<div class="row g-3 mb-3">
 @foreach([['Güncel performans',count(array_filter($snapshot['entries'],fn($e)=>$e['current']))],['Eksik hesaplama',count($assessment['missing'])],['Karşılanmayan kriter',count($assessment['failed'])],['Teknik değerlendirme',count($assessment['unknown'])]] as [$label,$count])
 <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><small class="text-secondary">{{ $label }}</small><div class="h4 mb-0">{{ $count }}</div></div></div></div>
 @endforeach
</div>
<div class="row g-3">
 <div class="col-lg-5">
 <div class="card mb-3"><div class="card-header">QDMS kontrollü doküman</div><div class="card-body">
 @if(!empty($design['qdms']))
 <p class="mb-1"><strong>{{ $design['qdms']['doc_no'] }}</strong> · {{ $design['qdms']['title'] }}</p><p class="small text-secondary">Rev. {{ $design['qdms']['revision'] }} · Sürüm ID {{ $design['qdms']['version_id'] }} · {{ $qdmsCurrent?'Güncel kaynak':'Güncel sürüm değişmiş' }}</p>
 @else
 <p class="text-secondary">Henüz QDMS dokümanı bağlanmadı.</p>
 @endif
 @if($editable)
 <form method="POST" action="{{ route('vms.reporting.bind',$report) }}">@csrf<input type="hidden" name="expected_version" value="{{ $version }}"><label class="form-label">Yayınlanmış dokümanı seç</label><select class="form-select mb-2" name="document_id" required><option value="">Seçiniz</option>@foreach($qdmsDocs as $doc)<option value="{{ $doc->id }}" @selected(($design['qdms']['id']??null)===$doc->id)>{{ $doc->doc_no }} · {{ $doc->title }} · Rev. {{ $doc->current_revision }}</option>@endforeach</select><button class="btn btn-sm btn-outline-primary" @disabled($qdmsDocs->isEmpty())>QDMS revizyonunu bağla</button></form>
 <form class="mt-2" method="POST" action="{{ route('vms.reporting.refresh',$report) }}">@csrf<input type="hidden" name="expected_version" value="{{ $version }}"><button class="btn btn-sm btn-outline-secondary">Güncel deney sonuçlarını aktar</button><div class="small text-secondary mt-1">Kayıtlı sonuçlar ve ham ölçümler rapor taslağına yeniden alınır.</div></form>
 @endif
 </div></div>
 @if($editable)
 <form id="anka-report-design" method="POST" enctype="multipart/form-data" action="{{ route('vms.reporting.save',$report) }}">@csrf @method('PUT')<input type="hidden" name="expected_version" value="{{ $version }}"><input type="hidden" name="output_mode" value="{{ $mode }}">
 <div class="card mb-3"><div class="card-header">Rapor tasarımı ve kurumsal alanlar</div><div class="card-body">
 <label class="form-label">Rapor kodu</label><input class="form-control mb-2" name="code" @readonly($mode==='qdms') value="{{ old('code',$design['code']) }}" required maxlength="100">
 <label class="form-label">Kuruluş / laboratuvar</label><input class="form-control mb-2" name="organization" @readonly($mode==='qdms') value="{{ old('organization',$design['organization']??'') }}" maxlength="200">
 @if($mode==='anka')<label class="form-label">Logo (PNG/JPEG, en fazla 512 KB)</label><input class="form-control mb-2" type="file" name="logo" accept="image/png,image/jpeg">@if(!empty($design['logo']))<div class="form-check"><input class="form-check-input" type="checkbox" name="remove_logo" value="1" id="remove-logo"><label class="form-check-label" for="remove-logo">Mevcut logoyu kaldır</label></div>@endif @endif
 <label class="form-label">Amaç ve kapsam</label><textarea class="form-control mb-2" name="purpose" rows="3" maxlength="5000">{{ old('purpose',$design['purpose']??'') }}</textarea>
 <label class="form-label">Teknik karar</label><select class="form-select mb-2" name="decision">@foreach($decisionLabels as $k=>$label)<option value="{{ $k }}" @selected(old('decision',$design['decision']??'pending')===$k)>{{ $label }}</option>@endforeach</select>
 <label class="form-label">Teknik değerlendirme / gerekçe</label><textarea class="form-control" name="conclusion" rows="5" maxlength="15000">{{ old('conclusion',$design['conclusion']??'') }}</textarea>
 </div></div>
 <div class="card mb-3"><div class="card-header">Sayfa ve rapor biçimi</div><div class="card-body">
<label>Rapor başlığı</label><input class="form-control mb-2" name="layout[title]" value="{{ $layout['title'] }}" @readonly($mode==='qdms')>
@if($mode==='anka')<label>Sayfa yönü</label><select class="form-select mb-2" name="layout[orientation]"><option value="portrait" @selected($layout['orientation']==='portrait')>Dikey</option><option value="landscape" @selected($layout['orientation']==='landscape')>Yatay</option></select>
<label>Yazı tipi</label><select class="form-select mb-2" name="layout[font]">@foreach(['Arial','DejaVu Sans','Times New Roman','Calibri'] as $font)<option @selected($layout['font']===$font)>{{ $font }}</option>@endforeach</select>
<label>Kenar boşluğu (mm)</label><input type="number" min="8" max="30" class="form-control mb-2" name="layout[margin]" value="{{ $layout['margin'] }}">
@endif <label>Ondalık basamak</label><input type="number" min="2" max="12" class="form-control mb-2" name="layout[decimals]" value="{{ $layout['decimals'] }}">
@if($mode==='anka')<label>Alt bilgi</label><input class="form-control mb-2" name="layout[footer]" value="{{ $layout['footer'] }}">
<label>Logo genişliği (px)</label><input type="number" min="40" max="250" class="form-control mb-2" name="layout[logo_width]" value="{{ $layout['logo_width'] }}">
<label>Logo konumu</label><select class="form-select" name="layout[logo_align]">@foreach(['left'=>'Sol','center'=>'Orta','right'=>'Sağ'] as $v=>$l)<option value="{{ $v }}" @selected($layout['logo_align']===$v)>{{ $l }}</option>@endforeach</select>@endif
</div></div><div class="card mb-3"><div class="card-header">Rapor bölümleri ve sıralama</div><div class="card-body" id="report-sections">
 @foreach($ordered as $key)
 @if(isset($sectionLabels[$key]))
 <div class="report-section-row border-bottom py-2" draggable="true" data-section="{{ $key }}"><div class="d-flex align-items-center gap-2"><span title="Sürükle">↕</span><div class="form-check flex-grow-1"><input class="form-check-input" type="checkbox" name="sections[]" id="section-{{ $key }}" value="{{ $key }}" @checked(in_array($key,\App\Services\Vms\ReportData::visibleSections($design),true))><label class="form-check-label" for="section-{{ $key }}">{{ $sectionLabels[$key] }}</label></div><button type="button" class="btn btn-sm btn-outline-secondary report-up">↑</button><button type="button" class="btn btn-sm btn-outline-secondary report-down">↓</button>@if(!in_array($key,\App\Services\Vms\ReportData::REQUIRED,true))<button type="button" class="btn btn-sm btn-outline-danger report-remove" title="Rapordan kaldır">×</button>@endif</div>
 @if($mode==='qdms'&&$key!=='cover')<button type="button" class="btn btn-sm btn-outline-primary mt-1" data-qdms-insert="{{ $key }}">Forma ekle ve kaydet</button>@endif
 <details><summary class="small text-primary">Başlık / biçim / açıklama</summary>
 @php $fmt=$layout['sections'][$key]; @endphp
 <label>Başlık</label><input class="form-control form-control-sm mb-1" name="layout[sections][{{ $key }}][title]" value="{{ $fmt['title'] }}" maxlength="200">
 <div class="row g-1">
 @foreach(['size'=>['Başlık (pt)',10,32],'body_size'=>['Metin (pt)',8,16],'width'=>['Genişlik %',20,100],'chart_width'=>['Grafik %',20,100],'first_column'=>['İlk sütun %',10,60]] as $field=>$spec)
 <div class="col-6"><label class="small">{{ $spec[0] }}</label><input type="number" class="form-control form-control-sm" name="layout[sections][{{ $key }}][{{ $field }}]" value="{{ $fmt[$field] }}" min="{{ $spec[1] }}" max="{{ $spec[2] }}"></div>
 @endforeach
 @foreach(['color'=>'Başlık rengi','background'=>'Arka plan','header_color'=>'Tablo başlığı'] as $field=>$label)
 <div class="col-4"><label class="small">{{ $label }}</label><input type="color" class="form-control form-control-color" name="layout[sections][{{ $key }}][{{ $field }}]" value="{{ $fmt[$field] }}"></div>
 @endforeach
 </div><label>Hizalama</label><select class="form-select form-select-sm" name="layout[sections][{{ $key }}][align]">@foreach(['left'=>'Sol','center'=>'Orta','right'=>'Sağ','justify'=>'İki yana'] as $v=>$l)<option value="{{ $v }}" @selected($fmt['align']===$v)>{{ $l }}</option>@endforeach</select>
 @foreach(['bold'=>'Kalın','italic'=>'İtalik','underline'=>'Altı çizili','border'=>'Tablo kenarlığı','page_break'=>'Yeni sayfada başlat'] as $field=>$label)
 <label class="me-2 small"><input type="hidden" name="layout[sections][{{ $key }}][{{ $field }}]" value="0"><input type="checkbox" name="layout[sections][{{ $key }}][{{ $field }}]" value="1" @checked($fmt[$field])> {{ $label }}</label>
 @endforeach
 <label>Özel açıklama</label><textarea class="form-control form-control-sm" name="layout[sections][{{ $key }}][note]" rows="2">{{ $fmt['note'] }}</textarea></details></div>
 @endif
 @endforeach
 <p class="small text-secondary mt-2 mb-0">Kapak, teknik değerlendirme ve onay bölümleri zorunludur.</p>
 </div></div>
 @if($mode==='qdms'&&!empty($design['qdms']))
 <div class="card mb-3"><div class="card-header">QDMS alan eşleştirmesi</div><div class="card-body">
 @forelse($tokens as $token)
 <label class="form-label">{{ $token }}</label><select class="form-select mb-2" name="mapping[{{ $token }}]"><option value="">Otomatik eşleşme / seç</option>@foreach($fields as $field=>$value)<option value="{{ $field }}" @selected(($design['mapping'][$token]??$token)===$field)>{{ $field }} — {{ \Illuminate\Support\Str::limit(\App\Services\Vms\ReportData::str($value),90) }}</option>@endforeach</select>
 @empty <p class="small text-secondary">Dokümanda desteklenen metin yer tutucusu bulunmadı. Ek içerik alanından ANKA verilerini yerleştirebilirsiniz.</p> @endforelse
 @if(!empty($design['qdms_structured']))
 <hr><h6>QDMS içerik yerleşimi</h6><p class="small text-secondary">Bir QDMS paragrafına veya tablo alanına tüm raporu ya da tek bir ANKA bölümünü bağlayın. Bölüm bir kez yerleştirilir; eşleştirilmemiş bölümler otomatik basılmaz. Değişiklikleri kaydettikten sonra önizleme yenilenir.</p>
 @foreach(\App\Services\Vms\ReportQdmsLayout::slots($design['qdms']) as $slotKey=>$slot)
 <label class="form-label">{{ $slot['label'] }}</label><select class="form-select mb-2" name="qdms_placement[{{ $slotKey }}]"><option value="">Özgün içeriği koru</option><option value="all" @selected(($design['qdms_placement'][$slotKey]??'')==='all')>Tüm seçili ANKA raporu</option>
 @foreach($sectionLabels as $key=>$label)<option value="section:{{ $key }}" @selected(($design['qdms_placement'][$slotKey]??'')==='section:'.$key)>Bölüm — {{ $label }}</option>@endforeach
 @if($slot['type']!=='table') @foreach($fields as $key=>$value)<option value="field:{{ $key }}" @selected(($design['qdms_placement'][$slotKey]??'')==='field:'.$key)>Değer — {{ $key }}</option>@endforeach @endif
 </select>
 @endforeach
 @endif
 <hr><h6>Ek içerik / ANKA verilerini yerleştir</h6>
 <p class="small text-secondary">Kaynak form değişmez. Tüm ANKA içeriği düğmesi kaydeder; tekil alanları düzenledikten sonra Tasarımı kaydet düğmesini kullanın. Ek bloklar doldurulan rapora kaydedilir. Sıra ve konum seçimleriyle yerleştirin; tek tuşla tüm seçili içeriği de ekleyebilirsiniz.</p>
 <div id="qdms-extra-list">
 @foreach($design['qdms_extras']??[] as $extraIndex=>$extra)
 @include('vms.reporting.qdms_extra',['extraIndex'=>$extraIndex,'extra'=>$extra])
 @endforeach
 </div>
 <template id="qdms-extra-template">@include('vms.reporting.qdms_extra',['extraIndex'=>'__INDEX__','extra'=>[]])</template>
 <div class="d-flex flex-wrap gap-2"><button type="button" id="qdms-add-all" class="btn btn-sm btn-primary">ANKA verilerini yerleştir ve kaydet</button><button type="button" id="qdms-add-block" class="btn btn-sm btn-outline-primary">Ek alan ekle</button></div>
 <details><summary>Kaynak doküman metni</summary><pre class="small text-wrap mt-2">{{ $design['template_text']??'' }}</pre></details>
 </div></div>
 @endif
 <button class="btn btn-primary w-100 mb-3">Tasarımı kaydet</button></form>
 @endif
 <div class="card mb-3"><div class="card-header">Teknik onay işlemleri</div><div class="card-body">
 @if($editable)
 <form method="POST" action="{{ route('vms.reporting.transition',$report) }}">@csrf<input type="hidden" name="expected_version" value="{{ $version }}"><input type="hidden" name="action" value="submit"><button class="btn btn-success w-100" @disabled($stale||empty($design['qdms']))>Teknik kontrole gönder</button></form>
 @endif
 @if(($report->status==='submitted'&&$canReview)||($report->status==='reviewed'&&$canApprove)|| (in_array($report->status,['submitted','reviewed'],true)&&($canReview||$canApprove)))
 <form method="POST" action="{{ route('vms.reporting.transition',$report) }}">@csrf<input type="hidden" name="expected_version" value="{{ $version }}"><label class="form-label">Teknik not / iade gerekçesi</label><textarea class="form-control mb-2" name="note" rows="3" required></textarea><div class="d-flex gap-2 flex-wrap">
 @if($report->status==='submitted'&&$canReview)<button class="btn btn-primary" name="action" value="review">Teknik kontrol tamam</button>@endif
 @if($report->status==='reviewed'&&$canApprove)<button class="btn btn-success" name="action" value="approve">Onayla / raporu kilitle</button>@endif
 <button class="btn btn-outline-danger" name="action" value="return">İade et</button></div></form>
 @endif
 @if($report->status==='approved')<p class="mb-2 text-success">Bu rapor revizyonu onaylı ve değiştirilemez.</p><a class="btn btn-outline-primary" href="{{ route('vms.reporting.index') }}">Yeni rapor revizyonu için listeye dön</a>@endif
 <p class="small text-secondary mt-2 mb-0">Teknik onay, rapor kararının onaylanmasıdır; tek başına metot uygunluğu anlamına gelmez.</p>
 </div></div>
 </div>
 <div class="col-lg-7"><div class="card mb-3"><div class="card-header">Rapor önizlemesi — biçim değişiklikleri</div><div class="card-body" id="anka-preview-body" @if($mode==='qdms') data-qdms-structured="1" @endif>
 @if($mode==='qdms'&&!empty($design['qdms_native'])) @include('vms.reporting.qdms_header') @endif
 @include('vms.reporting.blocks',['onlineEditor'=>$editable])
 </div></div></div>
</div>
<script>
(function(){const f=document.getElementById('anka-report-design');if(!f||f.querySelector('[name="output_mode"]').value!=='qdms')return;f.addEventListener('submit',()=>{document.querySelectorAll('#qdms-extra-list [data-extra-row]').forEach((row,i)=>row.querySelectorAll('[name]').forEach(e=>e.name=e.name.replace(/^qdms_extras\[\d+\]/,'qdms_extras['+i+']')));const data={};const roots=['layout','sections','mapping','qdms_placement','qdms_extras'];const entries=Array.from(new FormData(f).entries());for(const [name,value] of entries){const keys=name.match(/[^\[\]]+/g)||[];if(!roots.includes(keys[0]))continue;if(name.endsWith('[]')){(data[keys[0]]??=[]).push(value);continue;}let node=data;for(let i=0;i<keys.length-1;i++){node[keys[i]]??={};node=node[keys[i]];}node[keys[keys.length-1]]=value;}const payload=document.createElement('input');payload.type='hidden';payload.name='qdms_payload';payload.value=JSON.stringify(data);f.appendChild(payload);for(const e of Array.from(f.elements)){if(roots.includes(e.name.split('[')[0]))e.disabled=true;}});})();
(function(){const list=document.getElementById('qdms-extra-list'),tpl=document.getElementById('qdms-extra-template');if(!list||!tpl)return;let seq=0;for(const e of list.querySelectorAll('[name]')){const m=e.name.match(/^qdms_extras\[(\d+)\]/);if(m)seq=Math.max(seq,Number(m[1])+1);}function add(kind,section){if(list.children.length>=80){alert('En fazla 80 ek alan kullanılabilir.');return null;}const row=document.createElement('div');row.innerHTML=tpl.innerHTML.replaceAll('__INDEX__',String(seq++));const el=row.firstElementChild;el.querySelector('[data-extra-kind]').value=kind;if(section)el.querySelector('[name$="[section]"]').value=section;list.appendChild(el);return el;}document.getElementById('qdms-add-all').addEventListener('click',()=>{if(!Array.from(list.querySelectorAll('[data-extra-kind]')).some(e=>e.value==='all'))add('all');document.getElementById('anka-report-design').requestSubmit();});document.getElementById('qdms-add-block').addEventListener('click',()=>add('heading'));document.querySelectorAll('[data-qdms-insert]').forEach(b=>b.addEventListener('click',()=>{const key=b.dataset.qdmsInsert;const checkbox=document.getElementById('section-'+key);if(checkbox)checkbox.checked=true;if(add('section',key))document.getElementById('anka-report-design').requestSubmit();}));list.addEventListener('click',e=>{const b=e.target.closest('button[data-extra-action]');if(!b)return;const row=b.closest('[data-extra-row]');if(b.dataset.extraAction==='remove')row.remove();if(b.dataset.extraAction==='up'&&row.previousElementSibling)list.insertBefore(row,row.previousElementSibling);if(b.dataset.extraAction==='down'&&row.nextElementSibling)list.insertBefore(row.nextElementSibling,row);});})();
(function(){const root=document.getElementById('report-sections');if(!root)return;let dragged=null;root.addEventListener('dragstart',e=>{if(e.target.closest('input,textarea,select,button,details')){e.preventDefault();return;}dragged=e.target.closest('.report-section-row');if(dragged)e.dataTransfer.setData('text/plain',dragged.dataset.section);});root.addEventListener('dragover',e=>{if(dragged)e.preventDefault();});root.addEventListener('drop',e=>{e.preventDefault();const target=e.target.closest('.report-section-row');if(dragged&&target&&target!==dragged){const box=target.getBoundingClientRect();root.insertBefore(dragged,e.clientY<box.top+box.height/2?target:target.nextElementSibling);}dragged=null;});root.addEventListener('dragend',()=>dragged=null);root.addEventListener('click',function(e){const b=e.target.closest('button');if(!b)return;const row=b.closest('.report-section-row');if(!row)return;if(b.classList.contains('report-remove')){row.querySelector('input[name="sections[]"]').checked=false;}if(b.classList.contains('report-up')){const prev=row.previousElementSibling;if(prev&&prev.classList.contains('report-section-row'))root.insertBefore(row,prev);}if(b.classList.contains('report-down')){const next=row.nextElementSibling;if(next&&next.classList.contains('report-section-row'))root.insertBefore(next,row);}});})();
(function(){const form=document.getElementById('anka-report-design'),preview=document.getElementById('anka-preview-body'),root=document.getElementById('report-sections');if(!form||!preview||!root)return;
const controls=()=>Array.from(form.elements).filter(e=>e.name&&e.name.startsWith('layout['));
const values=()=>{const v={};for(const e of controls()){if(e.type==='checkbox'){v[e.name]=e.checked?'1':'0';}else if(e.type!=='hidden'||!(e.name in v))v[e.name]=e.value;}return v;};
function live(){const v=values();for(const row of root.querySelectorAll('.report-section-row')){const k=row.dataset.section,prefix='layout[sections]['+k+'][',get=n=>v[prefix+n+']'];const checked=row.querySelector('input[name="sections[]"]').checked||['cover','evaluation','approval'].includes(k);const parts=Array.from(preview.querySelectorAll('[data-report-section]')).filter(e=>e.dataset.reportSection===k);for(const block of parts){block.hidden=!checked;block.style.width=get('width')+'%';block.style.fontFamily=v['layout[font]'];block.style.fontSize=get('body_size')+'pt';block.style.backgroundColor=get('background');const h=block.querySelector('h3');if(h){if(block.dataset.reportKind==='heading')h.textContent=get('title');h.style.fontSize=(block.dataset.reportKind==='heading'?Number(get('size')):Math.max(10,Number(get('size'))-3))+'pt';h.style.color=get('color');h.style.textAlign=get('align');h.style.fontWeight=get('bold')==='1'?'bold':'normal';h.style.fontStyle=get('italic')==='1'?'italic':'normal';h.style.textDecoration=get('underline')==='1'?'underline':'none';}for(const th of block.querySelectorAll('th'))th.style.backgroundColor=get('header_color');for(const cell of block.querySelectorAll('td,th'))cell.style.border=get('border')==='1'?'1px solid #cbd5e1':'0';for(const img of block.querySelectorAll('img'))img.style.width=get('chart_width')+'%';if(!preview.dataset.qdmsStructured)preview.appendChild(block);}}}
preview.addEventListener('input',e=>{const input=e.target,block=input.closest('[data-edit-id]');if(!block)return;if(input.classList.contains('anka-inline-title')){let h=block.querySelector('h3');if(!h){h=document.createElement('h3');block.insertBefore(h,block.querySelector('.anka-inline-editor').nextSibling);}h.textContent=input.value||input.placeholder;}if(input.classList.contains('anka-inline-header')){const th=block.querySelectorAll('thead th')[Number(input.dataset.column)];if(th)th.textContent=input.value||input.placeholder;}});form.addEventListener('input',live);form.addEventListener('change',live);root.addEventListener('click',()=>requestAnimationFrame(live));root.addEventListener('drop',()=>requestAnimationFrame(live));

})();
</script>
@endsection
