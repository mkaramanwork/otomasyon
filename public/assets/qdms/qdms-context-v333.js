(function(){
  'use strict';
  const form=document.getElementById('qdms-context-form');if(!form)return;
  const table=document.getElementById('qdms-context-table');
  const key=document.getElementById('qdms-context-key');
  const area=document.getElementById('qdms-context-groups');
  const hidden=document.getElementById('qdms-context-groups-json');
  const error=document.getElementById('qdms-context-error');
  const api=document.getElementById('qdms-join-base').dataset.api;
  const names=JSON.parse(document.getElementById('qdms-join-table-names').textContent);
  const cache=new Map();let rows=[];
  async function fields(name){
    if(!name)return [];
    if(cache.has(name))return cache.get(name);
    const url=new URL(api,location.href);url.searchParams.set('table',name);
    const response=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'}});
    if(!response.ok)throw new Error('Sütunlar alınamadı: '+name);
    const data=await response.json();
    const allowed=(data.columns||[]).filter(c=>!c.locked).map(c=>c.key);
    cache.set(name,allowed);return allowed;
  }
  function options(select,values,placeholder,preferred){
    const old=preferred||select.value;select.replaceChildren(new Option(placeholder,''));
    values.forEach(x=>select.add(new Option(x,x)));
    if(values.includes(old))select.value=old;
  }
  function sync(){hidden.value=JSON.stringify(rows.map(r=>({name:r.name.value.trim(),table:r.table.value,key:r.key.value})));}
  async function loadKeys(name,select,preferred){
    options(select,[],'Yükleniyor...');
    try{const result=await fields(name);options(select,result,'Anahtar seç',preferred|| (result.includes('id')?'id':''));}
    catch(e){error.textContent=e.message;options(select,[],'Anahtar bulunamadı');}
    sync();
  }
  table.addEventListener('change',()=>loadKeys(table.value,key));
  const newSelect=(placeholder,values)=>{
    const el=document.createElement('select');el.className='form-select';el.required=true;
    options(el,values||[],placeholder);return el;
  };
  function add(){
    const panel=document.createElement('div');panel.className='border rounded p-3';
    const grid=document.createElement('div');grid.className='row g-2';
    const name=document.createElement('input');name.type='text';name.required=true;name.maxLength=100;name.className='form-control';name.placeholder='Örn: Bakım Kayıtları';
    const source=newSelect('Tablo seç',names);
    const relatedKey=newSelect('Önce tabloyu seç');
    [['Veri grubu adı',name],['İlişkili tablo',source],['Ana kayda bağlanan sütun',relatedKey]].forEach(([label,input])=>{
      const wrap=document.createElement('div');wrap.className='col-md-4';
      const lbl=document.createElement('label');lbl.className='form-label small';lbl.textContent=label;
      wrap.append(lbl,input);grid.append(wrap);
    });
    const remove=document.createElement('button');remove.type='button';remove.className='btn btn-outline-danger btn-sm mt-2';remove.textContent='Grubu kaldır';
    panel.append(grid,remove);area.append(panel);
    const item={panel,name,table:source,key:relatedKey};rows.push(item);
    name.addEventListener('input',sync);source.addEventListener('change',async()=>{
      const main=table.value.replace(/s$/,'');const suggestion=main+'_id';
      await loadKeys(source.value,relatedKey,suggestion);
    });
    relatedKey.addEventListener('change',sync);
    remove.addEventListener('click',()=>{rows=rows.filter(x=>x!==item);panel.remove();sync();});
    sync();
  }
  document.getElementById('qdms-context-add').addEventListener('click',add);
  form.addEventListener('submit',ev=>{
    sync();
    if(!rows.length){ev.preventDefault();error.textContent='En az bir ilişkili veri grubu ekle.';return;}
    if(!table.value||!key.value||rows.some(r=>!r.name.value.trim()||!r.table.value||!r.key.value)){
      ev.preventDefault();error.textContent='Ana kayıt ve tüm ilişki alanlarını doldur.';return;
    }
    const labels=rows.map(r=>r.name.value.trim().toLocaleLowerCase('tr-TR'));
    if(new Set(labels).size!==labels.length){ev.preventDefault();error.textContent='Grup adları farklı olmalı.';}
  });
})();
