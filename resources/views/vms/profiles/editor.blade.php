<div data-vms-editor class="border rounded p-3 mb-3">
 <div class="d-flex flex-wrap gap-2 align-items-center mb-2"><strong>Hesaplama verileri</strong><button type="button" class="btn btn-sm btn-outline-secondary ms-auto" data-example>Örnek veri yükle</button><button type="button" class="btn btn-sm btn-outline-secondary" data-advanced>Teknik veri (JSON)</button></div>
 <p class="small text-secondary">Excel'den değerleri kopyalayabilirsiniz. Ondalık ayırıcı olarak virgül veya nokta; değerler arasında satır, sekme veya noktalı virgül kullanın.</p>
 <textarea name="input_json" data-json class="form-control font-monospace" rows="8" required>{{ $inputText }}</textarea>
 <div data-fields class="row g-3"></div><div data-error class="text-danger small mt-2" role="alert"></div>
 <script type="application/json" data-spec>{!! json_encode(['example'=>$example,'labels'=>config('vms_ui.labels'),'key'=>$algorithm??''],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) !!}</script>
</div>
