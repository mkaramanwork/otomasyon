(function () {
  'use strict';
  const form = document.getElementById('qdms-join-form');
  if (!form) return;
  const api = document.getElementById("qdms-join-base").dataset.api;
  const tables = JSON.parse(document.getElementById('qdms-join-table-names').textContent);
  const base = document.getElementById('qdms-join-base');
  const area = document.getElementById('qdms-join-steps');
  const hidden = document.getElementById('qdms-joins-json');
  const err = document.getElementById('qdms-join-error');
  const cache = new Map();
  const rows = [];
  const select = (items, placeholder) => {
    const el = document.createElement('select'); el.className = 'form-select'; el.required = true;
    el.add(new Option(placeholder, ''));
    items.forEach(v => el.add(new Option(v.label || v, v.value || v)));
    return el;
  };
  async function fields(table) {
    if (!table) return [];
    if (cache.has(table)) return cache.get(table);
    const u = new URL(api, window.location.href);
    u.searchParams.set('table', table);
    const resp = await fetch(u, {credentials:'same-origin', headers:{Accept:'application/json'}});
    if (!resp.ok) throw new Error('Sütunlar getirilemedi: ' + table);
    const data = await resp.json();
    const result = data.columns.map(c => c.key);
    cache.set(table, result);
    return result;
  }
  function populate(el, values, preferred) {
    el.replaceChildren(new Option('Anahtar seç', ''));
    values.forEach(v => el.add(new Option(v, v)));
    if (preferred && values.includes(preferred)) el.value = preferred;
  }
  async function refresh() {
    rows.forEach((r,i) => {
      const opts = [];
      if (base.value) opts.push({value:'t0', label:'t0 — ' + base.value});
      for(let j=0;j<i;j++) if(rows[j].table.value) opts.push({value:'t'+(j+1), label:'t'+(j+1)+' — '+rows[j].table.value});
      const selected = r.from.value;
      r.from.replaceChildren(new Option('Bağlanılacak kaynak', ''));
      opts.forEach(o=>r.from.add(new Option(o.label,o.value)));
      if(opts.some(o=>o.value===selected)) r.from.value=selected;
      else if(opts.length) r.from.value=opts[opts.length-1].value;
      r.title.textContent = 'İlişki '+(i+1)+' (t'+(i+1)+')';
    });
    for(let i=0;i<rows.length;i++) {
      const r=rows[i];
      const fromAlias=r.from.value;
      const sourceTable=fromAlias==='t0' ? base.value : (rows[Number(fromAlias.substring(1))-1]?.table.value || '');
      const oldFrom=r.fromKey.value, oldTo=r.toKey.value;
      try {
        const [left,right] = await Promise.all([fields(sourceTable),fields(r.table.value)]);
        populate(r.fromKey,left,oldFrom || (left.includes('id')?'id':''));
        const suggested = sourceTable.replace(/s$/,'') + '_id';
        populate(r.toKey,right,oldTo || (right.includes(suggested)?suggested:''));
      } catch(e) {err.textContent=e.message;}
    }
  }
  function addStep() {
    if (!base.value) {err.textContent='Önce ana tabloyu seç.'; return;}
    err.textContent='';
    const card=document.createElement('div'); card.className='border rounded p-3';
    const h=document.createElement('div'); h.className='fw-semibold mb-2';card.append(h);
    const grid=document.createElement('div');grid.className='row g-2';
    const items=[['Bağlanılacak tablo',select([], 'Kaynak seç')],['Kaynak anahtarı',select([], 'Anahtar seç')],['Yeni tablo',select(tables,'Tablo seç')],['Yeni tablo anahtarı',select([], 'Anahtar seç')],['JOIN tipi',select([{value:'left',label:'LEFT JOIN'},{value:'inner',label:'INNER JOIN'}],'JOIN tipi')]];
    items[4][1].value='left';
    items.forEach(([label,input])=>{const wrap=document.createElement('div');wrap.className='col-md-4';const l=document.createElement('label');l.className='form-label small';l.textContent=label;wrap.append(l,input);grid.append(wrap);});
    const del=document.createElement('button');del.type='button';del.className='btn btn-sm btn-outline-danger mt-2';del.textContent='Son ilişkiyi kaldır';grid.append(del);card.append(grid);area.append(card);
    const row={card,title:h,from:items[0][1],fromKey:items[1][1],table:items[2][1],toKey:items[3][1],type:items[4][1]};rows.push(row);
    row.table.addEventListener('change',refresh);
    row.from.addEventListener('change',refresh);
    del.addEventListener('click',()=>{if(rows.at(-1)!==row){err.textContent='Önce son ilişkiyi kaldır.';return;}rows.pop();card.remove();refresh();});
    refresh();
  }
  base.addEventListener('change',()=>{area.replaceChildren();rows.length=0;err.textContent='';});
  document.getElementById('qdms-add-join').addEventListener('click',addStep);
  form.addEventListener('submit',event=>{
    if (!rows.length) {event.preventDefault();err.textContent='En az bir ilişki ekle.';return;}
    const steps=rows.map(r=>({table:r.table.value, from_alias:r.from.value,from_key:r.fromKey.value,to_key:r.toKey.value,type:r.type.value}));
    if(steps.some(x=>!x.table||!x.from_alias||!x.from_key||!x.to_key||!x.type)) {event.preventDefault();err.textContent='Tüm ilişki alanlarını doldur.';return;}
    hidden.value=JSON.stringify(steps);
  });
})();
