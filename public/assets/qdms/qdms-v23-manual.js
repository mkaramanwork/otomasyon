(()=>{
 'use strict';
 const form=document.getElementById('qdms-v23-manual-form');if(!form)return;
 const cfg=document.getElementById('qdms-v23-manual-config');
 const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const parse=id=>{try{return JSON.parse(document.getElementById(id)?.textContent||'[]');}catch{return [];}};
 const sources=parse('qdms-v23-manual-sources');
 let rows=parse('qdms-v23-manual-initial'),selectedIndex=null,drag=null;
 if(!Array.isArray(rows))rows=[];
 const list=document.getElementById('qdms-v23-clauses'),data=document.getElementById('qdms-v23-outline-json');
 const selected=()=>selectedIndex===null?null:rows[selectedIndex];
 function capture(){list.querySelectorAll('[data-row]').forEach(card=>{
  const i=Number(card.dataset.row),row=rows[i];if(!row)return;
  for(const key of ['code','title','body','source_id']){
   const input=card.querySelector(`[data-key="${key}"]`);if(input)row[key]=key==='source_id'?(Number(input.value)||null):input.value;
  }
 });}
 function redraw(){
  list.innerHTML=rows.map((r,i)=>`<div class="card" draggable="true" data-row="${i}"><div class="card-body p-2">
    <div class="d-flex gap-1 align-items-center justify-content-between mb-2">
      <strong class="small">${i+1}. Madde</strong>
      <div><button type="button" class="btn btn-sm btn-outline-primary" data-move="up" data-i="${i}" title="Yukarı taşı">↑</button>
      <button type="button" class="btn btn-sm btn-outline-primary" data-move="down" data-i="${i}" title="Aşağı taşı">↓</button>
      <button type="button" class="btn btn-sm btn-outline-danger" data-remove="${i}">Kaldır</button></div>
    </div><div class="row g-2 mb-2"><div class="col-3"><label class="form-label small">Madde Kodu</label><input data-key="code" class="form-control form-control-sm" value="${esc(r.code||'')}" placeholder="8.3.1"></div>
    <div class="col-9"><label class="form-label small">Madde Başlığı</label><input data-key="title" class="form-control form-control-sm" value="${esc(r.title||'')}" placeholder="Dokümanların Kontrolü"></div></div>
    <label class="form-label small">Madde açıklaması (kullanıcı tarafından düzenlenir)</label>
    <textarea data-key="body" rows="4" class="form-control form-control-sm mb-2" placeholder="Buraya kendi metnini yaz veya kaynak prosedürden seçerek aktar.">${esc(r.body||'')}</textarea>
    <div class="d-flex flex-wrap align-items-end gap-2"><label class="small flex-grow-1">Bağlı prosedür
      <select data-key="source_id" class="form-select form-select-sm"><option value="">Kaynak seçilmedi</option>
      ${sources.map(s=>`<option value="${s.id}" ${Number(r.source_id)===s.id?'selected':''}>${esc(s.no)} — ${esc(s.title)}</option>`).join('')}</select></label>
      <button type="button" class="btn btn-sm btn-outline-secondary" data-preview="${i}">Kaynağı Önizle</button>
    </div>
  </div></div>`).join('')||'<div class="alert alert-light border">Henüz madde yok. "+ Madde Ekle" ile başlayın.</div>';
 }
 list.addEventListener('input',capture);
 list.addEventListener('change',capture);
 list.addEventListener('click',async ev=>{
  const remove=ev.target.closest('[data-remove]');
  if(remove){capture();rows.splice(Number(remove.dataset.remove),1);selectedIndex=null;redraw();return;}
  const move=ev.target.closest('[data-move]');
  if(move){capture();const i=Number(move.dataset.i),next=i+(move.dataset.move==='up'?-1:1);if(next<0||next>=rows.length)return;
   [rows[i],rows[next]]=[rows[next],rows[i]];selectedIndex=next;redraw();return;}
  const preview=ev.target.closest('[data-preview]');if(preview){capture();selectedIndex=Number(preview.dataset.preview);await showSource(selected()?.source_id);}
 });
 list.addEventListener('dragstart',e=>{const r=e.target.closest('[data-row]');if(r){drag=Number(r.dataset.row);e.dataTransfer.effectAllowed='move';}});
 list.addEventListener('dragover',e=>{if(drag!==null&&e.target.closest('[data-row]'))e.preventDefault();});
 list.addEventListener('drop',e=>{const item=e.target.closest('[data-row]');if(!item||drag===null)return;e.preventDefault();capture();const dest=Number(item.dataset.row);
  const [r]=rows.splice(drag,1);rows.splice(dest,0,r);selectedIndex=dest;drag=null;redraw();});
 function suggestCode(child=false){
   const prev=child&&selectedIndex!==null?rows[selectedIndex]?.code:rows.at(-1)?.code;
   const seed=String(prev||(child?'8.3':'8.2'));if(!/^\d+(?:\.\d+){0,5}$/.test(seed))return child?'8.3.1':'8.3';
   if(child)return seed.split('.').length<6?seed+'.1':'8.3.1';
   const parts=seed.split('.');parts[parts.length-1]=String(Number(parts[parts.length-1])+1);return parts.join('.');
 }
 document.getElementById('qdms-v23-add-clause').addEventListener('click',()=>{capture();rows.push({code:suggestCode(),title:'Yeni madde',body:'',source_id:null});selectedIndex=rows.length-1;redraw();});
 document.getElementById('qdms-v24-add-subclause')?.addEventListener('click',()=>{capture();const pos=selectedIndex===null?rows.length: selectedIndex+1;rows.splice(pos,0,{code:suggestCode(true),title:'Yeni alt madde',body:'',source_id:null});selectedIndex=pos;redraw();});
 list.addEventListener('focusin',e=>{const card=e.target.closest('[data-row]');if(card)selectedIndex=Number(card.dataset.row);});
 async function showSource(id){
  const box=document.getElementById('qdms-v23-source-preview'),name=document.getElementById('qdms-v23-source-title');
  if(!id){box.textContent='Bu maddeye yayınlı kaynak seçin.';name.textContent='Kaynak seçilmedi';return;}
  box.textContent='Kaynak açılıyor…';try{
    const response=await fetch(cfg.dataset.sourcePattern.replace('__DOC__',encodeURIComponent(id)),{credentials:'same-origin',headers:{Accept:'application/json'}});
    if(!response.ok)throw Error(`Kaynak erişimi: HTTP ${response.status}`);
    const result=await response.json();name.textContent=`${result.doc_no} — ${result.title} (R${result.revision})`;box.textContent=result.text||'Kaynak metni boş.';
  }catch(e){box.textContent=e.message;}
 }
 function addToBody(text){if(!selected()){alert('Önce madde üzerindeki Kaynağı Önizle butonunu kullan.');return;}
  capture();selected().body+=(selected().body?'\n':'')+text;redraw();}
 document.getElementById('qdms-v23-copy-selection').addEventListener('click',()=>{
  const text=String(window.getSelection()?.toString()||'').trim();if(!text){alert('Sağ panelden metin seçin.');return;}addToBody(text);
 });
 document.getElementById('qdms-v23-insert-ref').addEventListener('click',()=>{
  if(selected()?.source_id)addToBody(`@{${selected().source_id}}`);else alert('Önce kaynak prosedür seçin.');
 });
 form.addEventListener('submit',event=>{
  capture();if(!rows.length){event.preventDefault();alert('En az bir standart maddesi gir.');return;}
  data.value=JSON.stringify(rows);
 });
 document.getElementById('qdms-v23-import-button').addEventListener('click',async()=>{
  const file=document.getElementById('qdms-v23-import-file').files[0],msg=document.getElementById('qdms-v23-import-message');
  if(!file){msg.textContent='Önce dosya seç.';return;}
  if(!confirm('İçe aktarılan maddeler mevcut tasarımcı satırlarının yerini alacak. Devam edilsin mi?'))return;
  const post=new FormData();post.append('file',file);
  post.append('_token',form.querySelector('input[name="_token"]').value);
  msg.textContent='Dosya çözümleniyor…';
  try{const res=await fetch(cfg.dataset.importUrl,{method:'POST',body:post,credentials:'same-origin',headers:{Accept:'application/json'}});
   const j=await res.json();if(!res.ok)throw Error(j.errors?.file?.[0]||j.message||'Dosya okunamadı.');
   rows=j.outline||[];selectedIndex=null;redraw();
   if(j.intro)form.querySelector('[name="intro"]').value=j.intro;
   msg.textContent=j.warning||'Maddeler taslağa alındı.';
  }catch(e){msg.textContent=e.message;}
 });
 redraw();
})();
