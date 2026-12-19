<div class="anka-budget" data-readonly="{{ $ro?'1':'0' }}" data-sources="{{ json_encode($uncertaintySources??[],JSON_THROW_ON_ERROR) }}">
<textarea class="form-control anka-budget-json" name="extras[{{ $eid }}][{{ $field }}]" rows="3" @readonly($ro)>{{ $data['extras'][$eid][$field]??json_encode($step['budget_template']??[],JSON_THROW_ON_ERROR) }}</textarea>
<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Dahil et</th><th>Bileşen</th><th>Belirsizlik kaynağı</th><th>Kayıt seç</th><th>Değer</th><th>n / k</th><th class="anka-tech">Tip</th><th class="anka-tech">Dağılım</th><th class="anka-tech">Duyarlılık</th><th class="anka-tech">df</th><th></th></tr></thead><tbody></tbody></table></div>
@if(!$ro)
<button type="button" class="btn btn-outline-primary btn-sm anka-add">+ Bileşen ekle</button>
@endif
<small class="text-secondary d-block">Kaynağı seçin; ANKA uygun hesaplama alanlarını önerir.</small>
</div>
