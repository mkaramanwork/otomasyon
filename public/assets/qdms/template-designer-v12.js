/* MK QDMS Studio v1.2 - dependency-free drag/drop JSON template editor. */
(() => {
  'use strict';
  const form = document.getElementById('qdms-template-form');
  if (!form) return;
  const root = document.getElementById('qdms-initial-schema');
  let schema;
  try { schema = JSON.parse(root.textContent); } catch (_) { schema = null; }
  schema = schema && typeof schema === 'object' ? schema : {};
  schema.header = schema.header || {};
  schema.footer = schema.footer || {};
  schema.page = schema.page || {size:'A4', orientation:'portrait'};
  schema.blocks = Array.isArray(schema.blocks) ? schema.blocks : [];

  const list = document.getElementById('qdms-block-list');
  const props = document.getElementById('qdms-properties');
  const preview = document.getElementById('qdms-paper-content');
  const hidden = document.getElementById('qdms-schema-json');
  const message = document.getElementById('qdms-message');
  let selected = schema.blocks[0]?.id || null;
  let dragged = null;
  let activeFlowNode = null;
  let flowDrag = null;

  const past = [], future = [];
  let lastState = JSON.stringify(schema);
  const remember = () => {
    const current = JSON.stringify(schema);
    if (current !== lastState) {
      past.push(lastState);
      if (past.length > 60) past.shift();
      future.length = 0;
      lastState = current;
    }
    syncHistoryButtons();
  };
  const syncHistoryButtons = () => {
    const u = document.getElementById('qdms-undo'), r = document.getElementById('qdms-redo');
    if (u) u.disabled = past.length === 0;
    if (r) r.disabled = future.length === 0;
  };
  const restoreHistory = (direction) => {
    const from = direction === 'undo' ? past : future;
    const to = direction === 'undo' ? future : past;
    if (!from.length) return;
    to.push(JSON.stringify(schema));
    schema = JSON.parse(from.pop());
    lastState = JSON.stringify(schema);
    selected = schema.blocks.some(b => b.id === selected) ? selected : (schema.blocks[0]?.id || null);
    activeFlowNode = null;
    updateSelect();
    syncLayoutInputs();
    syncHistoryButtons();
  };
  const syncLayoutInputs = () => document.querySelectorAll('[data-layout]').forEach(el => {
    const [obj,key] = el.dataset.layout.split('.');
    if (el.type === 'checkbox') el.checked = !!schema[obj]?.[key];
    else el.value = schema[obj]?.[key] ?? '';
  });

  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, x => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[x]));
  const labels = {
    heading:'Başlık', paragraph:'Paragraf', bullet_list:'Madde işaretli liste', ordered_list:'Numaralı liste',
    table:'Tablo', revision_history:'Revizyon Geçmişi', field:'Dinamik alan', image:'Görsel', flowchart:'İş akış şeması', divider:'Ayraç', page_break:'Sayfa sonu'
  };
  const newId = () => window.crypto?.randomUUID?.() || 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, x => {
    const r = Math.random() * 16 | 0;
    return (x === 'x' ? r : (r & 3 | 8)).toString(16);
  });
  const block = id => schema.blocks.find(b => b.id === id);

  function newBlock(type) {
    const b = {id:newId(), type};
    if (type === 'heading') Object.assign(b, {level:1, text:'Yeni Başlık'});
    if (type === 'paragraph') b.text = '';
    if (type === 'bullet_list' || type === 'ordered_list') b.items = [{text:'Yeni madde', level:0}];
    if (type === 'table') Object.assign(b, {columns:['Sütun 1','Sütun 2'], rows:[['','']]});
    if (type === 'revision_history') Object.assign(b, {title:'REVİZYON GEÇMİŞİ', columns:['Revizyon','Yayın Tarihi','Değişiklik Açıklaması'], width_percent:100});
    if (type === 'field') Object.assign(b, {key:'alan_'+Math.random().toString(36).slice(2,7), label:'Yeni Alan', field_type:'text', required:false, options:[]});
    if (type === 'image') Object.assign(b, {src:'', alt:'', caption:'', align:'center', fit:'contain', width_percent:70, natural_width:0, natural_height:0});
    if (type === 'flowchart') Object.assign(b, {title:'İş Akışı', width_percent:100, nodes:[{id:'n1',shape:'start',x:300,y:52,label:'Başlangıç'},{id:'n2',shape:'process',x:300,y:170,label:'İşlem'},{id:'n3',shape:'end',x:300,y:290,label:'Bitiş'}],edges:[{from:'n1',to:'n2',label:''},{from:'n2',to:'n3',label:''}]});
    return b;
  }

  const itemLines = items => (items || []).map(i => '  '.repeat(i.level || 0) + (i.text || '')).join('\n');
  const parseItemLines = text => text.split(/\r?\n/).filter(s => s.trim()).map(s => ({
    level:Math.min(3, Math.floor((s.match(/^ */) || [''])[0].length / 2)),
    text:s.trim(),
  }));
  const rowsText = rows => (rows || []).map(r => r.join(' | ')).join('\n');
  const parseRows = (text, length) => text.split(/\r?\n/).filter(s => s.trim()).slice(0,80).map(r => r.split('|').map(s => s.trim()).concat(Array(length).fill('')).slice(0,length));

  function rowSummary(b) {
    if (b.type === 'revision_history') return b.title || 'Revizyon Geçmişi';
    if (b.type === 'table') return `${(b.columns || []).length} sütun`;
    if (b.type === 'image') return (b.caption || b.alt || (b.src ? 'Yüklenmiş görsel' : 'Görsel bekleniyor')).slice(0,80);
    if (b.type === 'flowchart') return `${b.title || 'İş Akışı'} · ${(b.nodes || []).length} şekil / ${(b.edges || []).length} bağlantı`;
    return (b.text || b.label || '').slice(0,80);
  }

  // V3.2 table designer: legacy columns/rows stay authoritative for text.
  // Extra options are stored only under table_design; old tables need no conversion.
  const tableSelections = new Map();
  const tablePicks = new Map(); // V3.3.1: explicit multi-select; stored only in editor UI
  const picksFor = b => {if(!tablePicks.has(b.id))tablePicks.set(b.id,new Set());return tablePicks.get(b.id);};
  const tableKey = (r,c) => `${r}:${c}`;
  const tableClamp = (n,lo,hi,fallback) => Number.isFinite(Number(n)) ? Math.max(lo,Math.min(hi,Number(n))) : fallback;
  const tableDesign = b => {
    if (!b.table_design || typeof b.table_design !== 'object') b.table_design = {};
    const d=b.table_design;
    d.cells ||= {}; d.merges ||= [];
    d.widths ||= []; d.heights ||= [];
    d.dynamic_rows ||= {enabled:false,source_key:'',filter_field:'id',mapping:{},template_row:0};
    return d;
  };
  const tableCell = (b,r,c) => r===-1 ? (b.columns[c]||'') : (b.rows[r]?.[c]||'');
  function setTableCell(b,r,c,value) {
    if(r===-1) b.columns[c]=value.slice(0,150);
    else {b.rows[r][c]=value.slice(0,500);const cb=b.table_design?.cell_bindings?.[tableKey(r,c)];if(cb&&Object.prototype.hasOwnProperty.call(cb,'prefix')){cb.prefix=b.rows[r][c];cellPreview.delete(b.id+'#'+tableKey(r,c));}}
  }
  function tableSelection(b) {
    let v=tableSelections.get(b.id);
    if(!v) {v={r: b.rows.length ? 0 : -1,c:0,endR:null,endC:null};tableSelections.set(b.id,v);}
    if(v.r>=b.rows.length) v.r=b.rows.length-1;
    if(v.r < -1) v.r=-1;
    v.c=Math.max(0,Math.min((b.columns||[]).length-1,v.c));
    return v;
  }
  const tableRange = sel => ({top:Math.min(sel.r,sel.endR??sel.r),left:Math.min(sel.c,sel.endC??sel.c),bottom:Math.max(sel.r,sel.endR??sel.r),right:Math.max(sel.c,sel.endC??sel.c)});
  function tableCover(b,r,c) {
    const d=b.table_design||{};
    return (d.merges||[]).find(m => r>=m.row && r<m.row+m.rowspan && c>=m.col && c<m.col+m.colspan);
  }
  const tableCellStyle = (b,r,c) => (b.table_design?.cells||{})[tableKey(r,c)]||{};
  function tableStyleStr(st) {
    const color=/^#[0-9a-f]{6}$/i.test(st.color||'')?st.color:'#243445';
    const background=/^#[0-9a-f]{6}$/i.test(st.background||'')?st.background:'#ffffff';
    const align=['left','center','right'].includes(st.align)?st.align:'left';
    const valign=['top','middle','bottom'].includes(st.valign)?st.valign:'middle';
    const borderColor=/^#[0-9a-f]{6}$/i.test(st.border_color||'')?st.border_color:'#cdd5df';
    const border=st.border===false?'none':`1px solid ${borderColor}`;
    const fontSize=tableClamp(st.font_size,8,20,11);
    return `background:${background};color:${color};text-align:${align};vertical-align:${valign};font-size:${fontSize}px;font-weight:${st.bold?'700':'400'};font-style:${st.italic?'italic':'normal'};text-decoration:${st.underline?'underline':'none'};border:${border};`;
  }
  function tableHtml(b,edit=false) {
    const d=b.table_design||{};
    const rows=[b.columns,...(b.rows||[])];
    const sel=tableSelections.get(b.id);
    const cols=b.columns.length;
    const widths=Array.from({length:cols},(_,c)=>tableClamp((d.widths||[])[c],40,600,120));
    const total=widths.reduce((a,b)=>a+b,0)||1;
    let html=`<div class="qdms-v32-table-wrap"><table class="qdms-preview-table qdms-v32-table ${edit?'qdms-wide-grid':'qdms-fit-table'}" ${edit?`style="min-width:${total}px"`:''}><colgroup>${Array.from({length:cols},(_,c)=>`<col style="width:${edit?widths[c]+'px':(widths[c]/total*100)+'%'}">`).join('')}</colgroup>`;
    rows.forEach((row,index)=>{
      const r=index-1;
      if(r===-1) html+='<thead>'; else if(r===0) html+='<tbody>';
      const height=r===-1?32:tableClamp((d.heights||[])[r],24,180,30);
      const isRepeat=d.dynamic_rows?.enabled && r===Number(d.dynamic_rows?.template_row??0);
      html+=`<tr style="height:${height}px" ${isRepeat?'class="qdms-v32-repeat-row"':''}>`;
      for(let c=0;c<cols;c++){
        const merge=tableCover(b,r,c);
        if(merge && (merge.row!==r || merge.col!==c)) continue;
        const colspan=merge?.colspan||1, rowspan=merge?.rowspan||1;
        const st=tableCellStyle(b,r,c);
        const tag=r===-1?'th':'td';
        const active=edit && sel?.r===r && sel?.c===c;
        const inRange=edit && sel?.endR!==null && (()=>{const box=tableRange(sel);return r>=box.top&&r<=box.bottom&&c>=box.left&&c<=box.right;})();
        const picked=edit && r>=0 && picksFor(b).has(tableKey(r,c));
        const cls=(active?'qdms-v32-active ':inRange?'qdms-v32-inrange ':'')+(picked?'qdms-v334-picked':'');
        const label=!edit&&cellPreview.has(b.id+'#'+tableKey(r,c))?cellPreview.get(b.id+'#'+tableKey(r,c)):tableCell(b,r,c);
        const picker=edit&&r>=0?`<label class="qdms-v334-check" title="Birleştirilecek hücreyi seç"><input type="checkbox" data-tb-check="${r}:${c}" ${picked?'checked':''} aria-label="${r+1}. satır ${c+1}. sütunu seç"></label>`:'';
        html+=`<${tag} data-tb-r="${r}" data-tb-c="${c}" class="${cls}" ${colspan>1?`colspan="${colspan}"`:''} ${rowspan>1?`rowspan="${rowspan}"`:''} style="${tableStyleStr(st)}">${picker}${esc(label)||'&nbsp;'}</${tag}>`;
      }
      html+='</tr>';
      if(r===-1)html+='</thead>';
    });
    if(b.rows.length)html+='</tbody>';
    html+='</table></div>';
    return html;
  }
  function tableEditor(b) {
    const d=tableDesign(b),v=tableSelection(b),r=v.r,c=v.c;
    const st=tableCellStyle(b,r,c);
    const count=b.columns.length;
    const any=(k,def)=>st[k]===undefined?def:st[k];
    const check=(key,text,value)=>`<label class="form-check form-check-inline"><input type="checkbox" class="form-check-input" data-table-style="${key}" ${value?'checked':''}><span class="form-check-label">${text}</span></label>`;
    const hex=(key,name,value)=>`<label class="qdms-v32-color">${name}<input type="color" data-table-style="${key}" value="${esc(value)}"></label>`;
    return `<hr><h6 class="small fw-bold">V3.2 – Görsel Tablo Düzenleyici</h6>`
      + `<div class="small text-muted mb-2">Hücreyi düzenlemek için içine tıkla. Birleştirmek istediğin hücrelerin kutularını işaretle. Shift ile seçim de çalışmaya devam eder.</div>`
      + `<div class="qdms-v334-toolbar mb-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-table-action="pick-row">Satırı seç</button><button type="button" class="btn btn-sm btn-outline-secondary" data-table-action="pick-col">Sütunu seç</button><button type="button" class="btn btn-sm btn-outline-secondary" data-table-action="pick-clear">Seçimi temizle</button><span class="small text-muted">${picksFor(b).size} hücre seçildi</span></div>`
      + `<div class="qdms-v32-toolbar"><button type="button" class="btn btn-sm btn-outline-primary" data-table-action="add-row">+ Satır</button><button type="button" class="btn btn-sm btn-outline-danger" data-table-action="del-row">− Satır</button><button type="button" class="btn btn-sm btn-outline-primary" data-table-action="add-col">+ Sütun</button><button type="button" class="btn btn-sm btn-outline-danger" data-table-action="del-col">− Sütun</button><button type="button" class="btn btn-sm btn-outline-secondary" data-table-action="merge">Birleştir</button><button type="button" class="btn btn-sm btn-outline-secondary" data-table-action="unmerge">Ayır</button></div>`
      + tableHtml(b,true)
      + `<div class="small text-muted mt-1">Seçili hücre: ${r===-1?'Başlık':r+1}. satır / ${c+1}. sütun</div>`
      + prop('Hücre metni',`<textarea rows="2" class="form-control form-control-sm" data-table-cell-text="1">${esc(tableCell(b,r,c))}</textarea>`)
      + (r>=0?`<div class="border rounded p-2 my-2 small"><strong>Tekil hücre bağlantısı</strong><div>Alt bölümden kaynak ve kayıt eşleştirme alanını seç. Dinamik satırı etkinleştirme.</div><select class="form-select form-select-sm" data-v414-cell-field><option value="">Veri sütunu seç</option>${v33Fields(d.dynamic_rows.source_key||'').map(f=>`<option value="${esc(f.key)}" ${d.cell_bindings?.[r+':'+c]?.field===f.key?'selected':''}>${esc(f.label||f.key)}</option>`).join('')}</select><button type="button" class="btn btn-sm btn-outline-primary" data-table-action="bind-cell">Seçili hücreye bağla</button><button type="button" class="btn btn-sm btn-outline-secondary" data-table-action="unbind-cell">Bağlantıyı kaldır</button><div>${esc(d.cell_bindings?.[r+':'+c]?.source_key||'')} ${esc(d.cell_bindings?.[r+':'+c]?.field||'')}</div></div>`:'')
      + `<div class="qdms-v32-style-controls">${check('bold','Kalın',any('bold',false))}${check('italic','İtalik',any('italic',false))}${check('underline','Altı çizili',any('underline',false))}${check('border','Kenarlık',any('border',true))}</div>`
      + `<div class="qdms-v32-colors">${hex('color','Yazı','#'+String(any('color','#243445')).replace('#',''))}${hex('background','Zemin',String(any('background','#ffffff')))}${hex('border_color','Çizgi',String(any('border_color','#cdd5df')))}</div>`
      + prop('Yatay hizalama',select('table.style.align',any('align','left'),[['left','Sol'],['center','Orta'],['right','Sağ']]))
      + prop('Dikey hizalama',select('table.style.valign',any('valign','middle'),[['top','Üst'],['middle','Orta'],['bottom','Alt']]))
      + prop('Yazı boyutu (8–20)',`<input type="number" min="8" max="20" value="${tableClamp(st.font_size,8,20,11)}" class="form-control form-control-sm" data-table-style="font_size">`)
      + prop(`Sütun ${c+1} genişliği (px)`,`<input type="number" min="40" max="600" value="${tableClamp(d.widths[c],40,600,120)}" class="form-control form-control-sm" data-table-dimension="width">`)
      + (r>=0 ? prop(`Satır ${r+1} yüksekliği (px)`,`<input type="number" min="24" max="180" value="${tableClamp(d.heights[r],24,180,30)}" class="form-control form-control-sm" data-table-dimension="height">`) : '')
      + `<hr><h6 class="small fw-bold">Çok sayfalı tablo ayarları</h6>`
      + `<label class="form-check mb-2"><input type="checkbox" class="form-check-input" data-table-option="repeat_header" ${d.repeat_header?'checked':''}><span class="form-check-label">Her sayfada başlık satırını tekrarla</span></label>`
      + `<label class="form-check mb-2"><input type="checkbox" class="form-check-input" data-table-option="avoid_row_break" ${d.avoid_row_break!==false?'checked':''}><span class="form-check-label">Satırı sayfalar arasında bölme</span></label>`
      + `<hr><h6 class="small fw-bold">Dinamik veri satırı – Şablon tanımı</h6>`
      + `<label class="form-check mb-2"><input type="checkbox" class="form-check-input" data-table-dynamic="enabled" ${d.dynamic_rows.enabled?'checked':''}><span class="form-check-label">Bir satırı veri kaynağı kayıtları kadar çoğalt</span></label>`
      + `<details class="qdms-v334-advanced"><summary>Gelişmiş kaynak eşleştirme (isteğe bağlı)</summary>`
      + prop('Kaynak anahtarı (manuel; aşağıdan seçebilirsin)', `<input class="form-control form-control-sm" data-table-dynamic="source_key" value="${esc(d.dynamic_rows.source_key||'')}" placeholder="join:12 / register:8">`)
      + prop('Tekrarlanacak örnek satır', `<select class="form-select form-select-sm" data-table-dynamic="template_row">${b.rows.map((_,i)=>`<option value="${i}" ${Number(d.dynamic_rows.template_row||0)===i?'selected':''}>${i+1}. satır</option>`).join('')}</select>`)
      + prop('Kayıt filtre alanı', `<input class="form-control form-control-sm" data-table-dynamic="filter_field" value="${esc(d.dynamic_rows.filter_field||'id')}" placeholder="id">`)
      + `<div class="small text-muted">Alan eşleştirmeleri:</div>`
      + b.columns.map((col,i)=>`<div class="input-group input-group-sm mb-2"><span class="input-group-text">${esc(col||('Sütun '+(i+1)))}</span><input class="form-control" data-table-map="${i}" value="${esc(d.dynamic_rows.mapping?.[i]||'')}" placeholder="kaynak_sutun"></div>`).join('')
      + `</details><div class="alert alert-secondary small py-2">Aşağıdaki bağlantı panelinden kaynak, kayıt filtresi ve sütunları listeden seç. Şablon metni değişmez.</div>`;
  }
  function tableShift(b,axis,index,delta) {
    // On structural changes preserve cell formatting and merged rectangles wherever valid.
    const d=tableDesign(b),cc=b.columns.length,rr=b.rows.length;
    const nextCells={};
    for(const [key,style] of Object.entries(d.cells)) {
      const [r,c]=key.split(':').map(Number);
      let nr=r,nc=c;
      if(axis==='row'&&r>=0){if(delta<0&&r===index)continue; if(r>=index)nr+=delta;}
      if(axis==='col'){if(delta<0&&c===index)continue; if(c>=index)nc+=delta;}
      if(nr>=-1&&nr<rr&&nc>=0&&nc<cc)nextCells[tableKey(nr,nc)]=style;
    }
    d.cells=nextCells;
    if(d.cell_bindings){const moved={};for(const [key,binding] of Object.entries(d.cell_bindings)){let [r,c]=key.split(':').map(Number);if(axis==='row'){if(delta<0&&r===index)continue;if(r>=index)r+=delta;}else{if(delta<0&&c===index)continue;if(c>=index)c+=delta;}if(r>=0&&r<rr&&c>=0&&c<cc)moved[tableKey(r,c)]=binding;}d.cell_bindings=moved;}
    d.merges=(d.merges||[]).flatMap(m=>{
      const start=axis==='row'?m.row:m.col,span=axis==='row'?m.rowspan:m.colspan;
      const end=start+span-1;
      const item={...m};
      if(delta>0){if(index<=start)item[axis==='row'?'row':'col']++;else if(index<=end)item[axis==='row'?'rowspan':'colspan']++;}
      else {if(index<start)item[axis==='row'?'row':'col']--;else if(index<=end)item[axis==='row'?'rowspan':'colspan']--;}
      return item.rowspan>1||item.colspan>1?[item]:[];
    }).filter(m=>m.row>=0&&m.row+m.rowspan<=rr&&m.col>=0&&m.col+m.colspan<=cc);
  }
  function renderList() {
    list.innerHTML = '';
    schema.blocks.forEach((b,i) => {
      const el = document.createElement('div');
      el.className = 'qdms-block' + (selected === b.id ? ' is-selected' : '');
      el.draggable = true;
      el.dataset.id = b.id;
      el.innerHTML = `<span class="qdms-handle" title="Sürükle">⠿</span><div style="flex:1;min-width:0"><div class="qdms-block-label">${i+1}. ${esc(labels[b.type] || b.type)} ${b.type === 'heading' ? `(H${b.level})` : ''}</div><div class="qdms-block-caption">${esc(rowSummary(b).replace(/\[\[VERI\d+\]\]/g,' [Bağlı alan] '))}</div></div><div class="qdms-block-controls"><button type="button" class="btn btn-sm btn-light" data-move="up" aria-label="Yukarı taşı">↑</button><button type="button" class="btn btn-sm btn-light" data-move="down" aria-label="Aşağı taşı">↓</button><button type="button" class="btn btn-sm btn-outline-secondary" data-copy="1" aria-label="Blok kopyala" title="Kopyala">⧉</button><button type="button" class="btn btn-sm btn-outline-danger" data-remove="1" aria-label="Sil">×</button></div>`;
      list.appendChild(el);
    });
    document.getElementById('qdms-count').textContent = schema.blocks.length + ' blok';
  }

  function prop(label,inner) { return `<div class="mb-3"><label class="form-label fw-medium">${esc(label)}</label>${inner}</div>`; }
  function input(key,value,attrs='') { return `<input class="form-control form-control-sm" data-prop="${esc(key)}" value="${esc(value)}" ${attrs}>`; }
  function textarea(key,value,rows=4) { return `<textarea class="form-control form-control-sm" data-prop="${esc(key)}" rows="${rows}">${esc(value)}</textarea>`; }
  function select(key,value,opts) { return `<select class="form-select form-select-sm" data-prop="${esc(key)}">${opts.map(([v,l]) => `<option value="${esc(v)}" ${v===String(value)?'selected':''}>${esc(l)}</option>`).join('')}</select>`; }

  function imageThumb(src, alt='') {
    if (!src) return '<div class="small text-muted">Henüz görsel seçilmedi.</div>';
    return `<div class="qdms-image-thumb"><img src="${esc(src)}" alt="${esc(alt)}"></div>`;
  }

  // V3.3: opt-in data binding. The existing editor, joins and list refresh are untouched.
  const v33 = {sources:[],meta:new Map(),preview:new Map(),loading:false};
  const cellPreview=new Map();let previewTicket=0;
  async function refreshBoundPreview(){
    const ticket=++previewTicket,record=v332.recordId;v33.preview.clear();cellPreview.clear();
    const jobs=[],errors=[];
    for(const b of schema.blocks){
      const cfg=b.type==='paragraph'?b.inline_data:b.type==='field'?b.source_binding:b.type==='table'?b.table_design?.dynamic_rows:null;
      if(cfg?.source_key&&(b.type!=='table'||cfg.enabled)){
        const mode=v332Mode(cfg),val=mode==='active'?record:cfg.filter_value;
        const fields=[...new Set((b.type==='paragraph'?(cfg.items||[]).map(i=>i.field):b.type==='field'?[cfg.field]:Object.values(cfg.mapping||{})).filter(Boolean))];
        if(fields.length&&(mode==='all'||(cfg.filter_field&&val)))jobs.push(v33Fetch('records',{source_key:cfg.source_key,fields,filter_field:cfg.filter_field||'',filter_value:val||'',record_mode:mode}).then(data=>{if(ticket===previewTicket&&(b.type==='table'||data.count===1))v33.preview.set(b.id,data);}).catch(e=>errors.push(e.message)));
      }
      if(b.type==='table')for(const [pos,cb] of Object.entries(b.table_design?.cell_bindings||{})){
        const mode=v332Mode(cb),val=mode==='active'?record:cb.filter_value;
        if(cb.source_key&&cb.field&&cb.filter_field&&val)jobs.push(v33Fetch('records',{source_key:cb.source_key,fields:[cb.field],filter_field:cb.filter_field,filter_value:val,record_mode:mode}).then(data=>{if(ticket===previewTicket&&data.count===1)cellPreview.set(b.id+'#'+pos,String(cb.prefix||'')+String(data.rows?.[0]?.[0]??''));}).catch(e=>errors.push(e.message)));
      }
    }
    await Promise.all(jobs);if(ticket===previewTicket){renderPreview();if(errors.length)message.textContent='Bazı bağlantılar önizlenemedi: '+errors[0];}
  }
  // V3.3.5: universal sample-record context for any selected data source.
  const v332={source:'',key:'',label:'',recordId:'',choices:[],loading:false};
  const v332Input=document.getElementById('qdms-v332-active-request');
  const v332Status=document.getElementById('qdms-v332-context-status');
  const vContextSource=document.getElementById('qdms-context-source');
  const vContextKey=document.getElementById('qdms-context-key');
  const vContextLabel=document.getElementById('qdms-context-label');
  const v332Mode=binding=>['active','all'].includes(binding?.record_mode)?binding.record_mode:'manual';
  function v332ModeUI(binding,allowAll=false){
    const mode=v332Mode(binding);
    return prop('Kayıt seçim yöntemi',select('v332.record_mode',mode,[['active','Modülden gelen kayda göre doldur'],['manual','Sabit filtre değeri'],...(allowAll?[['all','Tüm listeyi getir']]:[])]))
      +(mode==='active'?'<div class="small text-muted mb-2">Üstteki örnek kaydın kimliği kullanılır. Bu seçim şablonun içerisine sabitlenmez.</div>':'');
  }
  function v332FilterUI(binding,source,label){
    if(v332Mode(binding)==='all')return '<div class="form-text">Filtre uygulanmaz; seçilen sütunların tüm kayıtları kullanılır.</div>';
    const active=v332Mode(binding)==='active';
    const fields=v33Fields(source);
    const candidate=fields.some(x=>x.key===binding.filter_field)?binding.filter_field:'';
    return prop(label,v33FieldChoice('filter_field',candidate,source,active?'Seçilen ana kayda bağlanan sütun':'Filtre alanı seç'))
      +(active?'<div class="form-text mb-2">Ana kaynaktaki kimlik ile burada seçilen ilişki sütununun aynı değerleri taşıması gerekir. Örnek: cihaz.id ↔ bakim.cihaz_id.</div>':prop('Önizleme için filtre değeri',`<input class="form-control form-control-sm" maxlength="120" data-v33="filter_value" value="${esc(binding.filter_value||'')}" placeholder="Kayıt kimliği veya kodu">`));
  }
  async function v332LoadRequests(){
    if (!v33Url || !vContextSource) return;
    vContextSource.innerHTML='<option value="">Ana kaynak seç</option>'+v33.sources.map(x=>`<option value="${esc(x.key)}">${esc(x.name)}</option>`).join('');
    v332Status.textContent='Ana veri kaynagini secin, kimlik ve gorunen alani belirleyin; Ana kaynağı forma kaydet ile saklayin.';
  }
  async function v332SetFields(){
    const source=v332.source;
    vContextKey.innerHTML='<option value="">Kimlik alanı seç</option>';
    vContextLabel.innerHTML='<option value="">Görünen alanı seç</option>';
    v332Input.innerHTML='<option value="">Önce alanları seç</option>';
    v332.recordId='';v332.choices=[];
    if(!source) return;
    try {
      v332Status.textContent='Kaynak alanları yükleniyor...';
      await v33Meta(source);
      if(source!==v332.source)return;
      const columns=v33Fields(source).filter(c=>!source.startsWith('context:')||c.key.startsWith('t0.'));
      vContextKey.innerHTML='<option value="">Kimlik alanı seç</option>'+columns.map(c=>`<option value="${esc(c.key)}">${esc(c.label||c.key)}</option>`).join('');
      vContextLabel.innerHTML='<option value="">Görünen alanı seç</option>'+columns.map(c=>`<option value="${esc(c.key)}">${esc(c.label||c.key)}</option>`).join('');
      const base=columns.find(c=>c.key===v33.meta.get(source)?.master_key)||columns.find(c=>c.key==='id')||columns.find(c=>c.key==='t0.id')||columns.find(c=>c.key.endsWith('.id'))||columns[0];
      const desc=columns.find(c=>(!source.startsWith('context:')||c.key.startsWith('t0.'))&&/name|title|code|label|adi|ad$/i.test(c.key))||base;
      if(base){v332.key=base.key;vContextKey.value=base.key;}
      if(desc){v332.label=desc.key;vContextLabel.value=desc.key;}
      const saved=schema.page.form_context;label2.replaceChildren(new Option('İkinci görünen alan (isteğe bağlı)',''),...columns.map(c=>new Option(c.label||c.key,c.key)));if(saved?.source===source)label2.value=saved.label2||'';
      if(saved?.source===source){if(columns.some(c=>c.key===saved.key))vContextKey.value=saved.key;if(columns.some(c=>c.key===saved.label))vContextLabel.value=saved.label;}
      await v332LoadChoices();
    } catch(error){v332Status.textContent='Alanlar okunamadı: '+error.message;}
  }
  let v401Page=1,v401Ticket=0;
  const v401Search=document.createElement('input');v401Search.className='form-control form-control-sm';v401Search.placeholder='Tüm kayıtlarda ara';v401Search.setAttribute('aria-label','Kayıt ara');
  const v401Nav=document.createElement('div');v401Nav.className='d-flex gap-2 mt-2';
  const v401Prev=document.createElement('button'),v401Next=document.createElement('button'),v401Go=document.createElement('button');
  for(const [button,label] of [[v401Prev,'Önceki'],[v401Next,'Sonraki'],[v401Go,'Ara']]){button.type='button';button.className='btn btn-sm btn-outline-secondary';button.textContent=label;}
  v401Nav.append(v401Search,v401Go,v401Prev,v401Next);v332Input?.parentElement.append(v401Nav);
  v401Go.addEventListener('click',()=>v332LoadChoices(1));v401Search.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();v332LoadChoices(1);}});
  v401Prev.addEventListener('click',()=>v332LoadChoices(Math.max(1,v401Page-1)));v401Next.addEventListener('click',()=>v332LoadChoices(v401Page+1));
  async function v332LoadChoices(page=1){
    if(typeof page!=='number')page=1;
    const ticket=++v401Ticket;v401Page=page;v401Prev.disabled=true;v401Next.disabled=true;
    v332.key=vContextKey.value;v332.label=vContextLabel.value;
    v332.recordId='';++previewTicket;v33.preview.clear();cellPreview.clear();renderPreview();renderProps();
    v332Input.innerHTML='<option value="">Kayıt seç</option>';
    if(!v332.source||!v332.key||!v332.label)return;
    try {
      v332Status.textContent='Örnek kayıtlar yükleniyor...';
      const data=await v33Fetch('context_choices',{source_key:v332.source,context_key:v332.key,context_label:v332.label,search:v401Search.value.trim(),page});
      if(ticket!==v401Ticket)return;
      v401Prev.disabled=page===1;v401Next.disabled=!data.has_more;
      v332.choices=data.items||[];if(label2.value){const extra=await v33Fetch('context_choices',{source_key:v332.source,context_key:v332.key,context_label:label2.value,search:'',page});if(ticket!==v401Ticket)return;const map=new Map((extra.items||[]).map(x=>[String(x.id),String(x.label).replace(/ \([^)]*\)$/,'')]));v332.choices=v332.choices.map(x=>({...x,label:x.label+(map.has(String(x.id))?' — '+map.get(String(x.id)): '')}));}
      v332Input.innerHTML='<option value="">Örnek kayıt seç</option>'+v332.choices.map(row=>`<option value="${esc(row.id)}">${esc(row.label)}</option>`).join('');
      v332Status.textContent=`${v332.choices.length} kayıt · Sayfa ${page}.`;
    }catch(error){if(ticket===v401Ticket)v332Status.textContent='Kayıtlar alınamadı: '+error.message;}
  }
  const saveContext=document.createElement('button');saveContext.type='button';saveContext.className='btn btn-sm btn-outline-primary mt-2';saveContext.textContent='Ana kaynağı forma kaydet';
  const modules403=JSON.parse(document.getElementById('qdms-form-modules')?.textContent||'{}');const moduleName=document.createElement('select');moduleName.className='form-select form-select-sm mt-2';moduleName.add(new Option('Modül atanmamış',''));for(const [key,label] of Object.entries(modules403))moduleName.add(new Option(label+' ('+key+')',key));const oldModule=schema.page.form_context?.module||'';if(oldModule&&!Object.hasOwn(modules403,oldModule))moduleName.add(new Option('Eski atama: '+oldModule,oldModule));moduleName.value=oldModule;const label2=document.createElement('select');label2.className='form-select form-select-sm mt-2';label2.title='İkinci görünen alan';label2.add(new Option('İkinci görünen alan (isteğe bağlı)',''));label2.addEventListener('change',()=>v332LoadChoices(1));
  const clearContext=document.createElement('button');clearContext.type='button';clearContext.className='btn btn-sm btn-outline-secondary mt-2 ms-2';clearContext.textContent='Ana kaynak atamasını kaldır';
  v332Input?.parentElement.append(label2,moduleName,saveContext,clearContext);
  clearContext.onclick=()=>{delete schema.page.form_context;moduleName.value='';remember();v332Status.textContent='Ana kaynak ataması kaldırıldı; şablonu kaydedin.';};
  saveContext.addEventListener('click',()=>{if(moduleName.value&&!Object.hasOwn(modules403,moduleName.value)){v332Status.textContent='Tanımlı modül seçin.';return;}if(!vContextSource.value||!vContextKey.value||!vContextLabel.value){v332Status.textContent='Kaynak ve alanları seçin.';return;}schema.page.form_context={source:vContextSource.value,key:vContextKey.value,label:vContextLabel.value,module:moduleName.value.trim(),...(label2.value?{label2:label2.value}:{})};remember();ps.value=schema.page.form_context.source;load402Palette();v332Status.textContent='Ana kaynak şablon tanımına kaydedildi. Örnek kayıt seçip belgeye alan bağlayın.';});
  vContextSource?.addEventListener('change',()=>{++v401Ticket;v401Search.value='';v332.source=vContextSource.value;v332.key='';v332.label='';v332SetFields();});
  vContextKey?.addEventListener('change',()=>{v401Search.value='';v332LoadChoices(1);});
  vContextLabel?.addEventListener('change',()=>{v401Search.value='';v332LoadChoices(1);});
  v332Input?.addEventListener('change',()=>{
    v332.recordId=v332Input.value;
    v33.preview.clear();cellPreview.clear();renderPreview();renderProps();refreshBoundPreview();
    v332Status.textContent=v332.recordId?'Örnek kayıt seçildi. Bağlı alanlar otomatik yenilenir.':'Henüz örnek kayıt seçilmedi.';
  });
  const v33Url = form.dataset.v33Url || '';
  const v33Fields = key => (v33.meta.get(key)?.columns || []).filter(col => !col.locked);
  const v33Choice = (key,value,list,placeholder) => `<select class="form-select form-select-sm" data-v33="${esc(key)}"><option value="">${esc(placeholder)}</option>${list.map(item=>`<option value="${esc(item.key)}" ${item.key===value?'selected':''}>${esc(item.label||item.name||item.key)}</option>`).join('')}</select>`;
  const v33SourceChoice = (value) => v33Choice('source_key',value,v33.sources.map(i=>({key:i.key,label:i.name})),v33.loading?'Kaynaklar yükleniyor...':'Veri kaynağı seç');
  const v33FieldChoice = (key,value,source,placeholder='Alan seç') => v33Choice(key,value,v33Fields(source),placeholder);
  function v33BindingUI(b) {
    if (!v33Url || !['field','table','paragraph'].includes(b.type)) return '';
    if (b.type==='paragraph') return v334InlineUI(b);
    const binding=b.type==='field'?(b.source_binding||{}):(b.table_design?.dynamic_rows||{});
    const source=binding.source_key||'';
    const fields=v33Fields(source);
    let result=`<section class="qdms-v33-panel"><h6>Canlı veri seçimi</h6><div class="small text-muted mb-2">İstediğin kaynağı bağla; üstten seçilen örnek kaydı kullan veya elle filtrele.</div>`
      + v332ModeUI(binding,b.type==='table')
      + prop('Veri kaynağı',v33SourceChoice(source))
      + v332FilterUI(binding,source,'Kayıt eşleştirme alanı');
    if (b.type==='field') {
      result+=prop('4. Gösterilecek veri sütunu',v33FieldChoice('field',binding.field||'',source,'Veri sütunu seç'));
    } else {
      result+='<div class="small fw-semibold mb-2">Tablo sütunlarını eşleştir</div>';
      result+=b.columns.map((label,i)=>prop(label||`Sütun ${i+1}`,v33Choice(`map_${i}`,String(binding.mapping?.[i]||''),fields,'Kaynak sütunu seç'))).join('');
    }
    const previewData=v33.preview.get(b.id);
    if (previewData) result+=`<div class="small text-muted mb-2">${esc(previewData.count)} kayıt bulundu.</div>`;
    result+=`<button type="button" class="btn btn-outline-primary btn-sm mb-2" data-v33-preview="1">Seçili kayıtla canlı önizle</button><div class="small text-muted">${esc(v33.meta.has(source)?'Kaynak alanları hazır.':(source?'Alan bilgileri yükleniyor...':'Veri kaynağı seçerek başla.'))}</div></section>`;
    return result;
  }
  // V3.3.1: one existing source can supply several inline fields in a paragraph.
  // These markers are template definitions; preview values never enter saved text.
  function v334InlineUI(b) {
    const d=b.inline_data||{};
    const source=d.source_key||'';
    const items=Array.isArray(d.items)?d.items:[];
    const fields=v33Fields(source);
    const choose=(key,value,options,placeholder)=>v33Choice(key,value,options,placeholder);
    let html='<section class="qdms-v33-panel"><h6>Metnin yanına canlı veri ekle</h6>'
      +(schema.page.form_context?.source?'<button type="button" class="btn btn-sm btn-outline-primary mb-2" data-use-main="1">Ana kaynağı bu paragrafa bağla</button>':'')
      +'<div class="small text-muted mb-2">Metni yaz; ardından imlecin bulunduğu yere dinamik veri ekle. Aynı paragrafta 8 alan kullanılabilir.</div>'
      +v332ModeUI(d)
      +prop('Veri kaynağı',v33SourceChoice(source))
      +v332FilterUI(d,source,'Kayıt eşleştirme alanı')
      +'<div class="small fw-semibold mb-2">Metne eklenecek alanlar</div>';
    items.forEach((item,i)=>{
      html+=`<div class="qdms-v334-inline-row"><span class="badge text-bg-light">Alan ${i+1}</span>${choose('inline_field_'+i,item.field||'',fields,'Veri sütunu seç')}<button class="btn btn-sm btn-outline-danger" type="button" data-inline-remove="${i}" title="Metinden ve listeden kaldır">×</button></div>`;
    });
    html+=`<button type="button" class="btn btn-sm btn-outline-secondary mb-2" data-inline-add="1" ${items.length>=8?'disabled':''}>+ İmleç konumuna veri alanı ekle</button>`
      +`<div><button type="button" class="btn btn-sm btn-outline-primary mb-2" data-v33-preview="1">Canlı önizle</button></div>`
      +`<div class="small text-muted">${esc(source?(v33.meta.has(source)?'Kaynak sütunları yüklendi.':'Kaynak alanları yükleniyor...'):'Önce veri kaynağı seç.')}</div></section>`;
    return html;
  }
  function v334InlinePreview(b) {
    const d=b.inline_data||{};
    const data=v33.preview.get(b.id);
    let text=esc(b.text||'');
    (d.items||[]).forEach(item=>{
      const idx=(data?.columns||[]).indexOf(item.field);
      const value=data && idx>=0 ? (data.rows?.[0]?.[idx]??'') : '';
      text=text.split(esc(item.token)).join(`<strong class="qdms-v334-inline-value">${esc(value)}</strong>`);
    });
    return text;
  }
  async function v33Fetch(mode, params={}) {
    const url=new URL(v33Url,window.location.href);
    url.searchParams.set('v33',mode);
    for (const [key,value] of Object.entries(params)) {
      if (Array.isArray(value)) value.forEach(v=>url.searchParams.append(`${key}[]`,v));
      else url.searchParams.set(key,String(value));
    }
    const response=await fetch(url.toString(),{credentials:'same-origin',headers:{Accept:'application/json'}});
    const data=await response.json();
    if (!response.ok) throw Error(data.message || Object.values(data.errors||{}).flat().join(' ') || 'Veri sorgusu başarısız.');
    return data;
  }
  async function v33Meta(source) {
    if (!source || v33.meta.has(source)) return;
    const meta=await v33Fetch('describe',{source_key:source});
    v33.meta.set(source,meta);
    if (source === (block(selected)?.source_binding?.source_key || block(selected)?.table_design?.dynamic_rows?.source_key || block(selected)?.inline_data?.source_key)) renderProps();
  }
  async function v33Sources() {
    if (!v33Url) return;
    v33.loading=true;
    try {
      const data=await v33Fetch('sources');
      v33.sources=data.sources||[];
      sources402();
      const sources=new Set(schema.blocks.map(b=>b.type==='field'?b.source_binding?.source_key:b.type==='table'?b.table_design?.dynamic_rows?.source_key:b.type==='paragraph'?b.inline_data?.source_key:'').filter(Boolean));
      await Promise.all([...sources].map(key=>v33Meta(key).catch(()=>{})));
      renderProps();
      await v332LoadRequests();
      if(schema.page.form_context?.source){vContextSource.value=schema.page.form_context.source;v332.source=vContextSource.value;if(v332.source)await v332SetFields();}

    } catch(error) {message.textContent='Canlı kaynaklar yüklenemedi: '+error.message;}
    finally {v33.loading=false;}
  }
  function v33TablePreview(b) {
    const data=v33.preview.get(b.id);
    if (!data || !Array.isArray(data.rows)) return tableHtml(b);
    const dyn=b.table_design?.dynamic_rows||{};
    if (!dyn.enabled) return tableHtml(b);
    const columns=b.columns||[];
    const map=dyn.mapping||{};
    const index=new Map((data.columns||[]).map((key,i)=>[key,i]));
    const templateRow=(b.rows||[])[Number(dyn.template_row)||0]||[];
    let rows=data.rows.map(row=>columns.map((_,c)=>map[c] ? (row[index.get(map[c])]??'') : (templateRow[c]??'')));
    const p=dyn.presentation;if(p){if(p.limit>0)rows=rows.slice(0,p.limit);if(!rows.length&&p.empty==='hide')return '';if(!rows.length&&p.empty==='message')return '<p>Kayıt bulunamadı.</p>';if(rows.length&&p.layout!=='rows'){
      const tbl=(head,matrix)=>'<table class="qdms-preview-table qdms-fit-table"><thead><tr>'+head.map(x=>'<th>'+esc(x)+'</th>').join('')+'</tr></thead><tbody>'+matrix.map(r=>'<tr>'+r.map(c=>'<td>'+esc(c??'')+'</td>').join('')+'</tr>').join('')+'</tbody></table>';
      if(p.layout==='horizontal'){let text='';for(let i=0;i<rows.length;i+=5){const part=rows.slice(i,i+5);text+=tbl(['Alan',...part.map((_,j)=>'Kayıt '+(i+j+1))],columns.map((h,j)=>[h,...part.map(r=>r[j])]));}return text;}
      return '<div style="display:grid;grid-template-columns:'+(p.layout==='cards'?'repeat(2,minmax(0,1fr))':'1fr')+';gap:8px">'+rows.map((r,i)=>tbl(['Alan','Kayıt '+(i+1)],columns.map((h,j)=>[h,r[j]]))).join('')+'</div>';
    }}
    const templateIndex=Math.max(0,Math.min((b.rows||[]).length-1,Number(dyn.template_row)||0));
    const original=b.rows||[];
    const display=[...original.slice(0,templateIndex),...rows,...original.slice(templateIndex+1)];
    const widths=columns.map((_,i)=>tableClamp((b.table_design?.widths||[])[i],40,600,120));const total=widths.reduce((a,b)=>a+b,0)||1;
    return `<div class="qdms-v33-note">Canlı önizleme • ${data.count} kayıt</div><table class="qdms-preview-table qdms-fit-table"><colgroup>${widths.map(w=>`<col style="width:${w/total*100}%">`).join('')}</colgroup><thead><tr>${columns.map(c=>`<th>${esc(c)}</th>`).join('')}</tr></thead><tbody>${display.map(r=>`<tr>${r.map(cell=>`<td>${esc(cell)}</td>`).join('')}</tr>`).join('')}</tbody></table>`;
  }
  function v33FieldPreview(b) {
    const data=v33.preview.get(b.id);
    if (!data) return `<span class="qdms-preview-field">${esc(b.label)}: ${b.source_binding?.source_key?'':`<span class="text-muted">[${esc(b.field_type)}]</span>`}</span>`;
    return `<span class="qdms-preview-field">${esc(b.label)}: <strong>${esc(data.rows?.[0]?.[0]??'Kayıt bulunamadı')}</strong></span>`;
  }
  function renderProps() {
    const b = block(selected);
    if (!b) {
      props.innerHTML = '<p class="text-muted small">Bir blok seç veya soldan blok ekle.</p>';
      return;
    }
    let html = `<div class="badge text-bg-secondary mb-3">${esc(labels[b.type] || b.type)}</div>`;
    if (b.type === 'revision_history') html += '<div class="alert alert-info small">Yalnızca bu bloğun bulunduğu dokümanda, o dokümanın yayımlanmış revizyonları otomatik listelenir. Taslak kayıtları gösterilmez.</div>'
      + prop('Tablo başlığı', input('title', b.title || 'REVİZYON GEÇMİŞİ'))
      + prop('Sütun başlıkları ( | ile ayır)', input('columns', (b.columns || []).join(' | ')))
      + prop('Genişlik (%)', `<input type="number" min="40" max="100" step="5" class="form-control form-control-sm" data-prop="width_percent" value="${esc(b.width_percent ?? 100)}">`);
    if (b.type === 'heading') html += prop('Başlık seviyesi', select('level', String(b.level), [1,2,3,4].map(n => [String(n), 'H'+n]))) + prop('Başlık metni', input('text', b.text));
    if (b.type === 'paragraph') html += prop('Paragraf metni', textarea('text', b.text, 7)) + v33BindingUI(b);
    if (b.type === 'bullet_list' || b.type === 'ordered_list') html += prop('Her satır bir madde — iki boşluk alt seviye', textarea('items', itemLines(b.items), 8));
    if (b.type === 'table') html += prop('Sütun başlıkları ( | ile ayır)', input('columns', (b.columns || []).join(' | '))) + prop('Satırlar (her satırda | ile ayır)', textarea('rows', rowsText(b.rows), 7)) + tableEditor(b) + v33BindingUI(b);
    if (b.type === 'field') {
      html += prop('Alan anahtarı (benzersiz: kucuk_harf)', input('key', b.key))
        + prop('Ekran etiketi', input('label', b.label))
        + prop('Alan türü', select('field_type', b.field_type, [['text','Kısa metin'],['textarea','Uzun metin'],['number','Sayı'],['date','Tarih'],['select','Seçim'],['checkbox','Onay kutusu']]))
        + `<label class="form-check mb-3"><input type="checkbox" class="form-check-input" data-prop="required" ${b.required ? 'checked' : ''}><span class="form-check-label">Zorunlu</span></label>`
        + (b.field_type === 'select' ? prop('Seçenekler (her satıra bir)', textarea('options', (b.options || []).join('\n'), 4)) : '');
    }
    if (b.type === 'field') html += v33BindingUI(b);
    if (b.type === 'image') {
      html += '<hr><h6 class="small">Görsel ayarları</h6>'
        + prop('Görsel yükle', `<input type="file" accept="image/*" class="form-control form-control-sm" data-image-upload="1"><div class="form-text">PNG, JPG, WEBP. Sistem kayıtta görseli otomatik küçültür ve şablon içinde saklar.</div>`)
        + imageThumb(b.src, b.alt)
        + `<div class="d-flex gap-2 flex-wrap mb-3 mt-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-image-replace="1">Dosya seç</button><button type="button" class="btn btn-sm btn-outline-danger" data-image-clear="1" ${b.src ? '' : 'disabled'}>Görseli kaldır</button></div>`
        + prop('Alternatif metin', input('alt', b.alt || ''))
        + prop('Açıklama / Alt yazı', input('caption', b.caption || ''))
        + prop('Genişlik (%)', `<input type="range" min="15" max="100" step="5" value="${esc(b.width_percent ?? 70)}" data-prop="width_percent" class="form-range"><div class="small text-muted"><span data-width-preview="1">${esc(b.width_percent ?? 70)}</span>%</div>`)
        + prop('Hizalama', select('align', b.align || 'center', [['left','Sol'],['center','Orta'],['right','Sağ']]))
        + prop('Yerleşim', select('fit', b.fit || 'contain', [['contain','Sığdır'],['cover','Doldur / kırp'],['fill','Tam doldur']]))
        + ((b.natural_width && b.natural_height) ? `<div class="small text-muted">Kaynak boyut: ${esc(b.natural_width)} × ${esc(b.natural_height)} px</div>` : '');
    }
    if (b.type === 'flowchart') {
      if (!b.nodes) b.nodes = [];
      if (!b.edges) b.edges = [];
      if (!b.nodes.some(n => n.id === activeFlowNode)) activeFlowNode = b.nodes[0]?.id || null;
      const current = b.nodes.find(n => n.id === activeFlowNode);
      const opts = b.nodes.map(n => [n.id, `${n.label || n.id} (${n.id})`]);
      html += '<hr><h6 class="small">Akış şeması</h6>'
        + prop('Şema adı', input('title', b.title || ''))
        + prop('Sayfa genişliği (%)', `<input type="range" min="40" max="100" step="5" value="${esc(b.width_percent ?? 100)}" data-prop="width_percent" class="form-range">`)
        + `<div class="small text-muted mb-2">Şekilleri önizleme alanında fareyle sürükleyerek yerleştirebilirsin.</div>`
        + `<div class="d-flex gap-2 flex-wrap mb-3"><button type="button" class="btn btn-sm btn-outline-primary" data-flow-add="start">+ Başlangıç / Bitiş</button><button type="button" class="btn btn-sm btn-outline-primary" data-flow-add="process">+ İşlem</button><button type="button" class="btn btn-sm btn-outline-primary" data-flow-add="decision">+ Karar</button></div>`
        + prop('Düzenlenecek şekil', select('flow.active', activeFlowNode || '', [['','Şekil seç'], ...opts]))
        + (current ? prop('Şekil türü', select('flow.shape', current.shape, [['start','Başlangıç'],['process','İşlem'],['decision','Karar'],['end','Bitiş']]))
            + prop('Şekil metni', input('flow.label', current.label))
            + `<div class="d-flex gap-2 mb-3"><button type="button" class="btn btn-sm btn-outline-danger" data-flow-remove-node="1">Seçili şekli sil</button></div>` : '')
        + '<hr><h6 class="small">Bağlantılar</h6>'
        + prop('Başlangıç şekli', select('flow.from', b.nodes[0]?.id || '', opts))
        + prop('Hedef şekil', select('flow.to', b.nodes[1]?.id || '', opts))
        + prop('Ok etiketi', input('flow.edgeLabel', ''))
        + `<button type="button" class="btn btn-sm btn-outline-primary mb-3" data-flow-connect="1" ${b.nodes.length < 2 ? 'disabled' : ''}>+ Bağlantı oku ekle</button>`
        + `<div class="qdms-flow-edges">${b.edges.map((edge,idx) => `<div class="d-flex align-items-center justify-content-between gap-2 mb-2"><span class="small">${esc(edge.from)} → ${esc(edge.to)} ${edge.label ? '(' + esc(edge.label) + ')' : ''}</span><button type="button" class="btn btn-sm btn-outline-danger" data-flow-remove-edge="${idx}">×</button></div>`).join('') || '<span class="small text-muted">Henüz bağlantı yok.</span>'}</div>`;
    }
    if (b.type === 'heading' || b.type === 'paragraph') {
      const st = b.style || {};
      html += '<hr><h6 class="small">Metin biçimlendirme</h6>'
        + prop('Yazı tipi', select('style.font', st.font || 'DejaVu Sans', [['DejaVu Sans','DejaVu Sans'],['Arial','Arial'],['Times New Roman','Times New Roman'],['Georgia','Georgia']]))
        + prop('Punto (8–24)', `<input type="number" min="8" max="24" step="1" class="form-control form-control-sm" data-prop="style.size" value="${esc(st.size ?? (b.type === 'heading' ? 14 : 10))}">`)
        + prop('Hizalama', select('style.align', st.align || 'left', [['left','Sol'],['center','Orta'],['right','Sağ'],['justify','İki yana yasla']]))
        + `<label class="form-check mb-3"><input type="checkbox" class="form-check-input" data-prop="style.full_width" ${st.full_width !== false ? 'checked' : ''}><span class="form-check-label">Tam genişlik</span></label>`;
    }
    if (b.type === 'divider' || b.type === 'page_break') html += '<p class="small text-muted">Bu blok içerik alanını ayırır.</p>';
    props.innerHTML = html;
  }

  function updateSelect() {
    renderList();
    renderProps();
    renderPreview();
  }

  function headings() {
    const nums = [0,0,0,0], map = {};
    for (const b of schema.blocks) if (b.type === 'heading') {
      const l = Math.max(1, Math.min(4, Number(b.level) || 1));
      if (l > 1) for (let i=0; i<l-1; i++) if (nums[i] === 0) nums[i] = 1;
      nums[l-1]++;
      for (let i=l; i<4; i++) nums[i] = 0;
      map[b.id] = nums.slice(0,l).join('.');
    }
    return map;
  }

  function previewList(b, ordered) {
    const counters = [0,0,0,0];
    return `<div class="qdms-preview-list">${(b.items || []).map(item => {
      const lv = Math.max(0, Math.min(3, Number(item.level) || 0));
      if (ordered) {
        counters[lv]++;
        for (let j=lv+1; j<4; j++) counters[j] = 0;
      }
      const symbol = ordered ? (counters[lv] + '.') : '•';
      return `<div style="padding-left:${lv*20}px"><span style="display:inline-block;min-width:20px">${symbol}</span>${esc(item.text)}</div>`;
    }).join('')}</div>`;
  }

  function previewStyle(b) {
    const st = b.style || {};
    const fonts = ['DejaVu Sans','Arial','Times New Roman','Georgia'];
    const family = fonts.includes(st.font) ? st.font : 'DejaVu Sans';
    const size = Number.isFinite(Number(st.size)) ? Math.max(8, Math.min(24, Number(st.size))) : (b.type === 'heading' ? 14 : 10);
    const align = ['left','center','right','justify'].includes(st.align) ? st.align : 'left';
    return `font-family:'${family}',sans-serif;font-size:${size}pt;text-align:${align};width:${st.full_width === false ? 85 : 100}%`;
  }

  function previewImage(b) {
    const align = ['left','center','right'].includes(b.align) ? b.align : 'center';
    const fit = ['contain','cover','fill'].includes(b.fit) ? b.fit : 'contain';
    const width = Math.max(15, Math.min(100, Number(b.width_percent) || 70));
    const caption = b.caption ? `<figcaption class="qdms-preview-image-caption">${esc(b.caption)}</figcaption>` : '';
    if (!b.src) {
      return `<div class="qdms-preview-image is-empty align-${align}"><div class="qdms-preview-image-placeholder" style="width:${width}%">[ Görsel seçilmedi ]</div>${caption}</div>`;
    }
    return `<figure class="qdms-preview-image align-${align}"><img src="${esc(b.src)}" alt="${esc(b.alt || b.caption || 'Görsel')}" style="width:${width}%;object-fit:${fit};">${caption}</figure>`;
  }

  const flowClamp = (num, min, max) => Math.max(min, Math.min(max, Number(num) || min));
  const flowPoint = (a,b) => {
    const dx = b.x - a.x, dy = b.y - a.y;
    // Ports at the boundary of each node; no arbitrary HTML is rendered.
    if (Math.abs(dx) > Math.abs(dy) * 1.5) return [a.x + Math.sign(dx) * 86, a.y, b.x - Math.sign(dx) * 86, b.y];
    return [a.x, a.y + Math.sign(dy) * 28, b.x, b.y - Math.sign(dy) * 28];
  };
  function renderFlowchart(b) {
    const nodes = Array.isArray(b.nodes) ? b.nodes : [];
    const edges = Array.isArray(b.edges) ? b.edges : [];
    const indexed = new Map(nodes.map(n => [n.id,n]));
    const arrows = edges.map((edge,idx) => {
      const a = indexed.get(edge.from), c = indexed.get(edge.to);
      if (!a || !c || a.id === c.id) return '';
      const [x1,y1,x2,y2] = flowPoint(a,c);
      const angle = Math.atan2(y2-y1,x2-x1), tipX = x2-9*Math.cos(angle), tipY = y2-9*Math.sin(angle);
      const wingX = 5*Math.sin(angle), wingY = -5*Math.cos(angle);
      const txtX = (x1+x2)/2, txtY = (y1+y2)/2 - 6;
      return `<g><path d="M${x1},${y1} L${x2},${y2}" fill="none" stroke="#60758a" stroke-width="2"/><path d="M${x2},${y2} L${tipX+wingX},${tipY+wingY} L${tipX-wingX},${tipY-wingY} Z" fill="#60758a"/>${edge.label ? `<text x="${txtX}" y="${txtY}" text-anchor="middle" font-size="12" fill="#41586e">${esc(edge.label)}</text>` : ''}</g>`;
    }).join('');
    const shapes = nodes.map(n => {
      const x = flowClamp(n.x,95,505), y = flowClamp(n.y,34,366);
      let shape='';
      if (n.shape === 'decision') shape=`<polygon points="${x},${y-36} ${x+83},${y} ${x},${y+36} ${x-83},${y}" fill="#fff5dc" stroke="#c49b41" stroke-width="2"/>`;
      else if (n.shape === 'start' || n.shape === 'end') shape=`<rect x="${x-83}" y="${y-27}" width="166" height="54" rx="27" fill="#e4f1e8" stroke="#4c9670" stroke-width="2"/>`;
      else shape=`<rect x="${x-83}" y="${y-27}" width="166" height="54" rx="7" fill="#e8f0fa" stroke="#668dbf" stroke-width="2"/>`;
      const line = String(n.label || '').slice(0,120);
      const parts = line.match(/.{1,25}(?:\s|$)/gu) || [line];
      const center = parts.slice(0,3).map((part,i)=>`<tspan x="${x}" dy="${i===0?0:15}">${esc(part.trim())}</tspan>`).join('');
      const textY = y - (Math.min(parts.length,3)-1)*7;
      return `<g class="qdms-flow-node ${n.id===activeFlowNode && selected===b.id ? 'is-active':''}" data-flow-node="${esc(n.id)}" data-flow-block="${esc(b.id)}" style="cursor:move" tabindex="0" role="button" aria-label="${esc(n.label)}">${shape}<text x="${x}" y="${textY}" text-anchor="middle" font-size="12" fill="#26374c" pointer-events="none">${center}</text></g>`;
    }).join('');
    const width=flowClamp(b.width_percent || 100,40,100);
    return `<section class="qdms-flowchart-preview" data-flow-block="${esc(b.id)}" style="width:${width}%"><div class="qdms-flowchart-title">${esc(b.title || 'İş Akışı')}</div><svg viewBox="0 0 600 400" width="100%" role="img" aria-label="${esc(b.title || 'İş akış şeması')}" xmlns="http://www.w3.org/2000/svg"><rect width="600" height="400" fill="#fff"/>${arrows}${shapes}</svg></section>`;
  }

  function renderPreview() {
    preview.style.setProperty("--qdms-page-width", (schema.page.size==="A3"?(schema.page.orientation==="landscape"?420:297):(schema.page.orientation==="landscape"?297:210))+"mm");
    const h = schema.header, f = schema.footer, n = headings();
    let html = `<div class="qdms-preview-head"><div>${h.logo ? (form.dataset.logoUrl ? `<img src="${esc(form.dataset.logoUrl)}" alt="Logo" style="max-width:56px;max-height:46px">` : '[LOGO]') : ''}</div><strong>${h.title ? esc(document.getElementById('qdms-name').value || 'DOKÜMAN BAŞLIĞI') : ''}</strong><div class="qdms-preview-meta">${h.document_no ? 'Dok. No: PR-001\n' : ''}${h.revision ? 'Rev: 00\n' : ''}${h.publish_date ? 'Yayın: [Tarih]' : ''}</div></div>`;
    for (const b of schema.blocks) {
      html += `<section class="qd402-block" data-qd402-block="${esc(b.id)}"><button type="button" class="qd402-handle" draggable="true" title="Bloğu taşı">↕</button>`;
      if (b.type === 'heading') html += `<div class="qdms-preview-heading" style="${previewStyle(b)}">${esc(n[b.id])}. ${esc(b.text)}</div>`;
      if (b.type === 'paragraph') html += `<div class="qdms-preview-p" style="${previewStyle(b)}">${v334InlinePreview(b) || '<em class="text-muted">[Metin alanı]</em>'}</div>`;
      if (b.type === 'bullet_list') html += previewList(b, false);
      if (b.type === 'ordered_list') html += previewList(b, true);
      if (b.type === 'table') html += v33TablePreview(b);
      if (b.type === 'revision_history') html += `<section style="width:${Math.max(40,Math.min(100,Number(b.width_percent)||100))}%"><strong>${esc(b.title||'REVİZYON GEÇMİŞİ')}</strong><table class="qdms-preview-table"><thead><tr>${(b.columns||['Revizyon','Yayın Tarihi','Değişiklik Açıklaması']).slice(0,3).map(c=>`<th>${esc(c)}</th>`).join('')}</tr></thead><tbody><tr><td colspan="3" class="text-muted small">Doküman oluşturulup yayımlandığında bu dokümanın revizyonları otomatik gelir.</td></tr></tbody></table></section>`;
      if (b.type === 'field') html += v33FieldPreview(b);
      if (b.type === 'image') html += previewImage(b);
      if (b.type === 'flowchart') html += renderFlowchart(b);
      if (b.type === 'divider') html += '<hr>';
      if (b.type === 'page_break') html += '<div class="qdms-preview-pagebreak">— SAYFA SONU —</div>';
      html+='</section>';
    }
    html += `<div class="qdms-preview-footer"><span>${f.approvals ? 'Hazırlayan / Kontrol Eden / Onaylayan' : ''}</span><span>${f.page_number ? 'Sayfa 1 / ?' : ''}</span></div>`;
    preview.innerHTML = html;
    const target=preview.dataset.q423Target; if(target){try{const t=JSON.parse(target);const w=[...preview.querySelectorAll('[data-qd402-block]')].find(x=>x.dataset.qd402Block===t.id);if(w){w.classList.add('q421-selected');if(t.r!==null)w.querySelector(`[data-tb-r="${t.r}"][data-tb-c="${t.c}"]`)?.classList.add('q422-cell-selected');}}catch(_){}}
  }

  // V4.02: preview editing and source palette; existing schema is authoritative.
  const p402=document.createElement('section');p402.className='border rounded p-2 mb-2 qd402-palette';
  p402.innerHTML='<strong>Canlı veri paleti</strong><div class="small text-muted">Belgede hücre veya paragraf seç, ardından alana tıkla ya da sürükle. Paragrafta ekleme sona yapılır.</div><select class="form-select form-select-sm mt-2" data-p402-source></select><select class="form-select form-select-sm mt-1" data-p402-key></select><input class="form-control form-control-sm mt-1" data-p402-search placeholder="Sütun ara"><div data-p402-fields class="qd402-fields"></div><div class="small mt-1"><button type="button" class="btn btn-sm btn-outline-secondary" data-p402-all>Tümünü seç</button> <button type="button" class="btn btn-sm btn-outline-secondary" data-p402-none>Seçimi temizle</button></div><button type="button" draggable="true" data-p402-list class="btn btn-sm btn-outline-primary mt-1">Seçili sütunları canlı tablo olarak ekle</button><label class="small ms-2"><input type="checkbox" data-p402-related> Sadece aktif kayıt</label><div data-p402-status class="small text-muted" role="status"></div>';
  preview.parentElement.before(p402);
  const ps=p402.querySelector('[data-p402-source]'),pk=p402.querySelector('[data-p402-key]'),pf=p402.querySelector('[data-p402-fields]'),pq=p402.querySelector('[data-p402-search]'),pt=p402.querySelector('[data-p402-status]');
  const chosen402=new Set();
  const palette403=new Map();let order403=[];
  function draw402Fields(){const q=pq.value.toLocaleLowerCase('tr');pf.replaceChildren();for(const f of order403.map(k=>v33Fields(ps.value).find(f=>f.key===k)).filter(Boolean)){if(!String(f.label||f.key).toLocaleLowerCase('tr').includes(q))continue;const btn=document.createElement('button');btn.type='button';btn.draggable=true;btn.className='btn btn-sm btn-outline-secondary';btn.dataset.p402Field=f.key;btn.textContent=f.label||f.key;btn.title='Seçili hedefe bağla';const action=document.createElement('span');action.className='q423-bind-label';action.textContent='Bağla';btn.append(action);const row=document.createElement('div');row.className='q425-field-row';const check=document.createElement('input');check.type='checkbox';check.checked=chosen402.has(f.key);check.setAttribute('aria-label','Tablo sütunu: '+(f.label||f.key));check.addEventListener('change',()=>{if(check.checked)chosen402.add(f.key);else chosen402.delete(f.key);});row.append(check,btn);pf.append(row);const cfg=palette403.get(f.key)||{header:f.label||f.key,width:120};palette403.set(f.key,cfg);const tools=document.createElement('div');tools.className='q403-template-col';const alias=document.createElement('input');alias.type='text';alias.className='form-control form-control-sm';alias.value=cfg.header;alias.maxLength=180;alias.title='Görünen sütun başlığı';alias.oninput=()=>cfg.header=alias.value;const width=document.createElement('input');width.type='number';width.min=40;width.max=600;width.value=cfg.width;width.className='form-control form-control-sm';width.title='Genişlik ağırlığı';width.onchange=()=>cfg.width=tableClamp(width.value,40,600,120);for(const [dir,txt] of [[-1,'↑'],[1,'↓']]){const move=document.createElement('button');move.type='button';move.className='btn btn-sm btn-outline-secondary';move.textContent=txt;move.onclick=()=>{const i=order403.indexOf(f.key),j=i+dir;if(j>=0&&j<order403.length){[order403[i],order403[j]]=[order403[j],order403[i]];draw402Fields();}};tools.append(move);}tools.prepend(alias,width);pf.append(tools);}}
  async function load402Palette(){const source=ps.value;chosen402.clear();palette403.clear();order403=[];pk.replaceChildren(new Option('İlişki sütunu seç',''));pf.replaceChildren();if(!source)return;try{await v33Meta(source);if(source!==ps.value)return;const fields=v33Fields(source);order403=fields.map(f=>f.key);for(const f of fields){pk.add(new Option(f.label||f.key,f.key));chosen402.add(f.key);}const ctx=schema.page.form_context;if(ctx?.source===source&&fields.some(f=>f.key===ctx.key))pk.value=ctx.key;draw402Fields();pt.textContent='';}catch(e){pt.textContent=e.message;}}
  function sources402(){const prev=ps.value;ps.replaceChildren(new Option('Veri kaynağı seç',''));for(const x of v33.sources)ps.add(new Option(x.name,x.key));ps.value=prev||schema.page.form_context?.source||'';load402Palette();}
  ps.addEventListener('change',load402Palette);pq.addEventListener('input',draw402Fields);
  let drag402=null,target422=null;
  p402.querySelector('[data-p402-all]').addEventListener('click',()=>{for(const f of v33Fields(ps.value))chosen402.add(f.key);draw402Fields();});
  p402.querySelector('[data-p402-none]').addEventListener('click',()=>{chosen402.clear();draw402Fields();});
  p402.insertAdjacentHTML('beforeend','<div class="border-top mt-2 pt-2"><label class="small">İlişkili kayıt yerleşimi</label><select class="form-select form-select-sm" data-t403-layout><option value="rows">Otomatik satırlar</option><option value="vertical">Alt alta bloklar</option><option value="horizontal">Yan yana sütunlar</option><option value="cards">Yan yana kartlar</option></select><label class="small">Kayıt sayısı (0: tümü)</label><input class="form-control form-control-sm" type="number" min="0" max="200" value="0" data-t403-limit><label class="small">Kayıt yoksa</label><select class="form-select form-select-sm" data-t403-empty><option value="table">Boş tablo</option><option value="hide">Gizle</option><option value="message">Kayıt bulunamadı</option></select></div>');
  const table403Options=()=>({layout:p402.querySelector('[data-t403-layout]').value,limit:Math.max(0,Math.min(200,Number(p402.querySelector('[data-t403-limit]').value)||0)),empty:p402.querySelector('[data-t403-empty]').value,sort:'',direction:'asc'});
  p402.querySelector('[data-p402-list]').addEventListener('click' ,()=>{drag402={kind:'list',source:ps.value,key:pk.value,related:p402.querySelector('[data-p402-related]').checked,columns:order403.filter(k=>chosen402.has(k)),presentation:table403Options()};preview.dispatchEvent(new Event('drop',{bubbles:true,cancelable:true}));});
  pf.addEventListener('click',e=>{const f=e.target.closest('[data-p402-field]');if(!f)return;if(!target422){pt.textContent='Önce belgede paragraf veya veri hücresi seçin.';return;}const w=[...preview.querySelectorAll('[data-qd402-block]')].find(x=>x.dataset.qd402Block===target422.id);const target=target422.r===null?w:w?.querySelector(`[data-tb-r="${target422.r}"][data-tb-c="${target422.c}"]`);if(!target)return;drag402={kind:'field',source:ps.value,key:pk.value,field:f.dataset.p402Field};target.dispatchEvent(new Event('drop',{bubbles:true,cancelable:true}));});
  p402.addEventListener('dragstart',e=>{const f=e.target.closest('[data-p402-field]'),all=e.target.closest('[data-p402-list]');if(!ps.value||(!f&&!all)){e.preventDefault();return;}drag402={kind:all?'list':'field',source:ps.value,key:pk.value,field:f?.dataset.p402Field,related:p402.querySelector('[data-p402-related]').checked,columns:order403.filter(k=>chosen402.has(k)),presentation:table403Options()};e.dataTransfer.setData('text/qdms402','template');e.dataTransfer.effectAllowed='copy';});
  preview.addEventListener('dragstart',e=>{const h=e.target.closest('.qd402-handle');if(!h)return;drag402={kind:'move',id:h.closest('[data-qd402-block]').dataset.qd402Block};e.dataTransfer.setData('text/qdms402','template');e.dataTransfer.effectAllowed='move';});
  document.addEventListener('dragend',()=>{drag402=null;preview.classList.remove('qd402-drop');});
  preview.addEventListener('dragover',e=>{if(drag402){e.preventDefault();preview.classList.add('qd402-drop');e.dataTransfer.dropEffect=drag402.kind==='move'?'move':'copy';}});
  function commit402(b){selected=b.id;v33.preview.delete(b.id);for(const k of cellPreview.keys())if(k.startsWith(b.id+'#'))cellPreview.delete(k);remember();updateSelect();refreshBoundPreview();}
  preview.addEventListener('click',e=>{const w=e.target.closest('[data-qd402-block]');if(!w||e.target.closest('[data-flow-block]'))return;const b=block(w.dataset.qd402Block);if(!b)return;selected=b.id;const c=e.target.closest('[data-tb-r][data-tb-c]');target422={id:b.id,r:c?Number(c.dataset.tbR):null,c:c?Number(c.dataset.tbC):null};preview.dataset.q423Target=JSON.stringify(target422);if(c&&b.type==='table'){const t=tableSelection(b);t.r=Number(c.dataset.tbR);t.c=Number(c.dataset.tbC);t.endR=t.endC=null;}for(const n of preview.querySelectorAll('.q422-cell-selected'))n.classList.remove('q422-cell-selected');if(c&&Number(c.dataset.tbR)>=0)c.classList.add('q422-cell-selected');renderList();renderProps();});
  preview.addEventListener('dblclick',e=>{const w=e.target.closest('[data-qd402-block]');const b=w&&block(w.dataset.qd402Block);if(!b)return;const c=e.target.closest('[data-tb-r][data-tb-c]');if(c&&b.type==='table'&&!b.table_design?.dynamic_rows?.enabled){const r=Number(c.dataset.tbR),col=Number(c.dataset.tbC);if(r>=0&&!b.rows[r])return;window.QdmsEditInline421?.(c,tableCell(b,r,col),value=>{setTableCell(b,r,col,value);commit402(b);});}else if(['heading','paragraph'].includes(b.type)&&!b.inline_data?.items?.length){window.QdmsEditInline421?.(w,b.text||'',value=>{b.text=value;commit402(b);});}else{props.scrollIntoView({block:'nearest'});}});
  preview.addEventListener('drop',e=>{const d=drag402;if(!d)return;e.preventDefault();drag402=null;preview.classList.remove('qd402-drop');const w=e.target.closest('[data-qd402-block]'),b=w&&block(w.dataset.qd402Block);const before=w&&e.clientY<w.getBoundingClientRect().top+w.offsetHeight/2;
    if(d.kind==='move'){const moving=block(d.id);if(!moving||moving===b)return;schema.blocks.splice(schema.blocks.indexOf(moving),1);schema.blocks.splice(b?schema.blocks.indexOf(b)+(before?0:1):schema.blocks.length,0,moving);commit402(moving);return;}
    const allFields=v33Fields(d.source);const fields=d.kind==='list'?(d.columns||allFields.map(f=>f.key)).map(k=>allFields.find(f=>f.key===k)).filter(Boolean):allFields;if(!fields.length){pt.textContent='Kaynak ve en az bir sütun seçin.';return;}
    if(d.kind==='list'){if(schema.blocks.length>=250||d.related&&!allFields.some(f=>f.key===d.key)){pt.textContent='İlişki sütunu seçin veya blok sınırını kontrol edin.';return;}const n=newBlock('table');n.columns=fields.map(f=>palette403.get(f.key)?.header.trim()||f.label||f.key);n.rows=[fields.map(()=> '')];tableDesign(n).widths=fields.map(f=>palette403.get(f.key)?.width||120);tableDesign(n).dynamic_rows={enabled:true,source_key:d.source,filter_field:d.related?d.key:'',filter_value:'',record_mode:d.related?'active':'all',template_row:0,mapping:Object.fromEntries(fields.map((f,i)=>[i,f.key])),presentation:d.presentation||table403Options()};schema.blocks.splice(b?schema.blocks.indexOf(b)+(before?0:1):schema.blocks.length,0,n);commit402(n);return;}
    if(!b||!fields.some(f=>f.key===d.field)||!fields.some(f=>f.key===d.key)){pt.textContent='Bir hedef ve geçerli ilişki sütunu seçin.';return;}
    const common={source_key:d.source,filter_field:d.key,filter_value:'',record_mode:'active'};
    if(b.type==='paragraph'){const old=b.inline_data;if(old?.items?.length&&(old.source_key!==d.source||old.filter_field!==d.key||v332Mode(old)!=='active'||old.items.length>=8)){pt.textContent='Bu paragraf farklı kaynağa bağlı veya alan sınırında.';return;}const cfg=old?.items?.length?old:{...common,items:[]};let n=1;while(String(b.text).includes(`[[VERI${n}]]`))n++;const token=`[[VERI${n}]]`;b.text=(b.text||'')+token;cfg.items.push({token,field:d.field});b.inline_data=cfg;}
    else if(b.type==='table'){const c=e.target.closest('[data-tb-r][data-tb-c]');if(!c||b.table_design?.dynamic_rows?.enabled){pt.textContent='Statik tablonun veri hücresine bırakın; dinamik tabloyu özelliklerinden düzenleyin.';return;}const r=Number(c.dataset.tbR),col=Number(c.dataset.tbC);if(r<0||!b.rows[r]||col>=b.columns.length){pt.textContent='Başlık değil, veri satırındaki bir hücreyi seçin.';return;}const td=tableDesign(b);td.cell_bindings||={};const pos=tableKey(r,col);td.cell_bindings[pos]={...common,field:d.field,prefix:td.cell_bindings[pos]?.prefix??tableCell(b,r,col)};}
    else{pt.textContent='Paragraf veya tablo veri hücresi seçin.';return;}pt.textContent='Bağlantı eklendi.';commit402(b);
  });

  async function fileToDataUrl(file) {
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(reader.result);
      reader.onerror = () => reject(new Error('Dosya okunamadı.'));
      reader.readAsDataURL(file);
    });
  }

  async function compressImage(file) {
    const source = await fileToDataUrl(file);
    const img = await new Promise((resolve, reject) => {
      const i = new Image();
      i.onload = () => resolve(i);
      i.onerror = () => reject(new Error('Görsel işlenemedi.'));
      i.src = source;
    });

    let width = img.naturalWidth || img.width;
    let height = img.naturalHeight || img.height;
    const maxEdge = 1400;
    const ratio = Math.min(1, maxEdge / Math.max(width, height));
    width = Math.max(1, Math.round(width * ratio));
    height = Math.max(1, Math.round(height * ratio));

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(img, 0, 0, width, height);

    const type = file.type === 'image/png' ? 'image/png' : 'image/jpeg';
    let quality = type === 'image/png' ? undefined : 0.88;
    let dataUrl = canvas.toDataURL(type, quality);
    while (dataUrl.length > 240000 && width > 320 && height > 320) {
      width = Math.round(width * 0.88);
      height = Math.round(height * 0.88);
      canvas.width = width;
      canvas.height = height;
      ctx.drawImage(img, 0, 0, width, height);
      if (type === 'image/jpeg' && quality > 0.62) quality -= 0.06;
      dataUrl = canvas.toDataURL(type, quality);
    }
    return {dataUrl, width, height};
  }

  async function handleImageUpload(file) {
    const b = block(selected);
    if (!b || b.type !== 'image' || !file) return;
    message.textContent = 'Görsel hazırlanıyor...';
    try {
      const compressed = await compressImage(file);
      b.src = compressed.dataUrl;
      b.natural_width = compressed.width;
      b.natural_height = compressed.height;
      if (!b.alt) b.alt = file.name.replace(/\.[^.]+$/, '');
      remember();
      renderProps();
      renderPreview();
      const row = list.querySelector(`[data-id="${selected}"] .qdms-block-caption`);
      if (row) row.textContent = rowSummary(b);
      message.textContent = 'Görsel güncellendi.';
    } catch (error) {
      message.textContent = error?.message || 'Görsel yüklenemedi.';
    }
  }

  function refreshTable(b) {remember();renderProps();renderPreview();renderList();}
  props.addEventListener('click',e=>{
    const b=block(selected);
    if(!b||b.type!=='table')return;
    const checkbox=e.target.closest('[data-tb-check]');
    if(checkbox){
      const picks=picksFor(b),key=checkbox.dataset.tbCheck;
      if(checkbox.checked)picks.add(key);else picks.delete(key);
      renderProps();renderPreview();return;
    }
    const hit=e.target.closest('[data-tb-r][data-tb-c]');
    if(hit){
      const r=Number(hit.dataset.tbR),c=Number(hit.dataset.tbC);
      const s=tableSelection(b);
      if(e.shiftKey&&s.r>=0&&r>=0){s.endR=r;s.endC=c;}
      else {s.r=r;s.c=c;s.endR=null;s.endC=null;}
      renderProps();renderPreview();return;
    }
    const btn=e.target.closest('[data-table-action]');
    if(!btn)return;
    const s=tableSelection(b), d=tableDesign(b),action=btn.dataset.tableAction;
    if(action==='bind-cell'||action==='unbind-cell'){
      if(s.r<0)return;const pos=tableKey(s.r,s.c);d.cell_bindings||={};
      const cover=tableCover(b,s.r,s.c);if(action==='bind-cell'&&cover&&(cover.row!==s.r||cover.col!==s.c)){message.textContent='Birleştirilmiş hücrenin görünen alanını seçin.';return;}
      if(action==='unbind-cell'){delete d.cell_bindings[pos];}
      else{const cfg=d.dynamic_rows,field=props.querySelector('[data-v414-cell-field]')?.value,mode=v332Mode(cfg);if(cfg.enabled||!field||!cfg.source_key||!cfg.filter_field||!['active','manual'].includes(mode)||(mode==='manual'&&!cfg.filter_value)){message.textContent='Kaynak, tekil filtre ve veri sütunu seç; dinamik satır kapalı olmalı.';return;}d.cell_bindings[pos]={source_key:cfg.source_key,field,filter_field:cfg.filter_field,filter_value:cfg.filter_value||'',record_mode:mode,prefix:d.cell_bindings[pos]?.prefix??String(b.rows[s.r]?.[s.c]||'')};}
      cellPreview.delete(b.id+'#'+pos);remember();renderProps();renderPreview();refreshBoundPreview();return;
    }
    if(action==='pick-clear'){picksFor(b).clear();renderProps();renderPreview();return;}
    if(action==='pick-row'||action==='pick-col'){
      const p=picksFor(b);p.clear();
      if(action==='pick-row'&&s.r>=0)for(let c=0;c<b.columns.length;c++)p.add(tableKey(s.r,c));
      if(action==='pick-col')for(let r=0;r<b.rows.length;r++)p.add(tableKey(r,s.c));
      renderProps();renderPreview();return;
    }
    if(action==='add-row') {
      if(b.rows.length>=80){message.textContent='En fazla 80 veri satırı.';return;}
      const index=Math.max(0,s.r+1);b.rows.splice(index,0,Array(b.columns.length).fill(''));
      d.heights.splice(index,0,30);tableShift(b,'row',index,1);s.r=index;s.endR=null;
    } else if(action==='del-row') {
      if(s.r<0||b.rows.length<1){message.textContent='Silmek için veri satırı seç.';return;}
      const index=s.r;b.rows.splice(index,1);d.heights.splice(index,1);tableShift(b,'row',index,-1);s.r=b.rows.length?Math.min(index,b.rows.length-1):-1;s.endR=null;
    } else if(action==='add-col') {
      const index=s.c+1;b.columns.splice(index,0,'Yeni sütun');b.rows.forEach(r=>r.splice(index,0,''));
      d.widths.splice(index,0,120);tableShift(b,'col',index,1);s.c=index;s.endC=null;
      const nextMap={};for(const [k,v] of Object.entries(d.dynamic_rows.mapping||{}))nextMap[Number(k)>=index?Number(k)+1:k]=v;d.dynamic_rows.mapping=nextMap;
    } else if(action==='del-col') {
      if(b.columns.length<=1){message.textContent='Son sütun silinemez.';return;}
      const index=s.c;b.columns.splice(index,1);b.rows.forEach(r=>r.splice(index,1));
      d.widths.splice(index,1);tableShift(b,'col',index,-1);s.c=Math.min(index,b.columns.length-1);s.endC=null;
      const nextMap={};for(const [k,v] of Object.entries(d.dynamic_rows.mapping||{}))if(Number(k)!==index)nextMap[Number(k)>index?Number(k)-1:k]=v;d.dynamic_rows.mapping=nextMap;
    } else if(action==='merge') {
      const picks=[...picksFor(b)].map(k=>k.split(':').map(Number));
      let box;
      if(picks.length>=2){
        box={top:Math.min(...picks.map(p=>p[0])),bottom:Math.max(...picks.map(p=>p[0])),left:Math.min(...picks.map(p=>p[1])),right:Math.max(...picks.map(p=>p[1]))};
        const count=(box.bottom-box.top+1)*(box.right-box.left+1);
        if(count!==picks.length){message.textContent='Birleştirme için tam dikdörtgen alanındaki tüm kutuları işaretle.';return;}
      } else if(s.endR!==null)box=tableRange(s);
      else {message.textContent='Birleştirmek için en az iki hücre kutusunu işaretle.';return;}
      if(box.top<0){message.textContent='Başlık ile veri satırı birleştirilemez.';return;}
      if(box.top===box.bottom&&box.left===box.right){message.textContent='İki veya daha fazla hücre seç.';return;}
      const overlap=(d.merges||[]).some(m=>!(box.right<m.col||box.left>=m.col+m.colspan||box.bottom<m.row||box.top>=m.row+m.rowspan));
      if(overlap){message.textContent='Önce mevcut birleştirmeyi ayır.';return;}
      d.merges.push({row:box.top,col:box.left,rowspan:box.bottom-box.top+1,colspan:box.right-box.left+1});
      s.r=box.top;s.c=box.left;s.endR=null;s.endC=null;picksFor(b).clear();
    } else if(action==='unmerge') {
      const m=tableCover(b,s.r,s.c);
      if(!m){message.textContent='Bu hücre birleştirilmemiş.';return;}
      d.merges=d.merges.filter(x=>x!==m);s.endR=null;s.endC=null;
    }
    picksFor(b).clear();
    message.textContent='Tablo tasarımı güncellendi.';refreshTable(b);
  });
  function tableFieldChange(e){
    const b=block(selected);if(!b||b.type!=='table')return false;
    const el=e.target,s=tableSelection(b),d=tableDesign(b);
    let handled=true;
    if(el.matches('[data-table-cell-text]')){
      setTableCell(b,s.r,s.c,el.value);
      const old=props.querySelector(s.r===-1?'[data-prop="columns"]':'[data-prop="rows"]');
      if(old)old.value=s.r===-1?b.columns.join(' | '):rowsText(b.rows);
      const gridCell=props.querySelector(`[data-tb-r="${s.r}"][data-tb-c="${s.c}"]`);
      if(gridCell)gridCell.textContent=tableCell(b,s.r,s.c);
    } else if(el.matches('[data-table-style]')){
      const key=el.dataset.tableStyle;
      const st=d.cells[tableKey(s.r,s.c)]||{};
      st[key]=el.type==='checkbox'?el.checked:(key==='font_size'?tableClamp(el.value,8,20,11):el.value);
      d.cells[tableKey(s.r,s.c)]=st;
    } else if(el.matches('[data-table-dimension]')){
      const key=el.dataset.tableDimension;
      if(key==='width')d.widths[s.c]=tableClamp(el.value,40,600,120);
      else if(s.r>=0)d.heights[s.r]=tableClamp(el.value,24,180,30);
    } else if(el.matches('[data-table-option]')){
      d[el.dataset.tableOption]=el.checked;
    } else if(el.matches('[data-table-dynamic]')){
      const key=el.dataset.tableDynamic;
      d.dynamic_rows[key]=el.type==='checkbox'?el.checked:key==='template_row'?Math.max(0,Math.min(b.rows.length-1,Number(el.value)||0)):String(el.value).slice(0,100);
    } else if(el.matches('[data-table-map]')){
      d.dynamic_rows.mapping[Number(el.dataset.tableMap)]=String(el.value).slice(0,100);
    } else if(el.matches('[data-prop^="table.style."]')){
      const key=el.dataset.prop.slice('table.style.'.length);
      const st=d.cells[tableKey(s.r,s.c)]||{};st[key]=el.value;d.cells[tableKey(s.r,s.c)]=st;
    } else handled=false;
    if(handled){
      const gridCell=props.querySelector(`[data-tb-r="${s.r}"][data-tb-c="${s.c}"]`);
      if(gridCell)gridCell.style.cssText=tableStyleStr(tableCellStyle(b,s.r,s.c));
      remember();renderPreview();
    }
    return handled;
  }
  props.addEventListener('input',e=>{if(tableFieldChange(e))e.stopImmediatePropagation();},true);
  props.addEventListener('change',e=>{if(tableFieldChange(e))e.stopImmediatePropagation();},true);
  props.addEventListener('change',async event=>{
    const modeSelect=event.target.closest('[data-prop="v332.record_mode"]');
    if (modeSelect) {
      const b=block(selected);
      if(!b||!['paragraph','field','table'].includes(b.type))return;
      const binding=b.type==='field'?(b.source_binding ||= {}):b.type==='paragraph'?(b.inline_data ||= {source_key:'',items:[]}):tableDesign(b).dynamic_rows;
      binding.record_mode=modeSelect.value;
      binding.context_key=modeSelect.value==='active'?'selected_record':'';
      if (modeSelect.value==='active') binding.filter_value='';
      const fields=v33Fields(binding.source_key||'');
      if(modeSelect.value==='active' && !fields.some(f=>f.key===binding.filter_field)) {
        binding.filter_field=fields.find(f=>f.key==='purchase_request_id')?.key||fields.find(f=>f.key.endsWith('.purchase_request_id'))?.key||fields.find(f=>f.key==='id')?.key||fields.find(f=>f.key.endsWith('.id'))?.key||'';
      }
      v33.preview.delete(b.id);remember();renderProps();renderPreview();return;
    }
    const element=event.target.closest('[data-v33]');
    if (!element) return;
    const b=block(selected);if (!b || !['field','table','paragraph'].includes(b.type)) return;
    const binding=b.type==='field'?(b.source_binding ||= {}):b.type==='paragraph'?(b.inline_data ||= {source_key:'',filter_field:'',filter_value:'',items:[]}):tableDesign(b).dynamic_rows;
    const key=element.dataset.v33;
    if (key==='source_key') {
      if (!binding.record_mode && !binding.source_key && element.value) binding.record_mode='active';
      binding.source_key=element.value;
      binding.filter_field='';binding.filter_value='';
      if (b.type==='field') binding.field='';
      else if(b.type==='table') binding.mapping={};
      else binding.items=(binding.items||[]).map(i=>({...i,field:''}));
    } else if (key.startsWith('inline_field_')) {
      const index=Number(key.slice('inline_field_'.length));
      if(binding.items?.[index])binding.items[index].field=element.value;
    } else if (key.startsWith('map_')) {
      binding.mapping ||= {};
      binding.mapping[Number(key.slice(4))]=element.value;
    } else binding[key]=element.value;
    v33.preview.delete(b.id);++previewTicket;
    remember();renderPreview();
    if (key==='source_key' && element.value) {
      message.textContent='Alanlar yükleniyor...';
      try {await v33Meta(element.value);const ctx=schema.page.form_context;if(binding.source_key===ctx?.source&&v33Fields(ctx.source).some(f=>f.key===ctx.key)){binding.filter_field=ctx.key;binding.record_mode='active';remember();}message.textContent='Alanlar hazır.';}
      catch(err){message.textContent=err.message;}
    }
    renderProps();refreshBoundPreview();
  });
  let inlineCaret=null;
  for(const ev of ['focusin','click','keyup','select','input'])props.addEventListener(ev,event=>{const el=event.target;if(el.matches('textarea[data-prop="text"]')&&block(selected)?.type==='paragraph')inlineCaret={id:selected,pos:el.selectionStart};});
  props.addEventListener('click', event=>{
    const b=block(selected);if(!b||b.type!=='paragraph')return;
    const useMain=event.target.closest('[data-use-main]');
    if(useMain){const ctx=schema.page.form_context;if(!ctx)return;const old=b.inline_data||{};if(old.items?.length&&old.source_key!==ctx.source){message.textContent='Mevcut alanları kaldırmadan kaynak değiştirilemez.';return;}b.inline_data={...old,source_key:ctx.source,filter_field:ctx.key,filter_value:'',record_mode:'active',items:old.items||[]};v33.preview.delete(b.id);remember();renderProps();renderPreview();v33Meta(ctx.source).catch(e=>message.textContent=e.message);return;}
    const add=event.target.closest('[data-inline-add]');
    const remove=event.target.closest('[data-inline-remove]');
    if(!add&&!remove)return;
    const d=b.inline_data ||= {source_key:'',filter_field:'',filter_value:'',items:[]};
    d.items ||= [];
    if(add){
      if(!d.record_mode)d.record_mode='active';
      if(d.items.length>=8)return;
      let n=1;while(d.items.some(i=>i.token===`[[VERI${n}]]`)||String(b.text).includes(`[[VERI${n}]]`))n++;
      const token=`[[VERI${n}]]`,area=props.querySelector('[data-prop="text"]');
      const pos=inlineCaret?.id===b.id?Math.min(inlineCaret.pos,(b.text||'').length):(area?.selectionStart ?? (b.text||'').length);
      inlineCaret={id:b.id,pos:pos+token.length};
      b.text=(b.text||'').slice(0,pos)+token+(b.text||'').slice(pos);
      d.items.push({token,field:''});
    }else{
      const index=Number(remove.dataset.inlineRemove),item=d.items[index];
      if(!item)return;
      b.text=(b.text||'').split(item.token).join('');d.items.splice(index,1);if(!d.items.length)b.inline_data={source_key:'',items:[]};
    }
    v33.preview.delete(b.id);remember();renderProps();renderPreview();
  });
  props.addEventListener('click',async event=>{
    if (!event.target.closest('[data-v33-preview]')) return;
    const b=block(selected);if (!b || !['field','table','paragraph'].includes(b.type)) return;
    const binding=b.type==='field'?b.source_binding:b.type==='paragraph'?b.inline_data:tableDesign(b).dynamic_rows;
    const isActive=v332Mode(binding)==='active',isAll=v332Mode(binding)==='all';
    const fieldsAvailable=v33Fields(binding?.source_key||'');
    const suggested=fieldsAvailable.find(f=>f.key===v332.key)?.key||fieldsAvailable.find(f=>f.key==='purchase_request_id')?.key
      ||fieldsAvailable.find(f=>f.key.endsWith('.purchase_request_id'))?.key
      ||fieldsAvailable.find(f=>f.key==='id')?.key
      ||fieldsAvailable.find(f=>f.key.endsWith('.id'))?.key||'';
    const chosenFilter=binding?.filter_field || (isActive?suggested:'');
    const chosenValue=isActive?v332.recordId:binding?.filter_value;
    if (!binding?.source_key || (!isAll&&(!chosenFilter || !chosenValue))) {
      message.textContent=isActive?'Önce üst bölümde ana kaynak ve örnek kayıt seç, sonra ilgili blokta ilişki alanını belirle.':'Önce kaynak, filtre alanı ve örnek kayıt değeri seç.';return;
    }
    const columns=b.type==='field'?[binding.field]:b.type==='paragraph'?(binding.items||[]).map(i=>i.field).filter(Boolean):Object.values(binding.mapping||{}).filter(Boolean);
    const fields=[...new Set(columns)];
    if (!fields.length || (b.type==='table' && !binding.enabled)) {
      message.textContent='Önce veri sütunlarını seç ve dinamik satır seçeneğini etkinleştir.';return;
    }
    message.textContent='Canlı veri okunuyor...';
    try {
      const data=await v33Fetch('records',{source_key:binding.source_key,fields,filter_field:chosenFilter||'',filter_value:chosenValue||'',record_mode:isAll?'all':isActive?'active':'manual'});
      if(b.type!=='table' && data.count>1)throw Error('Tekil alan için birden fazla kayıt bulundu. Benzersiz anahtar seçin.');
      v33.preview.set(b.id,data);
      renderPreview();renderProps();
      message.textContent=`${data.count} kayıt önizlemede gösterildi. Veriler şablona yazılmadı.`;
    } catch(error) {v33.preview.delete(b.id);renderPreview();renderProps();message.textContent=error.message;}
  });
  const flowNodeById = (b,id) => b?.nodes?.find(n => n.id === id);
  function updateFlow() { remember(); renderProps(); renderPreview(); renderList(); }
  props.addEventListener('click', e => {
    const b = block(selected);
    if (!b || b.type !== 'flowchart') return;
    const add = e.target.closest('[data-flow-add]');
    if (add) {
      if (b.nodes.length >= 30) { message.textContent = 'Bir şemada en fazla 30 şekil olabilir.'; return; }
      const id = 'n' + (Math.max(0,...b.nodes.map(n => Number(String(n.id).slice(1)) || 0)) + 1);
      const seq = b.nodes.length;
      b.nodes.push({id,shape:add.dataset.flowAdd,x:flowClamp(170+(seq%3)*140,95,505),y:flowClamp(90+(Math.floor(seq/3)%4)*92,34,366),label:add.dataset.flowAdd==='decision'?'Karar':add.dataset.flowAdd==='process'?'İşlem':'Başlangıç / Bitiş'});
      activeFlowNode = id;
      updateFlow();
      return;
    }
    if (e.target.closest('[data-flow-remove-node]')) {
      if (!activeFlowNode) return;
      b.nodes=b.nodes.filter(n=>n.id!==activeFlowNode);
      b.edges=b.edges.filter(edge=>edge.from!==activeFlowNode && edge.to!==activeFlowNode);
      activeFlowNode=b.nodes[0]?.id||null;
      updateFlow();
      return;
    }
    const removeEdge = e.target.closest('[data-flow-remove-edge]');
    if (removeEdge) {
      const idx=Number(removeEdge.dataset.flowRemoveEdge);
      if (Number.isInteger(idx) && idx>=0 && idx<b.edges.length) b.edges.splice(idx,1);
      updateFlow();
      return;
    }
    if (e.target.closest('[data-flow-connect]')) {
      const from=props.querySelector('[data-prop="flow.from"]')?.value;
      const to=props.querySelector('[data-prop="flow.to"]')?.value;
      const label=props.querySelector('[data-prop="flow.edgeLabel"]')?.value?.trim()||'';
      if (!from || !to || from===to || b.edges.length>=60) { message.textContent='İki farklı şekil seç; en fazla 60 bağlantı olabilir.'; return; }
      if (b.edges.some(e=>e.from===from&&e.to===to)) { message.textContent='Bu bağlantı zaten var.'; return; }
      b.edges.push({from,to,label:label.slice(0,80)});
      updateFlow();
    }
  });
  preview.addEventListener('pointerdown', e => {
    const element=e.target.closest('[data-flow-node]');
    if (!element) return;
    const id=element.dataset.flowNode, blockId=element.dataset.flowBlock;
    const b=block(blockId);
    if (!b || b.type!=='flowchart') return;
    e.preventDefault();
    selected=blockId;
    activeFlowNode=id;
    renderList(); renderProps();
    const svg=element.closest('svg');
    if (!svg) return;
    flowDrag={pointerId:e.pointerId,nodeId:id,blockId,svg,element,moved:false,originalX:flowNodeById(b,id)?.x,originalY:flowNodeById(b,id)?.y};
    try { preview.setPointerCapture(e.pointerId); } catch (_) {}
  });
  preview.addEventListener('pointermove', e => {
    if (!flowDrag || flowDrag.pointerId!==e.pointerId) return;
    const b=block(flowDrag.blockId), n=flowNodeById(b,flowDrag.nodeId), svg=flowDrag.svg;
    if (!b || !n || !svg) return;
    const pt=svg.createSVGPoint(); pt.x=e.clientX; pt.y=e.clientY;
    const transform=svg.getScreenCTM();
    if (!transform) return;
    const local=pt.matrixTransform(transform.inverse());
    n.x=Math.round(flowClamp(local.x,95,505));
    n.y=Math.round(flowClamp(local.y,34,366));
    flowDrag.moved=true;
    // Preserve pointer capture during movement; redraw arrows when released.
    flowDrag.element.setAttribute('transform', `translate(${n.x-flowDrag.originalX} ${n.y-flowDrag.originalY})`);
  });
  const endFlowDrag = e => {
    if (!flowDrag || (e.pointerId!==undefined && flowDrag.pointerId!==e.pointerId)) return;
    if (flowDrag.moved) { remember(); renderPreview(); }
    flowDrag=null;
  };
  preview.addEventListener('pointerup',endFlowDrag);
  preview.addEventListener('pointercancel',endFlowDrag);
  window.addEventListener('pointerup',endFlowDrag);

  form.addEventListener('click', e => {
    const add = e.target.closest('[data-add]');
    if (add) {
      const b = newBlock(add.dataset.add);
      schema.blocks.push(b);
      selected = b.id;
      remember();
      updateSelect();
      return;
    }
    const card = e.target.closest('.qdms-block');
    if (card) {
      const idx = schema.blocks.findIndex(b => b.id === card.dataset.id);
      if (idx < 0) return;
      const remove = e.target.closest('[data-remove]');
      if (remove) {
        if (!confirm('Blok silinsin mi?')) return;
        schema.blocks.splice(idx,1);
        selected = schema.blocks[Math.min(idx, schema.blocks.length-1)]?.id || null;
        remember();
        updateSelect();
        return;
      }
      const move = e.target.closest('[data-move]');
      if (move) {
        const other = idx + (move.dataset.move === 'up' ? -1 : 1);
        if (other < 0 || other >= schema.blocks.length) return;
        [schema.blocks[idx], schema.blocks[other]] = [schema.blocks[other], schema.blocks[idx]];
        selected = card.dataset.id;
        remember();
        updateSelect();
        return;
      }
      const copy = e.target.closest('[data-copy]');
      if (copy) {
        const duplicated = JSON.parse(JSON.stringify(schema.blocks[idx]));
        duplicated.id = newId();
        if (duplicated.type === 'field') {
          let key = String(duplicated.key || 'alan').slice(0,52) + '_kopya';
          let n = 1;
          while (schema.blocks.some(b => b.type === 'field' && b.key === key)) key = String(duplicated.key || 'alan').slice(0,48) + '_kopya' + (++n);
          duplicated.key = key;
        }
        schema.blocks.splice(idx+1, 0, duplicated);
        selected = duplicated.id;
        remember();
        updateSelect();
        return;
      }
      selected = card.dataset.id;
      updateSelect();
      return;
    }

    const clearImage = e.target.closest('[data-image-clear]');
    if (clearImage) {
      const b = block(selected);
      if (!b || b.type !== 'image') return;
      b.src = '';
      b.natural_width = 0;
      b.natural_height = 0;
      remember();
      renderProps();
      renderPreview();
      message.textContent = 'Görsel kaldırıldı.';
      return;
    }

    const replaceImage = e.target.closest('[data-image-replace]');
    if (replaceImage) {
      const input = props.querySelector('[data-image-upload]');
      if (input) input.click();
    }
  });

  props.addEventListener('input', e => {
    const el = e.target.closest('[data-prop]');
    const b = block(selected);
    if (!el || !b) return;
    const k = el.dataset.prop;
    if (b.type === 'flowchart' && k.startsWith('flow.')) {
      if (k === 'flow.active') { activeFlowNode=el.value; renderProps(); renderPreview(); return; }
      if (k === 'flow.shape' || k === 'flow.label') {
        const n=flowNodeById(b,activeFlowNode);
        if (n) n[k.slice(5)] = k === 'flow.label' ? el.value.slice(0,120) : el.value;
        remember();renderPreview();
        return;
      }
      return;
    }
    if (k === 'items') b.items = parseItemLines(el.value);
    else if (k === 'columns' && b.type === 'revision_history') {
      const defaults=['Revizyon','Yayın Tarihi','Değişiklik Açıklaması'];
      const supplied=el.value.split('|').map(x=>x.trim()).slice(0,3);
      b.columns=defaults.map((label,i)=>supplied[i]||label);
    }
    else if (k === 'columns') {
      const next=el.value.split('|').map(s=>s.trim()).filter(Boolean);
      if(next.length===0)return;
      b.columns=next;
      b.rows=(b.rows||[]).map(r=>r.slice(0,next.length).concat(Array(Math.max(0,next.length-r.length)).fill('')));
      if(b.table_design){b.table_design.merges=(b.table_design.merges||[]).filter(m=>m.col+m.colspan<=next.length);b.table_design.cells=Object.fromEntries(Object.entries(b.table_design.cells||{}).filter(([key])=>Number(key.split(':')[1])<next.length));}
    }
    else if (k === 'rows') {
      b.rows=parseRows(el.value,(b.columns||[]).length);
      if(b.table_design){b.table_design.merges=(b.table_design.merges||[]).filter(m=>m.row+m.rowspan<=b.rows.length);b.table_design.cells=Object.fromEntries(Object.entries(b.table_design.cells||{}).filter(([key])=>Number(key.split(':')[0])<b.rows.length));}
    }
    else if (k === 'options') b.options = el.value.split(/\r?\n/).map(s => s.trim()).filter(Boolean).slice(0,60);
    else if (k === 'required') b.required = el.checked;
    else if (k === 'level') b.level = Number(el.value);
    else if (k === 'width_percent') b.width_percent = Math.max(b.type==='revision_history'?40:15, Math.min(100, Number(el.value) || 70));
    else if (k.startsWith('style.')) {
      b.style = b.style || {};
      const attr = k.slice(6);
      b.style[attr] = attr === 'full_width' ? el.checked : attr === 'size' ? Math.max(8, Math.min(24, Number(el.value) || 10)) : el.value;
    }
    else b[k] = el.value;

    remember();
    renderPreview();
    const row = list.querySelector(`[data-id="${selected}"]`);
    if (row) {
      const summary = row.querySelector('.qdms-block-caption');
      if (summary) summary.textContent = rowSummary(b);
    }
    const widthPreview = props.querySelector('[data-width-preview]');
    if (widthPreview && b.type === 'image') widthPreview.textContent = String(b.width_percent);
  });

  props.addEventListener('change', async e => {
    const b = block(selected);
    if (e.target.matches('[data-prop="field_type"]')) {
      renderProps();
      return;
    }
    if (e.target.matches('[data-image-upload]')) {
      await handleImageUpload(e.target.files?.[0]);
      e.target.value = '';
    }
    if (e.target.matches('[data-prop="required"]') && b) {
      b.required = e.target.checked;
      remember();
      renderPreview();
    }
  });

  props.addEventListener('keydown', e => {
    if (e.key === 'Tab' && e.target.matches('textarea[data-prop="items"]') && !e.shiftKey) {
      e.preventDefault();
      const t = e.target;
      t.setRangeText('  ', t.selectionStart, t.selectionEnd, 'end');
      t.dispatchEvent(new Event('input', {bubbles:true}));
    }
  });

  list.addEventListener('dragstart', e => {
    const card = e.target.closest('.qdms-block');
    if (!card) return;
    dragged = card.dataset.id;
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', dragged);
    card.classList.add('is-dragged');
  });
  list.addEventListener('dragover', e => {
    const card = e.target.closest('.qdms-block');
    if (!card || !dragged) return;
    e.preventDefault();
    const y = card.getBoundingClientRect().top + card.offsetHeight / 2;
    const before = e.clientY < y;
    list.querySelectorAll('.qdms-block').forEach(el => el.classList.remove('is-drop-before','is-drop-after'));
    card.classList.add(before ? 'is-drop-before' : 'is-drop-after');
  });
  list.addEventListener('drop', e => {
    e.preventDefault();
    const card = e.target.closest('.qdms-block');
    if (!card || !dragged) return;
    const src = schema.blocks.findIndex(b => b.id === dragged);
    const dst = schema.blocks.findIndex(b => b.id === card.dataset.id);
    const before = e.clientY < card.getBoundingClientRect().top + card.offsetHeight / 2;
    if (src < 0 || dst < 0) {
      dragged = null;
      return;
    }
    const [moved] = schema.blocks.splice(src,1);
    let index = schema.blocks.findIndex(b => b.id === card.dataset.id) + (before ? 0 : 1);
    if (index < 0) index = schema.blocks.length;
    schema.blocks.splice(index,0,moved);
    selected = dragged;
    dragged = null;
    remember();
    updateSelect();
  });
  list.addEventListener('dragend', () => {
    dragged = null;
    list.querySelectorAll('.qdms-block').forEach(el => el.classList.remove('is-dragged','is-drop-before','is-drop-after'));
  });

  document.querySelectorAll('[data-layout]').forEach(el => {
    const [obj,key] = el.dataset.layout.split('.');
    if (el.type === 'checkbox') el.checked = !!schema[obj][key];
    else el.value = schema[obj][key] ?? '';
    el.addEventListener('change', () => {
      schema[obj][key] = el.type === 'checkbox' ? el.checked : el.value;
      remember();
      renderPreview();
    });
  });

  document.getElementById('qdms-name').addEventListener('input', renderPreview);
  document.getElementById('qdms-undo')?.addEventListener('click', () => restoreHistory('undo'));
  document.getElementById('qdms-redo')?.addEventListener('click', () => restoreHistory('redo'));
  document.addEventListener('keydown', e => {
    const target = e.target;
    if (target && (target.matches('input, textarea, select, [contenteditable]'))) return;
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') {
      e.preventDefault();
      restoreHistory(e.shiftKey ? 'redo' : 'undo');
    }
  });

  form.addEventListener('submit', e => {
    if (schema.blocks.length === 0) {
      e.preventDefault();
      message.textContent = 'En az bir içerik bloğu ekle.';
      return;
    }
    const keys = new Set();
    for (const b of schema.blocks) if (b.type === 'field') {
      if (!/^[a-z][a-z0-9_]{0,63}$/.test(b.key) || keys.has(b.key)) {
        e.preventDefault();
        message.textContent = 'Dinamik alan anahtarları benzersiz ve geçerli olmalı.';
        return;
      }
      keys.add(b.key);
    }
    hidden.value = JSON.stringify(schema);
    message.textContent = 'Şablon kaydediliyor...';
  });

  updateSelect();
  syncHistoryButtons();
  v33Sources();
})();
