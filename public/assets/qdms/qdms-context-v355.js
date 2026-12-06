(function(){
'use strict';
const form=document.getElementById('qdms-context-form');if(!form)return;
const table=document.getElementById('qdms-context-table'),key=document.getElementById('qdms-context-key');
const area=document.getElementById('qdms-context-groups'),hidden=document.getElementById('qdms-context-groups-json');
const error=document.getElementById('qdms-context-error');
const api=document.getElementById('qdms-join-base')?.dataset.api;
const names=JSON.parse(document.getElementById('qdms-join-table-names').textContent);
const cache=new Map();let groups=[];
async function fields(name){
 if(!name)return [];
 if(cache.has(name))return cache.get(name);
 const url=new URL(api,location.href);url.searchParams.set('table',name);
 const r=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'}});
 if(!r.ok)throw new Error('Tablo sütunları okunamadı: '+name);
 const data=await r.json();const cols=(data.columns||[]).filter(c=>!c.locked).map(c=>c.key);
 cache.set(name,cols);return cols;
}
function opt(el,values,label,preferred){
 const prev=preferred||el.value;el.replaceChildren(new Option(label,''));
 values.forEach(v=>el.add(new Option(v.label||v.value,v.value||v)));
 if([...el.options].some(o=>o.value===prev))el.value=prev;
}
function select(label,options){const e=document.createElement('select');e.className='form-select';e.required=true;opt(e,options||[],label);return e;}
function attach(grid,label,field){const w=document.createElement('div');w.className='col-md-3';const l=document.createElement('label');l.className='form-label small';l.textContent=label;w.append(l,field);grid.append(w);}
function sync(){hidden.value=JSON.stringify(groups.map(g=>({name:g.name.value.trim(),table:g.table.value,from_alias:g.parent.value,from_key:g.fromKey.value,key:g.key.value})));}
async function load(tableName,el,preferred){opt(el,[],'Yükleniyor...');try{const cols=await fields(tableName);opt(el,cols.map(x=>({value:x,label:x})),'Sütun seç',preferred);}catch(e){error.textContent=e.message;opt(el,[],'Alan yok');}sync();}
function refreshParents(){
 const possible=[{value:'t0',label:'Ana kayıt: '+table.value}];
 groups.forEach((g,i)=>possible.push({value:'t'+(i+1),label:g.name.value||g.table.value||('İlişki '+(i+1))}));
 groups.forEach((g,i)=>{const old=g.parent.value;opt(g.parent,possible.slice(0,i+1),'Üst tablo seç',old||'t0');});
}
function parentTable(alias){if(alias==='t0')return table.value;const i=Number(alias.slice(1))-1;return groups[i]?.table.value||'';}
function add(){
 const panel=document.createElement('div');panel.className='border rounded p-3';
 const grid=document.createElement('div');grid.className='row g-2';
 const name=document.createElement('input');name.className='form-control';name.required=true;name.maxLength=100;name.placeholder='Örn: DEĞERLENDİRMELER';
 const target=select('İlişkili tablo seç',names.map(x=>({value:x,label:x})));
 const parent=select('Üst tablo seç');
 const fromKey=select('Üst anahtar seç');const toKey=select('Bağlantı anahtarı seç');
 attach(grid,'Grup adı',name);attach(grid,'İlişkili tablo',target);attach(grid,'Hangi tabloya bağlı?',parent);
 attach(grid,'Üst tablodaki anahtar',fromKey);attach(grid,'İlişkili tabloda yabancı anahtar',toKey);
 const remove=document.createElement('button');remove.type='button';remove.className='btn btn-outline-danger btn-sm mt-2';remove.textContent='Grubu kaldır';
 panel.append(grid,remove);area.append(panel);
 const item={panel,name,table:target,parent,fromKey,key:toKey};groups.push(item);refreshParents();
 async function parentChanged(){await load(parentTable(parent.value),fromKey,parent.value==='t0'?key.value:'id');}
 name.addEventListener('input',()=>{refreshParents();sync();});
 parent.addEventListener('change',parentChanged);
 target.addEventListener('change',async()=>load(target.value,toKey, target.value==='supplier_evaluations'?'supplier_id':target.value==='supplier_evaluation_answers'?'supplier_evaluation_id':''));
 fromKey.addEventListener('change',sync);toKey.addEventListener('change',sync);
 remove.addEventListener('click',()=>{const idx=groups.indexOf(item);if(idx<groups.length-1){error.textContent='Önce son grubu kaldırın; alt ilişkilerin bağlantıları korunmalı.';return;}groups.pop();panel.remove();refreshParents();sync();});
 parentChanged();sync();
}
table.addEventListener('change',async()=>{await load(table.value,key,'id');refreshParents();for(const g of groups)await load(parentTable(g.parent.value),g.fromKey,g.parent.value==='t0'?key.value:'id');});
key.addEventListener('change',()=>{groups.filter(g=>g.parent.value==='t0').forEach(g=>{if(g.fromKey.value==='id'||!g.fromKey.value)g.fromKey.value=key.value;});sync();});
document.getElementById('qdms-context-add').addEventListener('click',add);
form.addEventListener('submit',ev=>{
 sync();error.textContent='';
 if(!groups.length||!table.value||!key.value||groups.some(g=>!g.name.value.trim()||!g.table.value||!g.parent.value||!g.fromKey.value||!g.key.value)){
 ev.preventDefault();error.textContent='Ana kayıt ve bütün ilişki anahtarlarını doldurun.';return;
 }
 const labels=groups.map(g=>g.name.value.trim().toLocaleLowerCase('tr-TR'));
 if(new Set(labels).size!==labels.length){ev.preventDefault();error.textContent='Grup adları farklı olmalı.';}
});
})();
