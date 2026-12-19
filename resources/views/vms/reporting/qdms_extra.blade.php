<div data-extra-row class="border rounded p-2 mb-2">
 <label class="small">İçerik türü</label><select data-extra-kind class="form-select form-select-sm" name="qdms_extras[{{ $extraIndex }}][kind]">
 @foreach(['all'=>'Tüm seçili ANKA içeriği','section'=>'ANKA bölümü (tablo ve grafik dahil)','heading'=>'Yeni başlık','text'=>'Açıklama / metin','table'=>'Yeni tablo'] as $k=>$label)<option value="{{ $k }}" @selected(($extra['kind']??'heading')===$k)>{{ $label }}</option>@endforeach
 </select>
 <label class="small">ANKA bölümü (bölüm seçeneği için)</label><select class="form-select form-select-sm" name="qdms_extras[{{ $extraIndex }}][section]">
 @foreach($sectionLabels as $key=>$label) @if($key!=='cover')<option value="{{ $key }}" @selected(($extra['section']??'')===$key)>{{ $label }}</option>@endif @endforeach
 </select>
 <label class="small">Başlık</label><input class="form-control form-control-sm" name="qdms_extras[{{ $extraIndex }}][title]" maxlength="200" value="{{ $extra['title']??'' }}">
 <label class="small">Metin / tablo (ilk satır sütun başlıkları, hücre ayırıcı |)</label><textarea class="form-control form-control-sm" name="qdms_extras[{{ $extraIndex }}][text]" maxlength="12000" rows="2">{{ $extra['text']??'' }}</textarea>
 <label class="small">Formdaki konum</label><select class="form-select form-select-sm" name="qdms_extras[{{ $extraIndex }}][after]"><option value="250" @selected(($extra['after']??250)===250)>Form içeriğinin sonu</option><option value="-1" @selected(($extra['after']??250)===-1)>Form içeriğinin başı</option>
 @foreach(\App\Services\Vms\ReportQdmsLayout::sourceBlocks($design['qdms']) as $index=>$block)<option value="{{ $index }}" @selected(($extra['after']??250)===$index)>{{ $index+1 }}. {{ $block['label']??$block['text']??$block['type'] }} sonrasında</option>@endforeach
 </select><div class="d-flex gap-1 mt-2"><button type="button" data-extra-action="up" class="btn btn-sm btn-outline-secondary">Yukarı</button><button type="button" data-extra-action="down" class="btn btn-sm btn-outline-secondary">Aşağı</button><button type="button" data-extra-action="remove" class="btn btn-sm btn-outline-danger">Kaldır</button></div>
 </div>
