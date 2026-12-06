/* MK QDMS Studio v1.2 - schema-driven draft document filling. */
(() => {
  'use strict';
  const form=document.getElementById('qdms-document-form');if(!form || form.dataset.legacy==='1')return;
  const select=form.querySelector('#qdms-document-template');
  const display=document.getElementById('qdms-document-content');
  const msg=document.getElementById('qdms-document-message');
  const loading=document.getElementById('qdms-document-loading');
  const hidden=document.getElementById('qdms-content-json');
  const templateVersionId=document.getElementById('qdms-template-version-id');
  const initial=JSON.parse(document.getElementById('qdms-document-initial').textContent||'null');
  const isEdit=form.dataset.edit==='1';
  const esc=s=>String(s??'').replace(/[&<>"']/g,x=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[x]));
  let blocks=[],answers={},loadGeneration=0, ready=false;
  const lines=items=>(items||[]).map(i=>'  '.repeat(i.level||0)+(i.text||'')).join('\n');
  const rowLines=rows=>(rows||[]).map(r=>r.join(' | ')).join('\n');
  function contentElement(b){
    const id='answer-'+b.id;const saved=answers[b.id];const val=saved===undefined?(b.type==='paragraph'?(b.text||''):['bullet_list','ordered_list'].includes(b.type)?lines(b.items):b.type==='table'?rowLines(b.rows):''):saved;
    if(b.type==='heading')return `<h${Math.min(4,Math.max(1,b.level||1))} class="mt-3">${esc(b.text)}</h${Math.min(4,Math.max(1,b.level||1))}>`;
    if(b.type==='paragraph')return `<div class="mb-3"><label class="form-label" for="${id}">Paragraf içeriği</label><textarea data-answer="${b.id}" id="${id}" rows="5" class="form-control">${esc(val)}</textarea></div>`;
    if(b.type==='bullet_list'||b.type==='ordered_list')return `<div class="mb-3"><label class="form-label" for="${id}">${b.type==='bullet_list'?'Madde işaretli':'Numaralı'} liste — iki boşlukla alt seviyeye in</label><textarea data-answer="${b.id}" id="${id}" rows="5" class="form-control">${esc(val)}</textarea></div>`;
    if(b.type==='table')return `<div class="mb-3"><label class="form-label" for="${id}">Tablo satırları ( | ayırıcı) — ${esc((b.columns||[]).join(' | '))}</label><textarea data-answer="${b.id}" id="${id}" rows="5" class="form-control">${esc(val)}</textarea></div>`;
    if(b.type==='field'){
      const label=esc(b.label||b.key), req=b.required?'required':'';
      const ftype=b.field_type||'text';
      let control;
      if(ftype==='textarea')control=`<textarea id="${id}" data-answer="${b.id}" class="form-control" rows="4" ${req}>${esc(val)}</textarea>`;
      else if(ftype==='checkbox')control=`<input id="${id}" type="checkbox" data-answer="${b.id}" class="form-check-input" ${val===true||val==='1'||val===1?'checked':''}>`;
      else if(ftype==='select')control=`<select id="${id}" data-answer="${b.id}" class="form-select" ${req}><option value="">Seçiniz</option>${(b.options||[]).map(o=>`<option value="${esc(o)}" ${o===val?'selected':''}>${esc(o)}</option>`).join('')}</select>`;
      else control=`<input id="${id}" data-answer="${b.id}" class="form-control" type="${ftype==='date'?'date':ftype==='number'?'number':'text'}" value="${esc(val)}" ${req}>`;
      return `<div class="mb-3"><label class="form-label" for="${id}">${label}${b.required?' *':''}</label>${control}</div>`;
    }
    if(b.type==='divider')return '<hr>';
    if(b.type==='page_break')return '<div class="alert alert-light py-1 small">Sayfa sonu (baskı özelliği sonraki sürümde)</div>';
    return '';
  }
  function render(){display.innerHTML=blocks.map(contentElement).join('');loading.style.display='none';ready=true;}
  async function fetchSchema(id){
    if(!id){blocks=[];ready=false;display.innerHTML='';loading.textContent='Şablon seçiniz.';loading.style.display='block';return;}
    const gen=++loadGeneration;ready=false;loading.textContent='Şablon yükleniyor...';loading.style.display='block';display.innerHTML='';
    try{
      const url=form.dataset.schemaPattern.replace('__TEMPLATE__',encodeURIComponent(id));
      const response=await fetch(url,{credentials:'same-origin',headers:{'Accept':'application/json'}});
      if(!response.ok)throw new Error('HTTP '+response.status);
      const payload=await response.json();if(gen!==loadGeneration)return;
      templateVersionId.value=payload.template_version_id;
      blocks=payload.schema?.blocks||[];answers={};render();
    }catch(err){loading.textContent='Şablon açılamadı: '+err.message;msg.textContent='Oturum ve route bağlantısını kontrol et.';}
  }
  select.addEventListener('change',()=>{if(!isEdit)fetchSchema(select.value);});
  if(isEdit && initial?.format==='blocks_v1') {
    blocks=initial.blocks||[];answers=initial.values||{};render();
  }else if(select.value)fetchSchema(select.value);
  form.addEventListener('submit',e=>{
    if(!ready || !blocks.length){e.preventDefault();msg.textContent='Şablon alanları henüz yüklenmedi.';return;}
    const values={};
    for(const el of display.querySelectorAll('[data-answer]')){
      if(el.type==='checkbox')values[el.dataset.answer]=el.checked;
      else values[el.dataset.answer]=el.value;
    }
    hidden.value=JSON.stringify({values});
    msg.textContent='Taslak kaydediliyor...';
  });
})();
