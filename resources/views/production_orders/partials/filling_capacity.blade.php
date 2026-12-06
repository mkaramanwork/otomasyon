<div class="card border-info mt-3" id="mk-capacity-card">
  <div class="card-header"><strong>Dolum Hatti Yuk ve Kapasite Kontrolu</strong></div>
  <div class="card-body"><div id="mk-capacity-message" class="alert alert-secondary mb-2">Hat ve tarih secildiginde planli yukler gosterilir.</div>
  <div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Gun</th><th>Hat kapasitesi (L)</th><th>Mevcut yuk (L)</th><th>Kalan (L)</th><th>Doluluk</th></tr></thead><tbody id="mk-capacity-days"></tbody></table></div>
  <h6>Secilen hatta planlanmis is emirleri</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Is Emri</th><th>Siparis</th><th>Aralik</th><th>Litre</th><th>Kg</th></tr></thead><tbody id="mk-capacity-orders"></tbody></table></div>
  <div class="small text-muted">Bu planlama raporu, Production Lines icindeki Kapasite (Litre) degerini gunluk planlama limiti olarak kabul eder. Cok gunlu planlarda hacim gunlere esit dagitilir. Sadece tanimli dolum planlari sayilir; tamamlansa da o tarihlerde kullandigi kapasitede kalir.</div>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded',()=>{
  const root=document.getElementById('mk-capacity-card');if(!root)return;
  const line=document.querySelector('[name="filling_line_id"]'),start=document.querySelector('[name="filling_start_at"]'),end=document.querySelector('[name="filling_end_at"]'),qty=document.querySelector('[name="planned_quantity"]')||document.querySelector('[name="filled_quantity"]');
  const host=document.getElementById('mk-capacity-host')||root;const volume=Number(host.dataset.volume||0); const exclude=host.dataset.exclude||'';
  const message=document.getElementById('mk-capacity-message'), days=document.getElementById('mk-capacity-days'),orders=document.getElementById('mk-capacity-orders');
  let n=0;
  const td=(tr,value)=>{const c=document.createElement('td');c.textContent=String(value);tr.appendChild(c)};
  const fmt=n=>Number(n).toLocaleString('tr-TR',{maximumFractionDigits:2});
  async function update(){let token=++n;days.replaceChildren();orders.replaceChildren();if(!line.value||!start.value||!end.value){message.textContent='Dolum hatti ve tarih araligi secin.';return;}
    try{const params=new URLSearchParams({filling_line_id:line.value,filling_start_at:start.value,filling_end_at:end.value});if(exclude)params.set('exclude_order_id',exclude);
      const res=await fetch(@json(route('production_orders.filling-capacity'))+'?'+params,{headers:{'Accept':'application/json'}});const data=await res.json();if(token!==n)return;if(!res.ok)throw new Error(data.message||'Kapasite sorgusu yapilamadi.');
      const count=data.days.length;const newDay=count?((Number(qty?.value)||0)*volume/count):0;let exceeds=false;
      for(const d of data.days){const tr=document.createElement('tr');const remain=d.remaining_litres;td(tr,d.date);td(tr,data.daily_capacity>0?fmt(d.capacity):'TANIMSIZ');td(tr,fmt(d.used_litres));td(tr,remain===null?'-':fmt(remain));td(tr,d.utilization===null?'-':'%'+fmt(d.utilization));days.appendChild(tr);if(remain!==null&&newDay>remain+0.001)exceeds=true;}
      for(const o of data.orders){const tr=document.createElement('tr');[o.batch,o.order,o.start+' - '+o.end,fmt(o.litres),fmt(o.kg)].forEach(v=>td(tr,v));orders.appendChild(tr)}
      message.className='alert mb-2 '+(data.daily_capacity<=0||exceeds?'alert-danger':'alert-info');
      message.textContent=data.daily_capacity<=0?'Hat kapasitesi tanimlanmamis! Uretim Hatlari > Duzenle > Kapasite (Litre) alanini doldurun.':(exceeds?'UYARI: Bu plan secilen gunlerden en az birinde kapasiteyi asiyor. ':'Kapasite uygundur. ')+'Bu plan: '+fmt((Number(qty?.value)||0)*volume)+' L; gunluk '+fmt(newDay)+' L.';
    }catch(e){if(token!==n)return;message.className='alert alert-warning mb-2';message.textContent=e.message}
  }
  [line,start,end,qty].forEach(x=>x&&x.addEventListener('change',update));qty?.addEventListener('input',update);update();
});
</script>
