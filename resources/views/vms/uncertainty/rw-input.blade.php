@php $sf=$field==='u_rw'?'source_rw':'source_bias'; @endphp
<div class="anka-nord"><input class="form-control" name="extras[{{ $eid }}][{{ $field }}]" value="{{ $data['extras'][$eid][$field]??'' }}" @readonly($ro) inputmode="decimal">
<label class="form-label small mt-1">Kayıtlı sonuçtan aktar (isteğe bağlı)</label><select class="form-select form-select-sm anka-source" name="extras[{{ $eid }}][{{ $sf }}]" @disabled($ro)><option value="">Manuel değer</option>
@foreach($uncertaintySources??[] as $source)
@if($source['metric']===($field==='u_rw'?'sd_intermediate':'u_bias'))
<option value="{{ $source['id'] }}" @selected(($data['extras'][$eid][$sf]??'')===$source['id'])>{{ $source['label'] }} = {{ $source['value'] }}</option>
@endif
@endforeach
@if(!empty($data['extras'][$eid][$sf])&&!isset($uncertaintySources[$data['extras'][$eid][$sf]]))
<option value="{{ $data['extras'][$eid][$sf] }}" selected>Eski kaynak — yeniden seçin</option>
@endif
</select>
@if($field==='u_bias')
<small class="text-secondary">Tek referans için √(bias² + u(bias)²); çoklu CRM / PT değerlendirmesinde uygun u_bias değerini manuel girin.</small>
@endif
</div>
