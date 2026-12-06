/* QDMS V2.4 — one-screen LS/PL designer. No external library, no SQL in browser. */
(()=>{
 'use strict';
 const form=document.getElementById('qdms-v24-quick-form');if(!form)return;
 const kind=document.getElementById('qdms-v24-kind'),title=document.getElementById('qdms-v24-title'),preset=document.getElementById('qdms-v24-preset');
 const colsUi=document.getElementById('qdms-v24-column-list'),head=document.querySelector('#qdms-v24-table thead'),body=document.querySelector('#qdms-v24-table tbody');
 const manual=document.getElementById('qdms-v24-manual'),documents=document.getElementById('qdms-v24-documents'),addCol=document.getElementById('qdms-v24-add-col'),addRow=document.getElementById('qdms-v24-add-row');
 const catalog={
  LS:[['blank','Boş Liste',['Kod','Açıklama','Durum']],['equipment','Cihaz Listesi',['Cihaz Kodu','Cihaz Adı','Seri No','Lokasyon','Sorumlu','Durum']],['staff','Personel Listesi',['Sicil No','Ad Soyad','Bölüm','Görev','Durum']],['forms','Form Takip Listesi',['Form No','Form Adı','Sorumlu','Son Revizyon']],['docs','Kontrollü Doküman Ana Listesi',['Doküman No','Doküman Adı','Tür','Revizyon','Yayın Tarihi','Durum']]],
  PL:[['blank','Boş Plan',['Faaliyet','Sorumlu','Hedef Tarih','Durum']],['calibration','Kalibrasyon Planı',['Cihaz Kodu','Cihaz Adı','Son Kalibrasyon','Sonraki Kalibrasyon','Sorumlu','Durum']],['training','Eğitim Planı',['Eğitim','Hedef Personel','Plan Tarihi','Sorumlu','Durum']],['maintenance','Bakım Planı',['Cihaz/Ekipman','İşlem','Hedef Tarih','Sorumlu','Durum']],['audit','İç Tetkik Planı',['Süreç','Tetkikçi','Tarih','Kriter','Durum']]],
 };
 let cols=[],rows=[[]],dragCol=-1,dragRow=-1,auto=false;
 const esc=s=>String(s??'').replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));
 const readInputs=()=>{body.querySelectorAll('tr[data-row]').forEach(tr=>{const i=Number(tr.dataset.row);if(rows[i])rows[i]=[...tr.querySelectorAll('input[data-cell]')].map(x=>x.value);});colsUi.querySelectorAll('[data-col-name]').forEach(x=>{const i=Number(x.dataset.colName);if(cols[i]!==undefined)cols[i]=x.value;});};
 const createRows=()=>{head.innerHTML='<tr><th style="width:42px">↕</th>'+cols.map(c=>`<th style="min-width:130px">${esc(c)}</th>`).join('')+'<th style="width:65px">Sil</th></tr>';
  body.innerHTML=rows.map((row,i)=>`<tr draggable="true" data-row="${i}"><td><span class="text-muted" title="Sürükle">↕</span></td>${cols.map((c,j)=>`<td><input class="form-control form-control-sm" aria-label="${esc(c)}" data-cell="1" maxlength="1500" value="${esc(row[j]??'')}" ${auto?'disabled':''}></td>`).join('')}<td><button type="button" class="btn btn-sm btn-outline-danger" data-del-row="${i}" ${auto?'disabled':''}>×</button></td></tr>`).join('');};
 const draw=()=>{colsUi.innerHTML=cols.map((c,i)=>`<div class="d-flex align-items-center gap-1 border rounded p-1 bg-light" draggable="true" data-column="${i}"><span class="small text-muted" title="Sürükle">↕</span><input data-col-name="${i}" class="form-control form-control-sm" style="width:145px" maxlength="80" value="${esc(c)}" ${auto?'disabled':''}><button class="btn btn-sm btn-light" type="button" data-move-col="${i}:-1" title="Sola">↑</button><button class="btn btn-sm btn-light" type="button" data-move-col="${i}:1" title="Sağa">↓</button><button class="btn btn-sm btn-outline-danger" type="button" data-del-col="${i}" ${auto?'disabled':''}>×</button></div>`).join('');createRows();};
 function presetChange(){const found=catalog[kind.value].find(x=>x[0]===preset.value)||catalog[kind.value][0];cols=[...found[2]];rows=[Array(cols.length).fill('')];auto=found[0]==='docs';manual.checked=!auto;documents.checked=auto;documents.disabled=kind.value==='PL';if(!title.value.trim() && found[0]!=='blank')title.value=found[1];draw();toggle();}
 function toggle(){auto=documents.checked && kind.value==='LS';addCol.disabled=auto;addRow.disabled=auto;document.getElementById('qdms-v24-auto-note').classList.toggle('d-none',!auto);document.getElementById('qdms-v24-column-panel').style.opacity=auto?'.65':'1';draw();}
 function initialize(){preset.innerHTML=catalog[kind.value].map(v=>`<option value="${v[0]}">${esc(v[1])}</option>`).join('');presetChange();}
 kind.addEventListener('change',()=>{title.value='';initialize();});preset.addEventListener('change',presetChange);
 documents.addEventListener('change',()=>{if(documents.checked){preset.value='docs';presetChange();}else toggle();});manual.addEventListener('change',toggle);
 addCol.addEventListener('click',()=>{readInputs();if(cols.length>=10)return alert('En fazla 10 sütun olabilir.');cols.push('Yeni Sütun');rows=rows.map(r=>[...r,'']);draw();});
 addRow.addEventListener('click',()=>{readInputs();if(rows.length>=250)return alert('En fazla 250 satır olabilir.');rows.push(Array(cols.length).fill(''));draw();body.lastElementChild?.querySelector('input')?.focus();});
 colsUi.addEventListener('click',e=>{const del=e.target.closest('[data-del-col]'),move=e.target.closest('[data-move-col]');if(!del&&!move)return;readInputs();if(del){if(cols.length<=2)return alert('En az iki sütun olmalı.');const i=Number(del.dataset.delCol);cols.splice(i,1);rows.forEach(r=>r.splice(i,1));}else{const [from,delta]=move.dataset.moveCol.split(':').map(Number);const to=from+delta;if(to<0||to>=cols.length)return;[cols[from],cols[to]]=[cols[to],cols[from]];rows.forEach(r=>[r[from],r[to]]=[r[to],r[from]]);}draw();});
 colsUi.addEventListener('dragstart',e=>{const el=e.target.closest('[data-column]');if(el)dragCol=Number(el.dataset.column);});
 colsUi.addEventListener('dragover',e=>{if(dragCol>=0&&e.target.closest('[data-column]'))e.preventDefault();});
 colsUi.addEventListener('drop',e=>{const target=e.target.closest('[data-column]');if(!target||dragCol<0)return;e.preventDefault();readInputs();const to=Number(target.dataset.column),from=dragCol;dragCol=-1;if(to===from)return;const c=cols.splice(from,1)[0];cols.splice(to,0,c);rows.forEach(r=>{const x=r.splice(from,1)[0];r.splice(to,0,x);});draw();});
 body.addEventListener('click',e=>{const el=e.target.closest('[data-del-row]');if(!el)return;readInputs();rows.splice(Number(el.dataset.delRow),1);if(!rows.length)rows=[Array(cols.length).fill('')];draw();});
 body.addEventListener('dragstart',e=>{const tr=e.target.closest('tr[data-row]');if(tr)dragRow=Number(tr.dataset.row);});
 body.addEventListener('dragover',e=>{if(dragRow>=0&&e.target.closest('tr[data-row]'))e.preventDefault();});
 body.addEventListener('drop',e=>{const target=e.target.closest('tr[data-row]');if(!target||dragRow<0)return;e.preventDefault();readInputs();const to=Number(target.dataset.row),from=dragRow;dragRow=-1;if(to===from)return;const r=rows.splice(from,1)[0];rows.splice(to,0,r);draw();});
 form.addEventListener('submit',e=>{readInputs();const normalized=cols.map(c=>c.trim());if(normalized.some(c=>!c) || new Set(normalized.map(c=>c.toLocaleLowerCase('tr-TR'))).size!==normalized.length){e.preventDefault();return alert('Sütun başlıkları boş veya tekrarlı olamaz.');}if(rows.length>250){e.preventDefault();return alert('250 satır sınırı aşıldı.');}
  document.getElementById('qdms-v24-columns-json').value=JSON.stringify(normalized);
  document.getElementById('qdms-v24-rows-json').value=JSON.stringify(auto?[]:rows);
 });
 initialize();
 const loaded=document.getElementById('qdms-v243-grid-loaded');if(loaded)loaded.value='1';
 const warning=document.getElementById('qdms-v243-script-warning');if(warning)warning.remove();
})();
