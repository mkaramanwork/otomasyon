@php
    $editing = isset($order) && $order;
    $initialRows = old('products');
    if ($initialRows === null) {
        $initialRows = $editing
            ? $order->items->map(fn ($item) => [
                'item_id' => $item->id,
                'id' => $item->sales_product_id,
                'stock_card_id' => $item->stock_card_id,
                'stock_label' => $item->stockCard ? $item->stockCard->stock_code.' — '.$item->stockCard->stock_name : '',
                'quantity' => $item->quantity,
                'unit_price_try' => $item->unit_price,
                'unit_price_usd' => $item->unit_price_usd,
                'discount' => $item->discount,
                'status' => $item->status,
            ])->values()->all()
            : [];
    }
    if (!$initialRows) {
        $initialRows = [['id' => '', 'stock_card_id' => '', 'stock_label' => '', 'quantity' => 1, 'unit_price_try' => '', 'unit_price_usd' => '', 'discount' => 0]];
    }
@endphp

@if($errors->any())
    <div class="alert alert-danger">
        <strong>Kaydedilemedi. Aşağıdaki alanları kontrol et:</strong>
        <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<form method="POST" action="{{ $editing ? route('orders.update', $order) : route('orders.store') }}" id="mk-order-form">
    @csrf
    @if($editing) @method('PUT') @endif
    <div class="card shadow-sm mb-3">
        <div class="card-header"><strong>Sipariş / Teklif Bilgileri</strong></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6 position-relative">
                    <label class="form-label">Production Cari Kartı *</label>
                    <input type="hidden" name="production_customer_id" id="mk-production-customer-id" value="{{ old('production_customer_id', $editing ? $order->production_customer_id : '') }}">
                    <input type="search" class="form-control" id="mk-production-customer-search" required autocomplete="off" placeholder="Cari kodu veya adına göre ara..." value="{{ old('production_customer_label', $editing ? ($order->productionCustomer ? $order->productionCustomer->customer_code.' — '.$order->productionCustomer->name : $order->customer_name) : '') }}">
                    <div id="mk-production-customer-results" class="list-group shadow-sm" style="display:none;position:absolute;z-index:1060;left:12px;right:12px;max-height:250px;overflow:auto"></div>
                    <small class="text-muted">Yeni cari: <a href="{{ route('production-customers.create') }}" target="_blank">Cari Kartı Oluştur</a></small>
                </div>
                <div class="col-md-6"><label class="form-label">Müşteri e-posta</label><input type="email" name="customer_email" class="form-control" value="{{ old('customer_email', $editing ? $order->customer_email : '') }}"></div>
                <div class="col-md-4"><label class="form-label">Müşteri sipariş numarası</label><input name="customer_reference" maxlength="120" class="form-control" value="{{ old('customer_reference', $editing ? $order->customer_reference : '') }}"></div>
                <div class="col-md-4"><label class="form-label">Termin tarihi</label><input type="date" name="delivery_date" class="form-control" value="{{ old('delivery_date', $editing ? optional($order->delivery_date)->format('Y-m-d') : '') }}"></div>
                <div class="col-md-4"><label class="form-label">Genel iskonto (%)</label><input type="number" name="global_discount" id="mk-global-discount" class="form-control" min="0" max="100" step="0.01" value="{{ old('global_discount', $editing ? $order->global_discount : 0) }}"></div>
                <div class="col-md-6"><label class="form-label">Tür *</label><select name="type" class="form-select" required><option value="sipariş" @selected(old('type', $editing ? $order->type : 'sipariş') === 'sipariş')>Sipariş</option><option value="teklif" @selected(old('type', $editing ? $order->type : 'sipariş') === 'teklif')>Teklif</option></select></div>
                <div class="col-md-6"><label class="form-label">Durum *</label><select name="status" class="form-select" required>@foreach(['pending'=>'Beklemede','approved'=>'Onaylandı','rejected'=>'Reddedildi'] as $value => $label)<option value="{{ $value }}" @selected(old('status', $editing ? $order->status : 'pending') === $value)>{{ $label }}</option>@endforeach</select></div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header d-flex align-items-center justify-content-between"><strong>Ürün Satırları</strong><button type="button" class="btn btn-sm btn-outline-primary" id="mk-add-item">+ Ürün Ekle</button></div>
        <div class="card-body">
            <p class="text-muted small">Stok kodu veya adıyla arayın. Adet girin. Fiyatı yalnızca bu sipariş için değiştirebilirsiniz. Döviz kuru otomatik hesaplanmaz.</p>
            <div id="mk-order-items"></div>
            <div class="row mt-3"><div class="col-md-6 ms-auto text-end"><div><strong>Hesaplanan toplam (TL):</strong> <span id="mk-total-try">0,00</span></div><div><strong>Hesaplanan toplam (USD):</strong> <span id="mk-total-usd">0,00</span></div><small class="text-muted">Kesin toplam sunucuda tekrar hesaplanır.</small></div></div>
        </div>
    </div>
    <div class="d-flex justify-content-between mb-4"><a href="{{ route('orders.index') }}" class="btn btn-outline-secondary">Listeye Dön</a><button type="submit" class="btn btn-success">{{ $editing ? 'Değişiklikleri Kaydet' : 'Sipariş / Teklif Kaydet' }}</button></div>
</form>

<script>
(function(){
 const input=document.getElementById('mk-production-customer-search'), id=document.getElementById('mk-production-customer-id'), box=document.getElementById('mk-production-customer-results');
 const email=document.querySelector('input[name="customer_email"]');
 const url=@json(route('production-customers.lookup'));
 let timer,controller;
 input.addEventListener('input',()=>{
  id.value=''; clearTimeout(timer); if(controller)controller.abort();box.replaceChildren();box.style.display='none';
  const val=input.value.trim();if(val.length<2)return;
  timer=setTimeout(async()=>{
   controller=new AbortController();
   try{const response=await fetch(url+'?q='+encodeURIComponent(val),{headers:{'Accept':'application/json'},signal:controller.signal});if(!response.ok)throw Error('Arama başarısız');
    const data=await response.json();box.replaceChildren();
    (data.items||[]).forEach(c=>{const el=document.createElement('button');el.type='button';el.className='list-group-item list-group-item-action';el.textContent=c.customer_code+' — '+c.name;el.addEventListener('click',()=>{id.value=c.id;input.value=c.customer_code+' — '+c.name;if(email)email.value=c.email||'';box.style.display='none'});box.append(el)});
    box.style.display=box.childElementCount?'block':'none';
   }catch(e){if(e.name!=='AbortError')console.error(e)}
  },300)
 });
 document.getElementById('mk-order-form').addEventListener('submit',e=>{if(!id.value){e.preventDefault();input.setCustomValidity('Listeden bir cari seçin');input.reportValidity()}else input.setCustomValidity('')});
 input.addEventListener('change',()=>input.setCustomValidity(''));
 document.addEventListener('click',e=>{if(!box.contains(e.target)&&e.target!==input)box.style.display='none'});
})();
</script>
<script>
(function () {
    const startingRows = @json(array_values($initialRows));
    const searchUrl = @json(route('orders.stock-lookup'));
    const list = document.getElementById('mk-order-items');
    const add = document.getElementById('mk-add-item');
    const globalDiscount = document.getElementById('mk-global-discount');
    let nextIndex = 0;
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const num = v => Number.isFinite(Number(v)) ? Number(v) : 0;
    const money = v => num(v).toLocaleString('tr-TR', {minimumFractionDigits:2, maximumFractionDigits:2});
    const activeQueries = new WeakMap();

    function addRow(data = {}) {
        const i = nextIndex++;
        const stock = data.stock_card_id || '';
        const legacy = data.id || '';
        const label = data.stock_label || (legacy ? 'Eski satış ürünü #' + legacy : '');
        const completed = data.status === 'tamamlandı';
        const html = `<div class="border rounded p-3 mb-2 mk-item-row">
          <input type="hidden" name="products[${i}][item_id]" value="${esc(data.item_id || '')}">
          <input type="hidden" class="mk-stock-id" name="products[${i}][stock_card_id]" value="${esc(stock)}">
          <input type="hidden" class="mk-legacy-id" name="products[${i}][id]" value="${esc(legacy)}">
          <div class="row g-2 align-items-end">
            <div class="col-lg-4 position-relative"><label class="form-label">Stok kodu / ürün adı *</label>
              <input type="search" class="form-control mk-stock-search" value="${esc(label)}" placeholder="En az 2 karakter yazın" autocomplete="off" ${completed ? 'readonly' : ''}>
              <div class="list-group mk-stock-results shadow-sm" style="display:none;position:absolute;z-index:1050;left:12px;right:12px;max-height:220px;overflow:auto;"></div>
              <small class="text-muted mk-selected">${stock ? 'Stok kartı #' + esc(stock) + ' seçildi' : legacy ? 'Eski ürün kaydı' : 'Stok kartı seçilmedi'}</small>
            </div>
            <div class="col-lg-2"><label class="form-label">Adet *</label><input class="form-control mk-qty" type="number" name="products[${i}][quantity]" min="1" max="100000000" step="1" required value="${esc(data.quantity ?? 1)}" ${completed ? 'readonly' : ''}></div>
            <div class="col-lg-2"><label class="form-label">TL / adet</label><input class="form-control mk-try" type="number" name="products[${i}][unit_price_try]" min="0" step="0.0001" value="${esc(data.unit_price_try ?? '')}"></div>
            <div class="col-lg-2"><label class="form-label">USD / adet</label><input class="form-control mk-usd" type="number" name="products[${i}][unit_price_usd]" min="0" step="0.0001" value="${esc(data.unit_price_usd ?? '')}"></div>
            <div class="col-lg-1"><label class="form-label">İsk. %</label><input class="form-control mk-discount" type="number" name="products[${i}][discount]" min="0" max="100" step="0.01" value="${esc(data.discount ?? 0)}"></div>
            <div class="col-lg-1"><button type="button" class="btn btn-outline-danger w-100 mk-remove" ${completed ? 'disabled' : ''}>Sil</button></div>
          </div>
        </div>`;
        list.insertAdjacentHTML('beforeend', html);
        attachSearch(list.lastElementChild);
        recalc();
    }

    function attachSearch(row) {
        const input = row.querySelector('.mk-stock-search');
        const results = row.querySelector('.mk-stock-results');
        const stockId = row.querySelector('.mk-stock-id');
        const legacyId = row.querySelector('.mk-legacy-id');
        let timer;
        input.addEventListener('input', function () {
            stockId.value = '';
            legacyId.value = '';
            row.querySelector('.mk-selected').textContent = 'Stok kartı seçilmedi';
            results.style.display = 'none';
            results.replaceChildren();
            clearTimeout(timer);
            if (input.value.trim().length < 2) return;
            const previous = activeQueries.get(row);
            if (previous) previous.abort();
            timer = setTimeout(async () => {
                const controller = new AbortController();
                activeQueries.set(row, controller);
                const searched = input.value.trim();
                try {
                    const response = await fetch(searchUrl + '?q=' + encodeURIComponent(searched), {signal:controller.signal, credentials:'same-origin', headers:{'Accept':'application/json'}});
                    if (!response.ok) throw new Error('Arama başarısız');
                    const data = await response.json();
                    if (input.value.trim() !== searched) return;
                    results.replaceChildren();
                    if (!(data.items || []).length) {
                        const none = document.createElement('div'); none.className = 'list-group-item text-muted'; none.textContent = 'Sonuç bulunamadı'; results.appendChild(none);
                    }
                    (data.items || []).forEach(card => {
                        const button = document.createElement('button');
                        button.type = 'button'; button.className = 'list-group-item list-group-item-action';
                        button.textContent = card.code + ' — ' + card.name + (card.packaging_liters ? ' (' + card.packaging_liters + ' L)' : '');
                        button.addEventListener('click', () => {
                            input.value = card.code + ' — ' + card.name;
                            stockId.value = card.id;
                            legacyId.value = '';
                            row.querySelector('.mk-selected').textContent = 'Stok kodu: ' + card.code;
                            row.querySelector('.mk-try').value = card.currency === 'TRY' ? card.price : '0';
                            row.querySelector('.mk-usd').value = card.currency === 'USD' ? card.price : '0';
                            results.style.display = 'none'; recalc();
                        });
                        results.appendChild(button);
                    });
                    results.style.display = 'block';
                } catch (error) {
                    if (error.name !== 'AbortError') { results.textContent = 'Arama hatası'; results.style.display = 'block'; }
                }
            }, 300);
        });
        input.addEventListener('blur', () => setTimeout(() => results.style.display='none', 200));
    }

    function recalc() {
        let tl = 0, usd = 0;
        list.querySelectorAll('.mk-item-row').forEach(row => {
            const qty = num(row.querySelector('.mk-qty').value);
            const factor = (100 - Math.max(0, Math.min(100, num(row.querySelector('.mk-discount').value)))) / 100;
            tl += qty * num(row.querySelector('.mk-try').value) * factor;
            usd += qty * num(row.querySelector('.mk-usd').value) * factor;
        });
        const disc = (100 - Math.max(0, Math.min(100, num(globalDiscount.value)))) / 100;
        document.getElementById('mk-total-try').textContent = money(tl * disc);
        document.getElementById('mk-total-usd').textContent = money(usd * disc);
    }
    startingRows.forEach(addRow);
    add.addEventListener('click', () => addRow({quantity:1, discount:0}));
    list.addEventListener('input', recalc);
    globalDiscount.addEventListener('input', recalc);
    list.addEventListener('click', event => {
        if (!event.target.classList.contains('mk-remove')) return;
        if (list.querySelectorAll('.mk-item-row').length <= 1) return alert('En az bir sipariş satırı bulunmalı.');
        event.target.closest('.mk-item-row').remove(); recalc();
    });
    document.getElementById('mk-order-form').addEventListener('submit', event => {
        const rows = [...list.querySelectorAll('.mk-item-row')];
        if (rows.some(row => !row.querySelector('.mk-stock-id').value && !row.querySelector('.mk-legacy-id').value)) {
            event.preventDefault(); alert('Her satır için stok kodu ve adıyla arayıp listeden bir kart seçin.');
        }
    });
})();
</script>
