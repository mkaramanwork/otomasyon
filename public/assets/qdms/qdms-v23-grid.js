(()=>{'use strict';
 const panel=document.getElementById('qdms-v23-grid-panel');if(!panel)return;
 const table=document.getElementById('qdms-v23-grid'),body=table.tBodies[0],form=document.getElementById('qdms-v23-grid-form');
 let columns=[];try{columns=JSON.parse(document.getElementById('qdms-v23-columns-data').textContent);}catch{return;}
 const cellHtml=()=>`<td><input class="form-control form-control-sm" data-cell="1" maxlength="1500" aria-label="Yeni hücre"></td>`;
 document.getElementById('qdms-v23-add-row').addEventListener('click',()=>{
  if(body.rows.length>=500){alert('Tek seferde en fazla 500 satır düzenlenebilir.');return;}
  const tr=document.createElement('tr');tr.draggable=true;tr.dataset.id='';
  tr.innerHTML='<td class="text-center"><span class="btn btn-sm btn-light qdms-v23-row-handle">↕</span></td>'+columns.map(cellHtml).join('')+'<td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row="1">Kaldır</button></td>';
  body.appendChild(tr);tr.querySelector('input')?.focus();
 });
 body.addEventListener('click',event=>{const btn=event.target.closest('[data-remove-row]');if(!btn)return;
  const tr=btn.closest('tr');tr.dataset.remove=tr.dataset.remove==='1'?'0':'1';tr.classList.toggle('table-danger',tr.dataset.remove==='1');btn.textContent=tr.dataset.remove==='1'?'Geri Al':'Kaldır';
 });
 let drag=null;
 body.addEventListener('dragstart',event=>{const row=event.target.closest('tr');if(!row)return;drag=row;event.dataTransfer.effectAllowed='move';});
 body.addEventListener('dragover',event=>{if(drag&&event.target.closest('tr'))event.preventDefault();});
 body.addEventListener('drop',event=>{const to=event.target.closest('tr');if(!drag||!to)return;event.preventDefault();
  if(drag!==to)body.insertBefore(drag,to);drag=null;});
 form.addEventListener('submit',event=>{
  const entries=[...body.rows].map(tr=>({id:Number(tr.dataset.id||0)||null,
    values:[...tr.querySelectorAll('[data-cell]')].map(input=>input.value),
    remove:tr.dataset.remove==='1'}));
  if(entries.length>500){event.preventDefault();alert('500 satırlık işlem sınırı aşıldı.');return;}
  document.getElementById('qdms-v23-grid-json').value=JSON.stringify(entries);
 });
 const cPanel=document.getElementById('qdms-v23-columns-panel'), cItems=document.getElementById('qdms-v23-column-inputs');
 let cs=columns.map((label,i)=>({label,old_index:i}));
 document.getElementById('qdms-v23-toggle-columns').addEventListener('click',()=>{cPanel.hidden=!cPanel.hidden;if(!cPanel.hidden)drawCols();});
 function collect(){cItems.querySelectorAll('[data-col-i]').forEach(input=>{cs[Number(input.dataset.colI)].label=input.value;});}
 function drawCols(){cItems.innerHTML=cs.map((c,i)=>`<div class="d-flex gap-2" data-i="${i}">
    <span class="small text-muted align-self-center">↕</span>
    <input class="form-control form-control-sm" data-col-i="${i}" value="${escapeHtml(c.label)}" maxlength="80">
    <button type="button" class="btn btn-sm btn-outline-secondary" data-up="${i}">↑</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-down="${i}">↓</button>
    <button type="button" class="btn btn-sm btn-outline-danger" data-delete="${i}">×</button></div>`).join('');}
 function escapeHtml(s){return String(s??'').replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'}[ch]));}
 cItems.addEventListener('input',collect);
 cItems.addEventListener('click',event=>{const b=event.target.closest('button');if(!b)return;collect();
   if(b.dataset.delete!==undefined){if(cs.length<=2){alert('En az iki sütun olmalı.');return;}cs.splice(Number(b.dataset.delete),1);}
   else if(b.dataset.up!==undefined){const i=Number(b.dataset.up);if(i>0)[cs[i],cs[i-1]]=[cs[i-1],cs[i]];}
   else if(b.dataset.down!==undefined){const i=Number(b.dataset.down);if(i<cs.length-1)[cs[i],cs[i+1]]=[cs[i+1],cs[i]];}
   drawCols();});
 document.getElementById('qdms-v23-add-column').addEventListener('click',()=>{collect();if(cs.length>=10){alert('En fazla 10 sütun olabilir.');return;}cs.push({label:'Yeni Sütun',old_index:null});drawCols();});
 document.getElementById('qdms-v23-columns-form').addEventListener('submit',event=>{collect();document.getElementById('qdms-v23-columns-json').value=JSON.stringify(cs);});
})();
