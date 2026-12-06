(function () {
  'use strict';
  const root = document.getElementById('qdms-dynamic-root');
  if (!root) return;
  const palette = document.getElementById('qdms-field-palette');
  const selectedList = document.getElementById('qdms-selected-list');
  const dropzone = document.getElementById('qdms-field-drop');
  const counter = document.getElementById('qdms-field-count');
  const empty = document.getElementById('qdms-empty-drop');
  const hidden = document.getElementById('qdms-mapping-json');
  const notice = document.getElementById('qdms-mapping-error');
  const previewButton = document.getElementById('qdms-preview-button');
  const previewContainer = document.getElementById('qdms-preview-table-container');
  const form = document.getElementById('qdms-mapping-form');
  const entries = [];
  const MAX = 10;
  const fieldMap = new Map();
  palette.querySelectorAll('.source-field:not(.is-locked)').forEach(el => {
    fieldMap.set(el.dataset.key, { key: el.dataset.key, label: el.dataset.label });
  });
  function escapeText(text) { return String(text == null ? '' : text); }
  function report(message) { notice.textContent = message || ''; }
  function sync() {
    hidden.value = JSON.stringify(entries.map(e => ({ source: e.source, label: e.label })));
    counter.textContent = entries.length + ' / ' + MAX;
    empty.hidden = entries.length > 0;
  }
  function add(key, insertBefore) {
    const field = fieldMap.get(key);
    if (!field || entries.some(e => e.source === key)) return;
    if (entries.length >= MAX) { report('En fazla 10 alan secilebilir.'); return; }
    const item = { source: key, label: field.label };
    const index = insertBefore ? entries.findIndex(e => e.source === insertBefore) : -1;
    if (index >= 0) entries.splice(index, 0, item);
    else entries.push(item);
    render(); report('');
  }
  function remove(key) { const idx = entries.findIndex(e => e.source === key); if (idx>=0) entries.splice(idx,1); render(); }
  function move(key, offset) {
    const idx = entries.findIndex(e => e.source === key);
    const dest = idx + offset;
    if (idx < 0 || dest < 0 || dest >= entries.length) return;
    const [item] = entries.splice(idx,1); entries.splice(dest,0,item); render();
  }
  function render() {
    selectedList.replaceChildren();
    entries.forEach((entry) => {
      const row = document.createElement('div');
      row.className = 'target-field'; row.draggable = true; row.dataset.key = entry.source;
      const grab = document.createElement('span'); grab.textContent='☰'; grab.title='Sırayı sürükleyerek değiştir';
      const label = document.createElement('label'); label.className='small mb-0'; label.style.flex='1';
      const source = document.createElement('span'); source.className='d-block text-muted'; source.textContent=entry.source;
      const input = document.createElement('input'); input.type='text'; input.className='form-control form-control-sm rename';
      input.value=entry.label; input.maxLength=80; input.required=true; input.setAttribute('aria-label',entry.source+' liste sütun adı');
      input.addEventListener('input', () => { entry.label=input.value; sync(); });
      label.append(source, input);
      const up = document.createElement('button'); up.type='button'; up.className='btn btn-sm btn-outline-secondary'; up.textContent='↑'; up.title='Yukarı taşı';
      const down = document.createElement('button'); down.type='button'; down.className='btn btn-sm btn-outline-secondary'; down.textContent='↓'; down.title='Aşağı taşı';
      const del = document.createElement('button'); del.type='button'; del.className='btn btn-sm btn-outline-danger'; del.textContent='×'; del.title='Alanı kaldır';
      up.addEventListener('click',()=>move(entry.source,-1));
      down.addEventListener('click',()=>move(entry.source,1));
      del.addEventListener('click',()=>remove(entry.source));
      row.addEventListener('dragstart', ev => {ev.dataTransfer.setData('text/plain', 'selected:'+entry.source); ev.dataTransfer.effectAllowed='move';});
      row.addEventListener('dragover', ev => {ev.preventDefault();row.classList.add('drag-target');});
      row.addEventListener('dragleave', () => row.classList.remove('drag-target'));
      row.addEventListener('drop', ev => {
        ev.preventDefault(); ev.stopPropagation(); row.classList.remove('drag-target');
        const drag=ev.dataTransfer.getData('text/plain'); const parts=drag.split(':');
        const key=parts.slice(1).join(':'); if (!fieldMap.has(key)) return;
        if (parts[0]==='palette') add(key,entry.source);
        if (parts[0]==='selected' && key!==entry.source) {
          const from=entries.findIndex(e=>e.source===key); const target=entries.findIndex(e=>e.source===entry.source);
          if (from<0||target<0) return;
          const [item]=entries.splice(from,1);
          entries.splice(entries.findIndex(e=>e.source===entry.source),0,item); render();
        }
      });
      row.append(grab,label,up,down,del); selectedList.append(row);
    });
    sync();
  }
  palette.querySelectorAll('.source-field[draggable="true"]').forEach(row => {
    row.addEventListener('dragstart', event => { event.dataTransfer.setData('text/plain', 'palette:'+row.dataset.key); event.dataTransfer.effectAllowed='copy'; });
  });
  palette.querySelectorAll('button.add-field').forEach(button=>button.addEventListener('click',()=>add(button.dataset.key)));
  dropzone.addEventListener('dragover', event => {event.preventDefault(); event.dataTransfer.dropEffect='copy';});
  dropzone.addEventListener('drop', event => {
    event.preventDefault(); const drag=event.dataTransfer.getData('text/plain');
    const parts=drag.split(':'); const key=parts.slice(1).join(':');
    if(parts[0]==='palette') add(key);
  });
  document.getElementById('qdms-field-search').addEventListener('input', event => {
    const term=event.target.value.toLocaleLowerCase('tr-TR');
    palette.querySelectorAll('.source-field').forEach(row => { row.hidden=!row.textContent.toLocaleLowerCase('tr-TR').includes(term); });
  });
  async function preview() {
    if (!entries.length) {report('Önizleme için en az bir alan seç.');return;}
    previewButton.disabled=true; previewButton.textContent='Veriler okunuyor…';
    try {
      const resp=await fetch(root.dataset.previewUrl,{
        method:'POST', credentials:'same-origin',
        headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':root.dataset.csrf},
        body:JSON.stringify({source_key:root.dataset.source,fields:entries.map(e=>e.source)})
      });
      const data=await resp.json();
      if (!resp.ok) throw new Error(data.message || Object.values(data.errors || {}).flat().join(' ') || 'Önizleme okunamadı.');
      const table=document.createElement('table'); table.className='table table-sm mb-0';
      const head=document.createElement('thead'); const hrow=document.createElement('tr');
      entries.forEach(e=>{const cell=document.createElement('th');cell.textContent=e.label;hrow.append(cell);});
      head.append(hrow); table.append(head);
      const body=document.createElement('tbody');
      data.rows.forEach(record=>{const tr=document.createElement('tr'); record.forEach(value=>{const td=document.createElement('td');td.textContent=escapeText(value);tr.append(td);});body.append(tr);});
      if (!data.rows.length) {const tr=document.createElement('tr');const td=document.createElement('td');td.colSpan=entries.length;td.textContent='Bu kaynakta henüz kayıt yok.';tr.append(td);body.append(tr);}
      table.append(body);previewContainer.replaceChildren(table);report('');
    } catch(error) {report('Önizleme hatası: '+error.message);}
    finally {previewButton.disabled=false;previewButton.textContent='Seçilen Sütunlarla Önizle';}
  }
  previewButton.addEventListener('click',preview);
  form.addEventListener('submit', event=>{
    sync();
    if(entries.length<2||entries.length>10){event.preventDefault();report('En az 2, en fazla 10 sütun seç.');return;}
    const labels=entries.map(e=>e.label.trim().toLocaleLowerCase('tr-TR'));
    if(labels.some(x=>!x)||new Set(labels).size!==labels.length){event.preventDefault();report('Liste başlıkları boş veya aynı olamaz.');return;}
    const mode=document.querySelector('input[name="mode"]:checked')?.value;
    if(mode==='existing'&&!document.getElementById('qdms-replace-confirm').checked){event.preventDefault();report('Mevcut liste satırlarını değiştirme onayı gerekli.');}
  });
  render();
  try {
    const stored = JSON.parse(document.getElementById('qdms-existing-mapping').textContent || '[]');
    if (Array.isArray(stored)) {
      let missing = 0;
      stored.forEach(item => {
        if (!item || !fieldMap.has(item.source)) { missing++; return; }
        add(item.source);
        const entry = entries.find(e => e.source === item.source);
        if (entry && typeof item.label === 'string') entry.label = item.label;
      });
      render();
      if (missing) report('Önceki eşleştirmede artık bulunamayan / korunan '+missing+' alan var; yeniden seçiniz.');
    }
  } catch (_) { report('Önceki sütun eşleştirmesi okunamadı.'); }
})();
