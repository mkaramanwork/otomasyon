(()=>{
 'use strict';
 const panel=document.getElementById('qdms-v23-source-panel');if(!panel)return;
 const dropdown=panel.querySelector('#qdms-v23-source'),cols=panel.querySelector('#qdms-v23-source-columns');
 const info=panel.querySelector('#qdms-v23-source-info'),button=panel.querySelector('#qdms-v23-source-add');
 const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const url=panel.dataset.sourceUrl;let selected=null;
 async function read(key){const q=new URLSearchParams();if(key)q.set('source',key);
   const response=await fetch(url+(q.toString()?'?'+q:''),{credentials:'same-origin',headers:{Accept:'application/json'}});
   if(!response.ok){const body=await response.json().catch(()=>({}));throw Error(body.errors?.content_json?.[0]||body.message||`Kaynak okunamadı: HTTP ${response.status}`);}
   return response.json();}
 async function load(){try{const data=await read();dropdown.innerHTML='<option value="">Veri kaynağı seç</option>';
   for(const x of data.sources||[]){const opt=document.createElement('option');opt.value=x.key;opt.textContent=x.name;dropdown.appendChild(opt);}
   info.textContent='Cihaz kayıtları, tanımlı bir LS/PL kaynağı olarak listede bulunabilir.';
 }catch(e){info.textContent=e.message;}}
 dropdown.addEventListener('change',async()=>{selected=null;cols.replaceChildren();info.textContent='Veri yükleniyor...';if(!dropdown.value)return;
  try{const result=await read(dropdown.value);selected=result;
   cols.innerHTML=result.columns.map((c,i)=>`<label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" value="${i}" checked><span class="form-check-label">${esc(c)}</span></label>`).join('');
   info.textContent=`${result.rows.length} kayıt · ${result.columns.length} sütun. Yalnızca bulunduğun KYS'ye ait veriler gösterilir.`;
  }catch(e){info.textContent=e.message;}});
 function insert(afterId=null){
  if(!selected){info.textContent='Önce veri kaynağı seç.';return;}
  const names=[...cols.querySelectorAll('input:checked')].map(x=>selected.columns[Number(x.value)]).filter(Boolean);
  if(!names.length){info.textContent='En az bir sütun seç.';return;}
  if(!window.QdmsDocumentEditor?.addSourceTable(selected,names,afterId)){
    info.textContent='Önce bir şablon seçip yükle. En fazla 10 sütun veya 250 blok kullanılabilir.';
  } else info.textContent=`${selected.name} tablo bloğu eklendi. Kaydettiğinde veri sunucudan yeniden alınarak sürüme sabitlenecek.`;
 }
 button.addEventListener('click',()=>insert());
 button.addEventListener('dragstart',event=>{if(!selected){event.preventDefault();return;}event.dataTransfer.setData('text/qdms-source',dropdown.value);event.dataTransfer.effectAllowed='copy';});
 const display=document.getElementById('qdms-document-content');
 display?.addEventListener('dragover',e=>{if(e.dataTransfer.types.includes('text/qdms-source'))e.preventDefault();});
 display?.addEventListener('drop',e=>{const key=e.dataTransfer.getData('text/qdms-source');if(!selected||key!==selected.key)return;e.preventDefault();
  insert(e.target.closest('[data-block-id]')?.dataset.blockId||null);
 });
 load();
})();
