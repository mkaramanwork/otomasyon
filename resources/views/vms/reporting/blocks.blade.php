@php $reportLayout=\App\Services\Vms\ReportDesign::clean($design['layout']??[]); @endphp
@if(!empty($design['logo']['data']))
<div style="text-align:{{ $reportLayout['logo_align'] }}"><img class="report-logo" src="data:image/{{ $design['logo']['ext']==='jpg'?'jpeg':'png' }};base64,{{ $design['logo']['data'] }}" alt="Kurumsal logo" style="width:{{ $reportLayout['logo_width'] }}px;max-width:100%;max-height:100px;object-fit:contain;margin-bottom:12px"></div>
@endif
@foreach($blocks as $block)
 @php $fmt=$block['style']??[];$border=($fmt['border']??true)?'1px solid #cbd5e1':'0'; @endphp
 <section data-edit-id="{{ $block['edit_id']??'' }}" data-report-section="{{ $block['section']??'' }}" data-report-kind="{{ $block['kind'] }}" class="report-block mb-2" style="margin-bottom:10px;width:{{ $fmt['width']??100 }}%;font-family:{{ $reportLayout['font'] }};font-size:{{ $fmt['body_size']??10 }}pt;background:{{ $fmt['background']??'#ffffff' }};{{ !empty($block['first'])&&!empty($fmt['page_break'])?'page-break-before:always;':'' }}">
 @if(!empty($onlineEditor)&&!empty($block['edit_id']))
 <details class="anka-inline-editor mb-2"><summary class="small text-primary">Bu alanı düzenle</summary>
 <label class="small">Blok başlığı</label><input form="anka-report-design" class="form-control form-control-sm anka-inline-title" name="layout[edits][{{ $block['edit_id'] }}][title]" maxlength="200" value="{{ $block['edit']['title']??'' }}" placeholder="{{ $block['title'] }}">
 @if($block['kind']==='table')
 <div class="row g-1">@foreach($block['headers'] as $i=>$header)<div class="col-md-6"><label class="small">Sütun {{ $i+1 }}</label><input form="anka-report-design" class="form-control form-control-sm anka-inline-header" data-column="{{ $i }}" name="layout[edits][{{ $block['edit_id'] }}][headers][{{ $i }}]" maxlength="200" value="{{ $block['edit']['headers'][$i]??'' }}" placeholder="{{ $header }}"></div>@endforeach</div>
 @endif
 <label class="small">Rapor açıklaması</label><textarea form="anka-report-design" class="form-control form-control-sm" name="layout[edits][{{ $block['edit_id'] }}][note]" maxlength="5000" rows="2">{{ $block['edit']['note']??'' }}</textarea>
 <p class="small text-secondary mb-0">Ölçüm ve hesaplama değerleri kaynak kaydından gelir; bu editör yalnızca rapor sunumunu değiştirir.</p></details>
 @endif
 @if($block['title']!=='')
 <h3 style="font-size:{{ $block['kind']==='heading'?($fmt['size']??16):max(10,($fmt['size']??16)-3) }}pt;margin:0 0 5px;color:{{ $fmt['color']??'#24364b' }};text-align:{{ $fmt['align']??'left' }};font-weight:{{ ($fmt['bold']??true)?'bold':'normal' }};font-style:{{ !empty($fmt['italic'])?'italic':'normal' }};text-decoration:{{ !empty($fmt['underline'])?'underline':'none' }}">{{ $block['title'] }}</h3>
 @endif
 @if($block['kind']==='text')
 <div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $block['text'] }}</div>
 @elseif($block['kind']==='table')
 <div class="table-responsive"><table class="table table-sm" style="width:100%;border-collapse:collapse;table-layout:auto;font-size:inherit"><thead><tr>@foreach($block['headers'] as $header)<th style="background:{{ $fmt['header_color']??'#e8eff7' }};border:{{ $border }};padding:4px;text-align:left;{{ $loop->first?'width:'.($fmt['first_column']??30).'%':'' }}">{{ $header }}</th>@endforeach</tr></thead><tbody>
 @forelse($block['rows'] as $row)
 <tr>@foreach($row as $value)<td style="border:{{ $border }};padding:4px;overflow-wrap:break-word;white-space:pre-wrap;vertical-align:top">{{ \App\Services\Vms\ReportDesign::display($value,$reportLayout['decimals']) }}</td>@endforeach</tr>
 @empty <tr><td colspan="{{ count($block['headers']) }}" style="padding:4px">Kayıt yok.</td></tr> @endforelse
 </tbody></table></div>
 @elseif($block['kind']==='chart')
 <div style="text-align:{{ $fmt['align']??'left' }}"><img src="data:image/png;base64,{{ base64_encode(\App\Services\Vms\ReportExport::chart($block)) }}" alt="{{ $block['title'] }}" style="max-width:100%;width:{{ $fmt['chart_width']??80 }}%;height:auto"></div>
 @if(!empty($block['labels']))<p style="font-size:9pt">@foreach($block['labels'] as $label){{ $loop->iteration }}. {{ $label }}{{ $loop->last?'':' · ' }}@endforeach</p>@endif
 @if($block['chart']==='scatter' && !empty($block['x']) && !empty($block['y']))<p class="small">X: {{ min($block['x']) }} – {{ max($block['x']) }} · Y: {{ min($block['y']) }} – {{ max($block['y']) }}</p>@endif
 @endif
 </section>
@endforeach
