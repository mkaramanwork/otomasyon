/* MK QDMS Studio V3.3.6 - safe inline markup + @-document lookup (no third-party JS). */
(() => {
  'use strict';
  const form = document.getElementById('qdms-document-form');
  if (!form || form.dataset.legacy === '1') return;
  const select = form.querySelector('#qdms-document-template');
  const display = document.getElementById('qdms-document-content');
  const msg = document.getElementById('qdms-document-message');
  const loading = document.getElementById('qdms-document-loading');
  const hidden = document.getElementById('qdms-content-json');
  const templateVersionId = document.getElementById('qdms-template-version-id');
  const fullPreview = document.getElementById('qdms-live-paper');
  const insertAfter = document.getElementById('qdms-insert-after');
  let initial = null;
  try { initial = JSON.parse(document.getElementById('qdms-document-initial').textContent || 'null'); } catch (_) { /* new */ }
  const isEdit = form.dataset.edit === '1';
  const esc = s => String(s ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
  const lines = items => (items || []).map(item => '  '.repeat(item.level || 0) + (item.text || '')).join('\n');
  const rowLines = rows => (rows || []).map(row => row.join(' | ')).join('\n');
  let blocks = [], answers = {}, loadGeneration = 0, ready = false;
  let sourceBindings = {...(initial?.source_bindings || {})};
  let pageLayout = initial?.layout?.page || {size:"A4",orientation:"portrait"};
  const pageSize=document.getElementById("qdms-doc-page-size"), pageOrientation=document.getElementById("qdms-doc-page-orientation");
  function syncPage(){if(pageSize)pageSize.value=pageLayout.size||"A4";if(pageOrientation)pageOrientation.value=pageLayout.orientation||"portrait";}
  syncPage();
  for(const el of [pageSize,pageOrientation])el?.addEventListener("change",()=>{pageLayout={...pageLayout,size:pageSize.value,orientation:pageOrientation.value};refreshFullPreview();});
  let documentLayout = {...(initial?.block_layout || {})};
  const newId = () => window.crypto?.randomUUID?.() || 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, x => {const r = Math.random()*16|0; return (x === 'x' ? r : (r&3|8)).toString(16);});
  let popup = null, popupInput = null, currentMatches = [], activeMatch = 0, matchStart = 0, matchEnd = 0;
  let requestNo = 0, timer = null, lastLookup = new Map();
  // Resolve the saved references without changing their stable @{id} storage format.
  try {
    const preloaded = JSON.parse(document.getElementById('qdms-document-reference-labels')?.textContent || '{}');
    for (const [id, doc] of Object.entries(preloaded)) {
      if (doc && doc.doc_no) lastLookup.set(String(id), doc);
    }
  } catch (_) { /* no saved references */ }

  function visibleParagraph(block,raw) {let text=String(raw??'');for(const item of block?.inline_data?.items||[])text=text.split(item.token).join('');return text;}
  function renderInline(raw) {
    const parts = String(raw ?? '').split(/(@\{[1-9]\d{0,17}\})/g);
    return parts.map((part, i) => {
      if (i % 2 === 1) {
        const id = part.slice(2, -1);
        const found = lastLookup.get(id);
        return `<span class="qdms-ref-pill" title="${esc(found ? 'Doküman bağlantısı #' + id : 'Doküman ID: '+id)}">${esc(found ? found.doc_no + ' — ' + found.title : 'Doküman #' + id)}</span>`;
      }
      return esc(part)
        .replace(/\*\*([^*\r\n]+)\*\*/g, '<strong>$1</strong>')
        .replace(/__([^_\r\n]+)__/g, '<u>$1</u>')
        .replace(/(?<!\*)\*([^*\r\n]+)\*(?!\*)/g, '<em>$1</em>')
        .replace(/\r?\n/g, '<br>');
    }).join('');
  }

  const styleOf = block => {
    const raw = block.style || {};
    const fonts = ['DejaVu Sans','Arial','Times New Roman','Georgia'];
    const font = fonts.includes(raw.font) ? raw.font : 'DejaVu Sans';
    const align = ['left','center','right','justify'].includes(raw.align) ? raw.align : 'left';
    const defaultSize = block.type === 'heading' ? ({1:14,2:12,3:11,4:10}[block.level] || 10) : 10;
    const size = Math.min(24, Math.max(8, Number.parseInt(raw.size,10) || defaultSize));
    const full_width = raw.full_width !== false;
    return {font,align,size,full_width};
  };
  const inlineStyle = block => {
    const s=styleOf(block);
    return `font-family:'${s.font}',sans-serif;font-size:${s.size}pt;text-align:${s.align};${s.full_width?'width:100%;':'width:85%;'}`;
  };
  function typographyToolbar(block) {
    const v=styleOf(block), id=esc(block.id);
    return `<div class="d-flex flex-wrap align-items-center gap-1 mb-2 qdms-typography-toolbar">
      <select class="form-select form-select-sm qdms-type-select" data-style-field="font" data-style-id="${id}" aria-label="Yazı tipi">${['DejaVu Sans','Arial','Times New Roman','Georgia'].map(f=>`<option value="${f}" ${v.font===f?'selected':''}>${f}</option>`).join('')}</select>
      <button type="button" class="btn btn-sm btn-outline-secondary" data-style-resize="-1" data-style-id="${id}" title="Yazıyı küçült">A−</button>
      <span class="small border rounded px-2" aria-label="Yazı boyutu">${v.size} pt</span>
      <button type="button" class="btn btn-sm btn-outline-secondary" data-style-resize="1" data-style-id="${id}" title="Yazıyı büyüt">A+</button>
      <select class="form-select form-select-sm qdms-type-select" data-style-field="align" data-style-id="${id}" aria-label="Hizalama">
        ${[['left','Sola yasla'],['center','Ortala'],['right','Sağa yasla'],['justify','İki yana yasla']].map(([a,t])=>`<option value="${a}" ${v.align===a?'selected':''}>${t}</option>`).join('')}
      </select>
      <label class="small d-flex align-items-center gap-1"><input type="checkbox" data-style-field="full_width" data-style-id="${id}" ${v.full_width?'checked':''}> Tam genişlik</label>
    </div>`;
  }
  const tableRows=(value,n)=>String(value||'').split(/\r?\n/).filter(Boolean).map(line=>line.split('|').map(x=>x.trim()).slice(0,n).concat(Array(Math.max(0,n-line.split('|').length)).fill(''))).slice(0,80);
  const tableEncode=rows=>rows.map(row=>row.map(v=>String(v||'').replaceAll('|','/').replace(/[\r\n]/g,' ')).join(' | ')).join('\n');
  let selectedCells=[];
  let paragraphCaret=null;
  for(const event of ['focusin','click','keyup','select','input'])display.addEventListener(event,e=>{const el=e.target;if(el.matches('textarea[data-answer]')&&blocks.some(b=>b.id===el.dataset.answer&&b.type==='paragraph'))paragraphCaret={id:el.dataset.answer,pos:el.selectionStart};});
  function tableGrid(block,value){
    const cols=block.columns||[];const rows=value===""&&block.rows?.length?block.rows.map(r=>r.slice()):tableRows(value,cols.length);const design=block.table_design||{};const merges=design.merges||[];
    const covered=new Set();for(const m of merges)for(let r=m.row;r<m.row+m.rowspan;r++)for(let c=m.col;c<m.col+m.colspan;c++)if(r!==m.row||c!==m.col)covered.add(r+':'+c);
    return `<table class="table table-sm table-bordered mb-0 qdms-wide-grid" style="min-width:${Math.max(1,cols.length)*96}px"><thead><tr>${cols.map(x=>`<th>${renderInline(x)}</th>`).join('')}</tr></thead><tbody>${rows.map((row,r)=>`<tr>${cols.map((v,c)=>{
      if(covered.has(r+':'+c))return '';const m=merges.find(m=>m.row===r&&m.col===c);const style=design.cells?.[r+':'+c]||{};
      return `<td ${m?`rowspan="${m.rowspan}" colspan="${m.colspan}"`:''} style="${style.bold?'font-weight:bold;':''}"><input class="form-control form-control-sm border-0" data-grid-cell="${esc(block.id)}" data-row="${r}" data-col="${c}" value="${esc(v)}" aria-label="Satır ${r+1}, sütun ${c+1}"></td>`;
    }).join('')}</tr>`).join('')}</tbody></table>`;
  }
  function flowEditor(block){return (block.nodes||[]).map((node,i)=>`<div class="row g-1 mb-1"><div class="col-4"><select class="form-select form-select-sm" data-flow-shape="${esc(block.id)}" data-flow-idx="${i}">${[['start','Başlangıç'],['process','İşlem'],['decision','Karar'],['end','Bitiş']].map(([v,t])=>`<option value="${v}" ${node.shape===v?'selected':''}>${t}</option>`).join('')}</select></div><div class="col-7"><input class="form-control form-control-sm" data-flow-label="${esc(block.id)}" data-flow-idx="${i}" value="${esc(node.label||'')}"></div><div class="col-1"><button type="button" class="btn btn-sm btn-outline-danger" data-flow-remove="${esc(block.id)}" data-flow-idx="${i}">×</button></div></div>`).join('');}
  function contentElement(block) {
    const id = 'answer-' + block.id;
    const saved = answers[block.id];
    const value = saved === undefined
      ? (block.type === 'paragraph' ? (block.text || '')
      : (['bullet_list','ordered_list'].includes(block.type) ? lines(block.items)
      : block.type === 'table' ? rowLines(block.rows) : ''))
      : saved;
    const answerAttrs = `data-answer="${esc(block.id)}" id="${esc(id)}"`;
    if (block.type === 'heading') {
      const level = Math.max(1, Math.min(4, Number(block.level) || 1));
      if (block.origin === 'user') return `<div class="qdms-custom-structure border-start border-primary ps-3 mb-2 mt-3"><div class="d-flex align-items-center gap-2 flex-wrap"><strong class="small text-primary">Özel başlık</strong><select class="form-select form-select-sm" style="width:120px" data-custom-level="${esc(block.id)}">${[1,2,3,4].map(n=>`<option value="${n}" ${n===level?'selected':''}>${n===1?'1 Ana başlık':n===2?'1.1 Alt başlık':n===3?'1.1.1 Alt-alt başlık':'1.1.1.1 Dördüncü düzey'}</option>`).join('')}</select><button type="button" class="btn btn-sm btn-outline-danger" data-remove-custom="${esc(block.id)}">Kaldır</button></div><textarea id="heading-${esc(block.id)}" class="form-control mt-2" maxlength="350" rows="2" data-custom-heading="${esc(block.id)}" placeholder="Başlık metni">${esc(block.text || '')}</textarea><div class="qdms-text-toolbar my-1"><button type="button" class="btn btn-sm btn-outline-secondary" data-format="bold" data-target="heading-${esc(block.id)}" title="Seçili başlık metnini kalınlaştır">B · Kalın</button><span class="small text-muted">Alt başlık normal yazılır; yalnızca seçtiğin kelimeleri kalınlaştırabilirsin.</span></div>${typographyToolbar(block)}</div>`;
      return `<div class="qdms-template-heading border rounded p-2 mb-2"><div class="d-flex align-items-center gap-2 flex-wrap"><label class="small text-secondary mb-0">Şablondan gelen başlık (yalnızca bu dokümanda)</label><select class="form-select form-select-sm" style="width:120px" data-custom-level="${esc(block.id)}">${[1,2,3,4].map(n=>`<option value="${n}" ${n===level?'selected':''}>${n===1?'1 Ana başlık':n===2?'1.1 Alt başlık':n===3?'1.1.1 Alt-alt başlık':'1.1.1.1 Dördüncü düzey'}</option>`).join('')}</select></div><input class="form-control mt-2" maxlength="350" data-custom-heading="${esc(block.id)}" value="${esc(block.text || '')}" placeholder="Baslik metni">${typographyToolbar(block)}</div>`;
    }
    if (block.type === 'paragraph') {
      return `<div class="mb-4 qdms-answer-wrap">${block.origin==='user'?`<div class="d-flex justify-content-between"><strong class="small text-primary">Özel paragraf</strong><button class="btn btn-sm btn-outline-danger" type="button" data-remove-custom="${esc(block.id)}">Kaldır</button></div>`:''}
        <label class="form-label" for="${esc(id)}">Paragraf içeriği</label>
        ${typographyToolbar(block)}
        <div class="qdms-text-toolbar" aria-label="Metin biçimlendirme">
          <button type="button" class="btn btn-sm btn-outline-secondary" data-format="bold" data-target="${esc(id)}" title="Kalın">B</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-format="italic" data-target="${esc(id)}" title="İtalik"><i>I</i></button>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-format="underline" data-target="${esc(id)}" title="Altı çizili"><u>U</u></button>
          <span class="qdms-toolbar-tip">Seçili metni biçimlendir; <kbd>@</kbd> ile doküman bağla. Metindeki @{ID} bağlantı anahtarıdır; önizlemede doküman kodu ve adı gösterilir.</span>
        </div>
        <textarea ${answerAttrs} rows="6" class="form-control qdms-rich-textarea" data-rich-preview="1">${esc(value)}</textarea>
        ${(block.inline_data?.items||[]).length?`<div class="small mt-2 border rounded p-2"><strong>Metin içi veri bağlantıları</strong><div>${esc(block.inline_data.source_key||'')} · ${esc(block.inline_data.filter_field||'')}</div>${block.inline_data.items.map(item=>`<div class="d-flex gap-2 align-items-center mt-1"><span>${esc(item.field)}</span><button type="button" class="btn btn-sm btn-outline-danger" data-inline-unbind="${esc(block.id)}" data-inline-token="${esc(item.token)}">Kaldır</button></div>`).join('')}</div>`:''}
        <div class="qdms-mention-list d-none" role="listbox" aria-label="Doküman önerileri"></div>
        <div class="qdms-rich-preview"><div class="qdms-rich-preview-label">Canlı önizleme</div><div class="qdms-rich-preview-body" style="${inlineStyle(block)}">${renderInline(visibleParagraph(block,value))}</div></div>
      </div>`;
    }
    if (block.type === 'bullet_list' || block.type === 'ordered_list') {
      const label = block.type === 'bullet_list' ? 'Madde işaretli' : 'Numaralı';
      return `<div class="mb-3 qdms-answer-wrap">${block.origin==='user'?`<div class="text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-custom="${esc(block.id)}">Kaldır</button></div>`:''}<label class="form-label" for="${esc(id)}">${label} liste (iki boşluk: alt seviye)</label>
        <textarea ${answerAttrs} rows="5" class="form-control">${esc(value)}</textarea>
        <div class="qdms-mention-list d-none" role="listbox" aria-label="Doküman önerileri"></div></div>`;
    }
    if (block.type === 'table') {
      return `<div class="mb-3">${sourceBindings[block.id] ? `<div class="alert alert-info py-2 small"><strong>Bağlı kaynak:</strong> ${esc(sourceBindings[block.id].name || sourceBindings[block.id].key)} · Son kayıt anlık veriyle yenilenir. <button type="button" class="btn btn-sm btn-outline-secondary ms-2" data-source-unbind="${esc(block.id)}">Bağlantıyı kaldır / Manuel düzenle</button></div>` : ''}<div class="d-flex gap-2 align-items-center mb-2"><label class="small">Sütun başlıkları ( | )</label><input class="form-control form-control-sm" data-custom-columns="${esc(block.id)}" value="${esc((block.columns||[]).join(' | '))}">${block.origin==='user'?`<button type="button" class="btn btn-sm btn-outline-danger" data-remove-custom="${esc(block.id)}">Kaldır</button>`:''}</div><label class="form-label" for="${esc(id)}">Tablo satırları ( | ayırıcı): ${esc((block.columns || []).join(' | '))}</label>
        <textarea ${answerAttrs} rows="5" class="form-control" style="display:none">${esc(value)}</textarea>
        <div class="d-flex flex-wrap gap-1 mb-2"><button type="button" class="btn btn-sm btn-outline-primary" data-table-act="add-row" data-table-id="${esc(block.id)}">+ Satır</button><button type="button" class="btn btn-sm btn-outline-primary" data-table-act="add-col" data-table-id="${esc(block.id)}">+ Sütun</button><button type="button" class="btn btn-sm btn-outline-secondary" data-table-act="del-row" data-table-id="${esc(block.id)}">Son Satırı Sil</button><button type="button" class="btn btn-sm btn-outline-secondary" data-table-act="del-col" data-table-id="${esc(block.id)}">Son Sütunu Sil</button><button type="button" class="btn btn-sm btn-outline-secondary" data-table-act="bold" data-table-id="${esc(block.id)}">Kalın Hücre</button><button type="button" class="btn btn-sm btn-outline-secondary" data-table-act="merge" data-table-id="${esc(block.id)}">Seçili 2 Hücreyi Birleştir</button><button type="button" class="btn btn-sm btn-outline-secondary" data-table-act="unmerge" data-table-id="${esc(block.id)}">Birleştirmeyi Kaldır</button></div>
        <div class="form-text">Hücreyi düzenlemek için üzerine yaz; iki komşu hücreyi Ctrl ile seçip birleştirebilirsin.</div>
        <div class="small text-muted mb-1">Hücre içinde metni seçip <strong>Seçili metni kalınlaştır</strong> düğmesine basabilirsin.</div><button type="button" class="btn btn-sm btn-outline-secondary mb-2" data-cell-format="bold" data-table-id="${esc(block.id)}">B · Seçili metni kalınlaştır</button>${block.table_design?.dynamic_rows?.enabled?`<button type="button" class="btn btn-sm btn-outline-secondary mb-2" data-dynamic-unbind="${esc(block.id)}">Dinamik satır bağlantısını kaldır</button>`:''}${Object.keys(block.table_design?.cell_bindings||{}).length?`<div class="small text-primary mb-1">${Object.entries(block.table_design.cell_bindings).map(([pos,b])=>`<span class="me-2">${esc(pos)}: ${esc(b.field)} <button type="button" class="btn btn-sm btn-outline-secondary" data-cell-unbind="${esc(block.id)}" data-cell-pos="${esc(pos)}">Bağlantıyı kaldır</button></span>`).join('')}</div>`:''}<div class="table-responsive" data-grid="${esc(block.id)}">${tableGrid(block,value)}</div></div>`;
    }
    if (block.type === 'image') {
      const src=String(block.src||''); const safeSrc=/^(data:image\/(png|jpeg|gif|webp);base64,[A-Za-z0-9+/=]+|\/[^\s\"<>]+)$/.test(src)?src:'';
      return `<div class="border rounded p-3 mb-3"><strong>Görsel bloğu</strong>${block.origin==='user'?`<button type="button" class="btn btn-sm btn-outline-danger float-end" data-remove-custom="${esc(block.id)}">Kaldır</button>`:''}
       <div class="row g-2 mt-2"><div class="col-md-8"><label class="small">Görsel seç (PNG/JPEG/WebP, en fazla 140 KB)</label><input type="file" accept="image/png,image/jpeg,image/webp" class="form-control form-control-sm" data-image-upload="${esc(block.id)}"></div>
       <div class="col-md-4"><label class="small">Genişlik (%)</label><input type="number" min="15" max="100" class="form-control form-control-sm" value="${Number(block.width_percent||70)}" data-image-width="${esc(block.id)}"></div></div>
       <label class="small mt-2">Görsel açıklaması</label><input class="form-control form-control-sm" data-image-caption="${esc(block.id)}" value="${esc(block.caption||'')}">
       ${safeSrc?`<div class="mt-2" style="text-align:${['left','center','right'].includes(block.align)?block.align:'center'}"><img src="${esc(safeSrc)}" alt="${esc(block.alt||'Görsel')}" style="max-width:${Number(block.width_percent||70)}%;max-height:300px;object-fit:contain"></div>`:'<div class="small text-muted mt-2">Görsel henüz seçilmedi.</div>'}</div>`;
    }
    if (block.type === 'flowchart') {
      return `<div class="border rounded p-3 mb-3"><div class="d-flex justify-content-between"><strong>İş Akış Şeması</strong>${block.origin==='user'?`<button type="button" class="btn btn-sm btn-outline-danger" data-remove-custom="${esc(block.id)}">Kaldır</button>`:''}</div>
       <label class="small mt-2">Akış adı</label><input class="form-control form-control-sm" data-flow-title="${esc(block.id)}" value="${esc(block.title||'')}">
       <div class="mt-2" data-flow-list="${esc(block.id)}">${flowEditor(block)}</div>
       <button type="button" class="btn btn-sm btn-outline-primary mt-2" data-flow-add="${esc(block.id)}">+ İşlem Adımı</button>
       <button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-flow-connect="${esc(block.id)}">Adımları Sırayla Bağla</button></div>`;
    }
    if (block.type === 'field') {
      const label = esc(block.label || block.key), required = block.required ? 'required' : '';
      const ft = block.field_type || 'text';
      let control;
      if (ft === 'textarea') {
        control = `<textarea ${answerAttrs} class="form-control" rows="4">${esc(value)}</textarea>`;
      } else if (ft === 'checkbox') {
        control = `<input ${answerAttrs} type="checkbox" class="form-check-input" ${value === true || value === '1' || value === 1 ? 'checked' : ''}>`;
      } else if (ft === 'select') {
        control = `<select ${answerAttrs} class="form-select"><option value="">Seçiniz</option>${(block.options || []).map(option => `<option value="${esc(option)}" ${option === value ? 'selected' : ''}>${esc(option)}</option>`).join('')}</select>`;
      } else {
        const type = ft === 'date' ? 'date' : ft === 'number' ? 'number' : 'text';
        control = `<input ${answerAttrs} class="form-control" type="${type}" value="${esc(value)}">`;
      }
      const editor = block.origin==='user' ? `<div class="border rounded p-2 mb-2 bg-light">
        <strong class="small">Doldurulabilir form alanı</strong>
        <div class="row g-2 mt-1"><div class="col-sm-5"><label class="small">Alan adı</label><input class="form-control form-control-sm" data-custom-field-label="${esc(block.id)}" maxlength="180" value="${esc(block.label||'Yeni Alan')}"></div>
        <div class="col-sm-4"><label class="small">Alan türü</label><select class="form-select form-select-sm" data-custom-field-type="${esc(block.id)}">${[['text','Kısa metin'],['textarea','Uzun metin'],['number','Sayı'],['date','Tarih'],['select','Seçim listesi'],['checkbox','Onay kutusu']].map(([k,v])=>`<option value="${k}" ${ft===k?'selected':''}>${v}</option>`).join('')}</select></div>
        <div class="col-sm-3"><label class="small d-block">Zorunlu?</label><label class="small"><input type="checkbox" data-custom-field-required="${esc(block.id)}" ${block.required?'checked':''}> Evet</label></div></div>
        ${ft==='select'?`<label class="small mt-2">Seçenekler (her satıra bir)</label><textarea class="form-control form-control-sm" data-custom-field-options="${esc(block.id)}" rows="3">${esc((block.options||[]).join('\n'))}</textarea>`:''}
        <div class="small text-muted mt-1">Zorunluluk formu dolduran kişiye uygulanır; tanım oluştururken bu alan boş bırakılabilir.</div>
      </div>` : '';
      return `<div class="mb-3 ${ft === 'textarea' ? 'qdms-answer-wrap' : ''}">${block.origin==='user'?`<button type="button" class="btn btn-sm btn-outline-danger mb-2" data-remove-custom="${esc(block.id)}">Alanı kaldır</button>`:''}${block.source_binding?.source_key?`<button type="button" class="btn btn-sm btn-outline-secondary mb-2" data-field-unbind="${esc(block.id)}">Veri bağlantısını kaldır</button>`:''}${editor}<label class="form-label" for="${esc(id)}">${label}${block.required ? ' *' : ''}</label>${control}${ft === 'textarea' ? '<div class="qdms-mention-list d-none" role="listbox" aria-label="Doküman önerileri"></div>' : ''}</div>`;
    }
    if (block.type === 'revision_history') return `<div class="alert alert-info small"><button type="button" class="btn btn-sm btn-outline-danger float-end" data-remove-custom="${esc(block.id)}">Kaldır</button><strong>${esc(block.title||'REVİZYON GEÇMİŞİ')}</strong> — Bu dokümanın yayımlanmış revizyonları kayıtlı doküman ve PDF ekranında otomatik gösterilir. Bu alan elle doldurulmaz.</div>`;
    if (block.type === 'divider') return '<hr>';
    if (block.type === 'page_break') return '<div class="alert alert-light py-1 small">Sayfa sonu (PDF yayını sonraki sürümde)</div>';
    return '';
  }

  // A layout group is visual metadata, separate from the mandatory template block order.
  // Only adjacent pairs are displayed side-by-side; no block is reordered.
  const layoutOf = id => {
    const v=documentLayout[id]||{};
    return {pair:v.pair===true,width:Math.max(25,Math.min(75,Number(v.width)||50))};
  };
  function layoutToolbar(block){
    const v=layoutOf(block.id);
    return `<div class="d-flex flex-wrap gap-2 align-items-center small mb-2 qdms-doc-layout-controls">
       <label><input type="checkbox" data-layout-pair="${esc(block.id)}" ${v.pair?'checked':''}> Sonraki bölümle yan yana</label>
       <label>Genişlik <input type="number" data-layout-width="${esc(block.id)}" min="25" max="75" value="${v.width}" style="width:64px">%</label>
       <span class="text-muted">Yalnızca belge yerleşimi; şablon değişmez</span>
    </div>`;
  }
  const expandedBlocks = new Set();
  let expandedInitialized = false;
  function blockLabel(b, index) {
    const label = {heading:'Başlık',paragraph:'Paragraf',table:'Tablo',image:'Görsel',flowchart:'İş akışı',field:'Form alanı',bullet_list:'Liste',ordered_list:'Numaralı liste',divider:'Ayraç',page_break:'Sayfa sonu',revision_history:'Revizyon Geçmişi'}[b.type] || 'Blok';
    return `${index+1}. ${label}${b.type==='heading' && b.text ? ' — '+b.text.slice(0,70) : ''}${b.type==='image' && b.caption ? ' — '+b.caption.slice(0,50) : ''}`;
  }
  function render() {
    ++ticket422; sampleValues422.clear();
    closePopup();
    // Preserve which editors are open when a child block changes.
    if (expandedInitialized) {
      expandedBlocks.clear();
      display.querySelectorAll('details[data-block-id][open]').forEach(el=>expandedBlocks.add(el.dataset.blockId));
    } else {
      if (blocks.length) expandedBlocks.add(blocks[0].id);
      expandedInitialized=true;
    }
    display.innerHTML = blocks.map((b,i) => `<details class="qdms-v23-block border rounded p-2 mb-2" data-block-id="${esc(b.id)}" ${expandedBlocks.has(b.id)?'open':''}>
      <summary class="qdms-block-summary d-flex align-items-center gap-2" style="cursor:pointer;user-select:none">
        <span class="flex-grow-1 fw-semibold">${esc(blockLabel(b,i))}</span>
        <span class="small text-muted">${b.origin === 'user' ? 'Özel' : 'Şablon'}</span>
        ${(b.origin === 'user'||b.type==='revision_history') ? `<button type="button" class="btn btn-sm btn-outline-secondary" data-qdms-drag-block="${esc(b.id)}" draggable="true" title="Sürükle ve başka bölümün önüne/arkasına bırak">↕ Taşı</button>` : ''}
      </summary>
      <div class="pt-2">${layoutToolbar(b)}${b.source_binding?.record_mode||b.inline_data?.record_mode||b.table_design?.dynamic_rows?.record_mode?'<div class="small text-primary mb-1">Dinamik form bağlantısı · yayınlı form doldurulurken çözülür.</div>':''}${contentElement(b)}</div></details>`).join('');
    loading.style.display = 'none';
    ready = true;
    refreshInsertTargets();
    refreshFullPreview();
    document.dispatchEvent(new Event('qdms422-model'));
  }

  async function fetchSchema(id) {
    if (!id) {
      blocks = []; sourceBindings = {}; ready = false; display.innerHTML = '';
      refreshFullPreview();
      loading.textContent = 'Şablon seçiniz.'; loading.style.display = 'block';
      return;
    }
    const generation = ++loadGeneration;
    ready = false; loading.textContent = 'Şablon yükleniyor...'; loading.style.display = 'block';
    display.innerHTML = '';
    try {
      const url = form.dataset.schemaPattern.replace('__TEMPLATE__', encodeURIComponent(id));
      const response = await fetch(url, {credentials: 'same-origin', headers: {'Accept':'application/json'}});
      if (!response.ok) throw new Error('HTTP ' + response.status);
      const result = await response.json();
      if (generation !== loadGeneration) return;
      templateVersionId.value = result.template_version_id;
      pageLayout=result.schema?.page||{size:"A4",orientation:"portrait"};paragraphCaret=null;selectedCells=[];syncPage();window.dispatchEvent(new Event('qdms-form-context-loaded'));
      blocks = result.schema?.blocks || []; answers = {}; sourceBindings={}; render();
    } catch (error) {
      loading.textContent = 'Şablon açılamadı: ' + error.message;
      msg.textContent = 'Oturumu ve QDMS route bağlantılarını kontrol et.';
    }
  }

  function closePopup() {
    if (popup) popup.classList.add('d-none');
    popup = null; popupInput = null; currentMatches = [];
  }

  function refreshPreview(input) {
    const output = input.closest('.qdms-answer-wrap')?.querySelector('.qdms-rich-preview-body');
    if (output) output.innerHTML = renderInline(visibleParagraph(blocks.find(b=>b.id===input.dataset.answer),input.value));
    refreshFullPreview();
  }

  function formatSelection(input, action) {
    const wraps = {bold:'**', italic:'*', underline:'__'};
    const mark = wraps[action]; if (!mark) return;
    const a = input.selectionStart, b = input.selectionEnd;
    const text = input.value.slice(a, b) || 'metin';
    input.setRangeText(mark + text + mark, a, b, 'select');
    input.focus(); input.setSelectionRange(a + mark.length, a + mark.length + text.length);
    input.dispatchEvent(new Event('input', {bubbles:true}));
  }

  function insertReference(index) {
    if (!popupInput || !currentMatches[index]) return;
    const target = popupInput, chosen = currentMatches[index];
    lastLookup.set(String(chosen.id), chosen);
    target.setRangeText(`@{${chosen.id}}`, matchStart, matchEnd, 'end');
    closePopup(); target.focus(); target.dispatchEvent(new Event('input', {bubbles:true}));
  }

  function fillPopup(results) {
    if (!popup) return;
    popup.innerHTML = ''; currentMatches = results; activeMatch = 0;
    if (!results.length) {
      const note = document.createElement('div'); note.className = 'qdms-mention-empty';
      note.textContent = 'Bu KYS içinde eşleşen doküman bulunamadı.';
      popup.appendChild(note);
    } else {
      results.forEach((record, index) => {
        lastLookup.set(String(record.id), record);
        const button = document.createElement('button');
        button.type = 'button'; button.className = 'qdms-mention-result';
        button.setAttribute('role', 'option');
        button.innerHTML = `<span><b>${esc(record.doc_no)}</b> — ${esc(record.title)}</span><small>${record.status === 'draft' ? 'Taslak' : esc(record.status)}</small>`;
        button.addEventListener('mousedown', event => event.preventDefault());
        button.addEventListener('click', () => insertReference(index));
        popup.appendChild(button);
      });
      highlightSelected();
    }
    popup.classList.remove('d-none');
  }

  function highlightSelected() {
    if (!popup) return;
    popup.querySelectorAll('.qdms-mention-result').forEach((btn, i) => {
      btn.classList.toggle('active', i === activeMatch);
      btn.setAttribute('aria-selected', String(i === activeMatch));
    });
  }

  function onTextInput(input) {
    refreshPreview(input);
    const pos = input.selectionStart, prefix = input.value.slice(0, pos);
    const found = prefix.match(/(?:^|[\s(])@([^\r\n@{}]{0,70})$/);
    if (!found) { closePopup(); return; }
    const keyword = found[1].trim();
    matchEnd = pos; matchStart = pos - found[1].length - 1;
    const parent = input.closest('.qdms-answer-wrap');
    const resultBox = parent?.querySelector('.qdms-mention-list');
    if (!resultBox) return;
    popup = resultBox; popupInput = input;
    const sequence = ++requestNo;
    clearTimeout(timer);
    timer = setTimeout(async () => {
      if (sequence !== requestNo || popupInput !== input) return;
      try {
        const params = new URLSearchParams({q:keyword});
        if (form.dataset.currentDocumentId) params.set('exclude', form.dataset.currentDocumentId);
        const url = form.dataset.lookupUrl + '?' + params.toString();
        const response = await fetch(url,{credentials:'same-origin',headers:{'Accept':'application/json'}});
        if (!response.ok) throw new Error('HTTP ' + response.status);
        const data = await response.json();
        if (sequence !== requestNo || popupInput !== input) return;
        fillPopup(Array.isArray(data.documents) ? data.documents : []);
      } catch (err) {
        if (sequence === requestNo) {
          msg.textContent = 'Doküman araması yapılamadı: ' + err.message;
          closePopup();
        }
      }
    }, 200);
  }

  display.addEventListener('mousedown', event => {
    const button = event.target.closest('[data-format]');
    if (button) event.preventDefault();
  });
  display.addEventListener('click', event => {
    const button = event.target.closest('[data-format]');
    if (!button) return;
    const textarea = document.getElementById(button.dataset.target);
    if (textarea) formatSelection(textarea, button.dataset.format);
  });
  display.addEventListener('input', event => {
    const target=event.target;
    if (target.matches('[data-custom-heading]')) {
      const block=blocks.find(b=>b.id===target.dataset.customHeading);
      if (block && block.type==='heading') { block.text=target.value; refreshInsertTargets(); }
    }
    if (target.matches('[data-custom-field-label]')) {
      const block=blocks.find(b=>b.id===target.dataset.customFieldLabel);
      if(block&&block.type==='field')block.label=target.value;
    }
    if (target.matches('[data-custom-field-options]')) {
      const block=blocks.find(b=>b.id===target.dataset.customFieldOptions);
      if(block&&block.type==='field')block.options=target.value.split(/\r?\n/).map(x=>x.trim()).filter(Boolean).slice(0,60);
    }
    if (target.matches('[data-custom-columns]')) {
      const block=blocks.find(b=>b.id===target.dataset.customColumns);
      if (block && block.type==='table') {const columns=target.value.split('|').map(v=>v.trim()).filter(Boolean);if(!sourceBindings[block.id]||columns.length===sourceBindings[block.id].columns.length){block.columns=columns;if(sourceBindings[block.id])sourceBindings[block.id].headers=columns.slice();}}
    }
    if (target.matches('[data-answer]')) {
      answers[target.dataset.answer]=target.type==='checkbox' ? target.checked : target.value;
    }
    if (target.matches('textarea[data-answer]:not([id^="unused-"])')) onTextInput(target);
    refreshFullPreview();
  });
  display.addEventListener('change', event=> {
    const el=event.target;
    const id=el.dataset.layoutPair||el.dataset.layoutWidth;
    if(id){
      const state=layoutOf(id);
      if(el.dataset.layoutPair)state.pair=el.checked;
      if(el.dataset.layoutWidth)state.width=Math.max(25,Math.min(75,Number(el.value)||50));
      documentLayout[id]=state;
      refreshFullPreview();
      return;
    }
  });
  display.addEventListener('change', event=> {
    if (event.target.matches('[data-style-field]')) {
      const input=event.target, block=blocks.find(b=>b.id===input.dataset.styleId);
      if(block && ['heading','paragraph'].includes(block.type)) {
        block.style={...styleOf(block),[input.dataset.styleField]:input.type==='checkbox'?input.checked:input.value};
      }
    }
    if (event.target.matches('[data-custom-field-required]')) {
      const block=blocks.find(b=>b.id===event.target.dataset.customFieldRequired);
      if(block&&block.type==='field')block.required=event.target.checked;
    }
    if (event.target.matches('[data-custom-field-type]')) {
      const block=blocks.find(b=>b.id===event.target.dataset.customFieldType);
      if(block&&block.type==='field'){
        block.field_type=event.target.value;
        block.options=block.field_type==='select'?(block.options?.length?block.options:['Uygun','Uygun değil']):[];
        render();
      }
    }
    if (event.target.matches('[data-custom-level]')) {
      const block=blocks.find(b=>b.id===event.target.dataset.customLevel);
      if (block && block.type==='heading') block.level=Number(event.target.value)||1;
    }
    refreshFullPreview();
  });
  display.addEventListener('click', event=> {
    const btn=event.target.closest('[data-style-resize]');
    if(btn){
      const block=blocks.find(b=>b.id===btn.dataset.styleId);
      if(!block) return;
      const val=styleOf(block);
      block.style={...val,size:Math.min(24,Math.max(8,val.size+Number(btn.dataset.styleResize)))};
      const control=btn.closest('.qdms-typography-toolbar');
      if(control) control.replaceWith((()=>{const wrapper=document.createElement('div');wrapper.innerHTML=typographyToolbar(block);return wrapper.firstElementChild;})());
      refreshFullPreview();return;
    }
    const button=event.target.closest('[data-remove-custom]');
    if (!button) return;
    const index=blocks.findIndex(b=>b.id===button.dataset.removeCustom && (b.origin==='user'||b.type==='revision_history'));
    if (index<0 || !window.confirm('Bu bölüm taslaktan kaldırılsın mı? Sistem revizyon kayıtları silinmez.')) return;
    const [removed]=blocks.splice(index,1); delete answers[removed.id]; delete sourceBindings[removed.id]; delete documentLayout[removed.id]; render();
  });
  display.addEventListener('change', async event=>{
    const el=event.target, id=el.dataset.imageUpload;
    if(id){const f=el.files?.[0];if(!f)return;
      if(!['image/png','image/jpeg','image/webp'].includes(f.type)||f.size>140000){msg.textContent='Yalnızca PNG/JPEG/WebP ve en fazla 140 KB görsel yüklenebilir.';el.value='';return;}
      const block=blocks.find(b=>b.id===id);if(!block)return;
      const reader=new FileReader();reader.onload=()=>{block.src=String(reader.result||'');block.alt=f.name.slice(0,160);render();};reader.readAsDataURL(f);return;
    }
  });
  display.addEventListener('input', event=>{
    const el=event.target;
    const id=el.dataset.imageCaption||el.dataset.imageWidth||el.dataset.flowTitle||el.dataset.flowLabel;
    if(!id)return;const block=blocks.find(b=>b.id===id);if(!block)return;
    if(el.dataset.imageCaption)block.caption=el.value.slice(0,350);
    if(el.dataset.imageWidth)block.width_percent=Math.max(15,Math.min(100,Number(el.value)||70));
    if(el.dataset.flowTitle)block.title=el.value.slice(0,150);
    if(el.dataset.flowLabel){const node=block.nodes?.[Number(el.dataset.flowIdx)];if(node)node.label=el.value.slice(0,120);}
    refreshFullPreview();
  });
  display.addEventListener('change',event=>{const el=event.target;if(!el.dataset.flowShape)return;const b=blocks.find(b=>b.id===el.dataset.flowShape),node=b?.nodes?.[Number(el.dataset.flowIdx)];if(node){node.shape=el.value;refreshFullPreview();}});
  display.addEventListener('click',event=>{
    const el=event.target.closest('[data-flow-add],[data-flow-remove],[data-flow-connect],[data-table-act]');if(!el)return;
    const id=el.dataset.flowAdd||el.dataset.flowRemove||el.dataset.flowConnect||el.dataset.tableId;
    const block=blocks.find(b=>b.id===id);if(!block)return;
    if(el.dataset.flowAdd){if(block.nodes.length>=30)return;const next=Math.max(0,...block.nodes.map(n=>Number(n.id.slice(1))||0))+1;block.nodes.push({id:'n'+next,shape:'process',x:300,y:Math.min(366,40+block.nodes.length*65),label:'Yeni işlem'});render();return;}
    if(el.dataset.flowRemove){const node=block.nodes.splice(Number(el.dataset.flowIdx),1)[0];block.edges=block.edges.filter(e=>e.from!==node.id&&e.to!==node.id);render();return;}
    if(el.dataset.flowConnect){block.edges=block.nodes.slice(1).map((n,i)=>({from:block.nodes[i].id,to:n.id,label:''}));render();return;}
    if(el.dataset.tableAct){const action=el.dataset.tableAct,cols=block.columns||[],rows=tableRows(currentValue(block),cols.length);const td=block.table_design||(block.table_design={cells:{},merges:[],widths:[],heights:[],repeat_header:true,avoid_row_break:true});
      if(action==='add-row'&&rows.length<80)rows.push(Array(cols.length).fill(''));
      if(action==='add-col'){cols.push('Sütun '+(cols.length+1));rows.forEach(row=>row.push(''));}
      if(action==='del-row'&&rows.length)rows.pop();
      if(action==='del-col'&&cols.length>1){cols.pop();rows.forEach(row=>row.pop());}
      if(action==='bold'){for(const cell of selectedCells.filter(x=>x.id===id)){const k=cell.r+':'+cell.c;td.cells[k]={...td.cells[k],bold:!td.cells[k]?.bold};}}
      if(action==='merge'){const pair=selectedCells.filter(x=>x.id===id);if(pair.length===2&&pair[0].r===pair[1].r&&Math.abs(pair[0].c-pair[1].c)===1){const r=pair[0].r,c=Math.min(pair[0].c,pair[1].c);td.merges=(td.merges||[]).filter(m=>m.row!==r||m.col!==c);td.merges.push({row:r,col:c,rowspan:1,colspan:2});}else msg.textContent='Aynı satırdaki iki komşu hücreyi Ctrl ile seç.';}
      if(action==='unmerge')td.merges=[];
      td.merges=(td.merges||[]).filter(m=>m.row+(m.rowspan||1)<=rows.length&&m.col+(m.colspan||1)<=cols.length);
      if(td.cell_bindings){
        for(const pos of Object.keys(td.cell_bindings)){const [r,c]=pos.split(':').map(Number);if(r>=rows.length||c>=cols.length)delete td.cell_bindings[pos];}
        block.rows=rows;
      }
      answers[id]=tableEncode(rows);selectedCells=[];render();return;
    }
  });
  display.addEventListener('click',event=>{const el=event.target.closest('[data-grid-cell]');if(!el)return;const cell={id:el.dataset.gridCell,r:Number(el.dataset.row),c:Number(el.dataset.col)};selectedCells=event.ctrlKey?[...selectedCells.filter(c=>c.id===cell.id&&!(c.r===cell.r&&c.c===cell.c)),cell]:[cell];el.style.backgroundColor='#e7f0ff';});
  let lastFocusedGridCell = null;
  display.addEventListener('focusin', event => {
    if(event.target.matches('[data-grid-cell]')) lastFocusedGridCell=event.target;
  });
  display.addEventListener('mousedown', event=>{
    if(event.target.closest('[data-cell-format]')) event.preventDefault();
  });
  display.addEventListener('click',event=>{
    const btn=event.target.closest('[data-cell-format]');if(!btn)return;
    const el=lastFocusedGridCell;
    if(!el || el.dataset.gridCell!==btn.dataset.tableId || !document.contains(el)){
      msg.textContent='Önce tabloda biçimlendireceğin hücreye tıkla ve metni seç.';return;
    }
    const start=el.selectionStart,end=el.selectionEnd;
    const chosen=el.value.slice(start,end);
    if(!chosen){msg.textContent='Kalınlaştırmak için hücre içindeki metni seç.';el.focus();return;}
    el.setRangeText('**'+chosen+'**',start,end,'select');
    el.focus();el.setSelectionRange(start+2,start+2+chosen.length);
    el.dispatchEvent(new Event('input',{bubbles:true}));
  });
  display.addEventListener('input',event=>{const el=event.target;if(!el.matches('[data-grid-cell]'))return;const b=blocks.find(x=>x.id===el.dataset.gridCell);if(!b)return;const raw=currentValue(b);const rows=raw===''&&b.rows?.length?b.rows.map(r=>r.slice()):tableRows(raw,b.columns.length);if(rows[Number(el.dataset.row)])rows[Number(el.dataset.row)][Number(el.dataset.col)]=el.value;const cb=b.table_design?.cell_bindings?.[el.dataset.row+':'+el.dataset.col];if(cb&&Object.prototype.hasOwnProperty.call(cb,'prefix'))cb.prefix=el.value;answers[b.id]=tableEncode(rows);const hiddenText=display.querySelector(`[data-answer="${b.id}"]`);if(hiddenText)hiddenText.value=answers[b.id];refreshFullPreview();});
  display.addEventListener('keydown', event => {
    if (event.target !== popupInput || !popup || popup.classList.contains('d-none')) return;
    if (event.key === 'Escape') { closePopup(); return; }
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      if (currentMatches.length) activeMatch = (activeMatch + (event.key === 'ArrowDown' ? 1 : -1) + currentMatches.length) % currentMatches.length;
      highlightSelected();
    } else if (event.key === 'Enter' && currentMatches.length) {
      event.preventDefault(); insertReference(activeMatch);
    }
  });
  document.addEventListener('click', event => {
    if (popup && !event.target.closest('.qdms-answer-wrap')) closePopup();
  });

  function currentValue(block) {
    if (Object.prototype.hasOwnProperty.call(answers, block.id)) return answers[block.id];
    if (block.type==='paragraph') return block.text || '';
    if (['bullet_list','ordered_list'].includes(block.type)) return lines(block.items);
    if (block.type==='table') return rowLines(block.rows);
    return '';
  }
  function refreshInsertTargets() {
    if (!insertAfter) return;
    const previous=insertAfter.value;
    insertAfter.replaceChildren();
    const append=(id,label)=>{const o=document.createElement('option');o.value=id;o.textContent=label;insertAfter.appendChild(o);};
    append('','Belgenin en sonuna');
    blocks.forEach((b,index)=>{if(b.type==='heading') append(b.id, `${index+1}. ${b.text || 'Başlık'}`);});
    if ([...insertAfter.options].some(opt=>opt.value===previous)) insertAfter.value=previous;
  }
  function addCustom(type,level,afterId=null) {
    if (!ready) {msg.textContent='Önce şablonu yükleyin.';return;}
    if (blocks.length>=250) {msg.textContent='En fazla 250 blok eklenebilir.';return;}
    const block={id:newId(),type,origin:'user'};
    if (type==='heading') Object.assign(block,{level,text:'Yeni Alt Başlık'});
    if (type==='paragraph') block.text='';
    if (type==='bullet_list'||type==='ordered_list') block.items=[{text:'Yeni madde',level:0}];
    if (type==='table') Object.assign(block,{columns:['Sütun 1','Sütun 2'],rows:[['','']]});
    if (type==='image') Object.assign(block,{src:'',alt:'',caption:'',align:'center',fit:'contain',width_percent:70,natural_width:0,natural_height:0});
    if (type==='flowchart') Object.assign(block,{title:'Yeni İş Akışı',width_percent:100,nodes:[{id:'n1',shape:'start',x:300,y:40,label:'Başlangıç'},{id:'n2',shape:'end',x:300,y:180,label:'Bitiş'}],edges:[{from:'n1',to:'n2',label:''}]});
    if (type==='field') Object.assign(block,{key:'f_'+newId().replaceAll('-','').slice(0,22),label:'Yeni Alan',field_type:'text',required:false,options:[]});
    let index=afterId ? blocks.findIndex(b=>b.id===afterId) : (insertAfter && insertAfter.value ? blocks.findIndex(b=>b.id===insertAfter.value) : -1);
    if(index<0) index=blocks.length-1;
    blocks.splice(index+1,0,block);
    render();
    const input=display.querySelector(`[data-custom-heading="${block.id}"]`) || display.querySelector(`[data-answer="${block.id}"]`);
    input?.focus();
  }
  document.querySelectorAll('[data-qdms-add-document]').forEach(btn=>btn.addEventListener('click',()=>addCustom(btn.dataset.qdmsAddDocument,Number(btn.dataset.level||1))));
  // Drag/drop respects the template's mandatory block order: only user blocks move.
  let dragging=null;
  document.querySelectorAll('[data-qdms-add-document]').forEach(btn=>{
    btn.draggable=true;
    btn.addEventListener('dragstart',ev=>{dragging={type:'new',blockType:btn.dataset.qdmsAddDocument,level:Number(btn.dataset.level||1)};ev.dataTransfer.effectAllowed='copy';});
  });
  display.addEventListener('dragstart',ev=>{
    const handle=ev.target.closest('[data-qdms-drag-block]');
    if(handle){dragging={type:'move',id:handle.dataset.qdmsDragBlock};ev.dataTransfer.effectAllowed='move';}
  });
  // Template blocks cannot move: their canonical order is checked server-side.
  const clearDropMarkers=()=>display.querySelectorAll('[data-block-id]').forEach(el=>{el.style.borderTopColor='';el.style.borderBottomColor='';el.style.borderTopWidth='';el.style.borderBottomWidth='';});
  display.addEventListener('dragover',ev=>{
    if(!dragging)return;
    const target=ev.target.closest('[data-block-id]');if(!target)return;
    ev.preventDefault();clearDropMarkers();
    const before=ev.clientY < target.getBoundingClientRect().top + target.getBoundingClientRect().height/2;
    const prop=before?'borderTop':'borderBottom';target.style[prop+'Color']='#0d6efd';target.style[prop+'Width']='4px';
    ev.dataTransfer.dropEffect=dragging.type==='new'?'copy':'move';
  });
  display.addEventListener('dragleave',ev=>{if(!display.contains(ev.relatedTarget))clearDropMarkers();});
  display.addEventListener('dragend',()=>{clearDropMarkers();dragging=null;});
  display.addEventListener('drop',ev=>{
    const target=ev.target.closest('[data-block-id]');if(!dragging||!target)return;
    ev.preventDefault();clearDropMarkers();
    // Keep unsaved answers even if the editor is rebuilt after a drop.
    for(const input of display.querySelectorAll('[data-answer]'))answers[input.dataset.answer]=input.type==='checkbox'?input.checked:input.value;
    const targetId=target.dataset.blockId;
    const before=ev.clientY < target.getBoundingClientRect().top + target.getBoundingClientRect().height/2;
    if(dragging.type==='new'){
      const targetIndex=blocks.findIndex(b=>b.id===targetId);
      const afterId=before?(blocks[targetIndex-1]?.id||'__TOP__'):targetId;
      if(afterId==='__TOP__'){
        addCustom(dragging.blockType,dragging.level,null);
        const newBlock=blocks.pop();blocks.unshift(newBlock);render();
      } else addCustom(dragging.blockType,dragging.level,afterId);
    }
    if(dragging.type==='move' && dragging.id!==targetId){
      const idx=blocks.findIndex(b=>b.id===dragging.id);
      if(idx>=0 && (blocks[idx].origin==='user'||blocks[idx].type==='revision_history')){
        const [moved]=blocks.splice(idx,1);
        const targetIndex=blocks.findIndex(b=>b.id===targetId);
        blocks.splice(targetIndex+(before?0:1),0,moved);
        expandedBlocks.add(moved.id);
        render();
      }
    }
    dragging=null;
  });
  display.addEventListener('click',ev=>{
    if(ev.target.closest('[data-qdms-drag-block]'))ev.preventDefault();
  });
  display.addEventListener('click',ev=>{
    const dynBtn=ev.target.closest('[data-dynamic-unbind]');if(dynBtn){const b=blocks.find(x=>x.id===dynBtn.dataset.dynamicUnbind);if(b?.table_design?.dynamic_rows){delete b.table_design.dynamic_rows;render();}return;}
    const fieldBtn=ev.target.closest('[data-field-unbind]');if(fieldBtn){const b=blocks.find(x=>x.id===fieldBtn.dataset.fieldUnbind);if(b){delete b.source_binding;render();}return;}
    const inlineBtn=ev.target.closest('[data-inline-unbind]');
    if(inlineBtn){const b=blocks.find(x=>x.id===inlineBtn.dataset.inlineUnbind),token=inlineBtn.dataset.inlineToken;if(!b?.inline_data)return;b.text=String(currentValue(b)).split(token).join('');answers[b.id]=b.text;b.inline_data.items=b.inline_data.items.filter(i=>i.token!==token);if(!b.inline_data.items.length)b.inline_data={source_key:'',items:[]};paragraphCaret=null;render();return;}
    const cellBtn=ev.target.closest('[data-cell-unbind]');
    if(cellBtn){const b=blocks.find(x=>x.id===cellBtn.dataset.cellUnbind);if(b?.table_design?.cell_bindings)delete b.table_design.cell_bindings[cellBtn.dataset.cellPos];render();return;}
    const btn=ev.target.closest('[data-source-unbind]');if(!btn)return;
    delete sourceBindings[btn.dataset.sourceUnbind];render();
  });
  window.QdmsDocumentEditor={
    formContext(){return pageLayout.form_context||null;},
    clearFormContext(){if(!ready)return false;pageLayout={...pageLayout,form_context:null};return true;},
    setFormContext(source,key,label,module,label2=""){if(!ready||!source||!key||!label||!source.columns.includes(key)||!source.columns.includes(label))return false;if(source.key.startsWith('context:')&&(key!==source.master_key||!label.startsWith('t0.')))return false;pageLayout={...pageLayout,form_context:{source:source.key,key,label,module:String(module||'').trim(),...(label2&&source.columns.includes(label2)?{label2}: {})}};return true;},
    addSourceDefinition(source,chosen,filter,mode,shape,options={}){
      if(!ready||!source||!Array.isArray(chosen)||!chosen.length||((shape!=='inline'&&shape!=='cell')&&blocks.length>=250))return false;
      const key=['documents','members'].includes(source.key)?'qdms:'+source.key:source.key;
      if(mode==='active'&&!filter)return false;
      if(shape==='inline'){
        if(chosen.length!==1||mode!=='active'||!paragraphCaret)return false;
        const b=blocks.find(x=>x.id===paragraphCaret.id&&x.type==='paragraph');if(!b)return false;
        const d=b.inline_data?.items?.length?b.inline_data:{source_key:key,filter_field:filter,filter_value:'',record_mode:'active',items:[]};
        if(d.source_key!==key||d.filter_field!==filter||d.record_mode!=='active'||d.items.length>=8)return false;
        const text=String(currentValue(b));
        const existing=d.items.find(i=>{const start=text.indexOf(i.token);return start>=0&&paragraphCaret.pos>start&&paragraphCaret.pos<start+i.token.length;});
        if(existing){existing.field=chosen[0];b.inline_data=d;render();return true;}
        let n=1;while(text.includes(`[[VERI${n}]]`)||d.items.some(i=>i.token===`[[VERI${n}]]`))n++;
        const token=`[[VERI${n}]]`,pos=Math.min(text.length,paragraphCaret.pos);b.text=text.slice(0,pos)+token+text.slice(pos);answers[b.id]=b.text;d.items.push({token,field:chosen[0]});b.inline_data=d;paragraphCaret.pos=pos+token.length;render();return true;
      }
      if(shape==='cell'){
        if(chosen.length!==1||mode!=='active'||selectedCells.length!==1)return false;
        const cell=selectedCells[0],b=blocks.find(x=>x.id===cell.id);
        if(!b||b.type!=='table'||sourceBindings[b.id]||b.table_design?.dynamic_rows?.enabled)return false;
        if((b.table_design?.merges||[]).some(m=>cell.r>=m.row&&cell.r<m.row+m.rowspan&&cell.c>=m.col&&cell.c<m.col+m.colspan&&(cell.r!==m.row||cell.c!==m.col)))return false;
        const raw=currentValue(b);const rows=raw===""&&b.rows?.length?b.rows.map(r=>r.slice()):tableRows(raw,b.columns.length);
        if(!rows[cell.r]||cell.c>=b.columns.length)return false;
        b.rows=rows;const d=b.table_design||=( {cells:{},merges:[],widths:[],heights:[]} );
        d.cell_bindings||={};const pos=cell.r+':'+cell.c;d.cell_bindings[pos]={source_key:key,field:chosen[0],filter_field:filter,filter_value:'',record_mode:'active',prefix:d.cell_bindings[pos]?.prefix??String(rows[cell.r][cell.c]||'')};
        render();return true;
      }
      if(shape==='field'&&mode!=='active')return false;
      const common={source_key:key,filter_field:filter||'',filter_value:'',record_mode:mode};
      const added=[];
      if(shape==='field'){
        if(blocks.length+chosen.length>250)return false;
        for(const field of chosen){const id=newId();added.push({id,origin:'user',type:'field',key:'veri_'+id.replaceAll('-',''),label:field.slice(0,180),field_type:'text',required:false,options:[],source_binding:{...common,field}});answers[id]='';}
      }else{
        const id=newId();const mapping={};chosen.forEach((f,i)=>mapping[i]=f);
        added.push({id,origin:'user',type:'table',columns:chosen.map(f=>options.headers?.[f]||f),rows:[chosen.map(()=> '')],table_design:{widths:chosen.map(f=>Number(options.widths?.[f])||120),dynamic_rows:{...common,enabled:true,template_row:0,mapping,...(options.presentation?{presentation:options.presentation}:{})}}});answers[id]='';
      }
      blocks.push(...added);render();return true;
    },
    addSourceTable(source,chosen,afterId=null,bindLive=true,options={}){
      if(!ready||!source||!Array.isArray(source.columns))return false;
      const columns=Array.isArray(chosen)&&chosen.length?chosen:source.columns;
      const ids=columns.map(c=>source.columns.indexOf(c));
      if(ids.some(i=>i<0)||blocks.length>=250)return false;
      const block={id:newId(),type:'table',origin:'user',columns:columns.map(f=>options.headers?.[f]||f),rows:[],table_design:{widths:columns.map(f=>Number(options.widths?.[f])||120)}};
      let idx=afterId?blocks.findIndex(b=>b.id===afterId):blocks.length-1;
      if(idx<0)idx=blocks.length-1;
      blocks.splice(idx+1,0,block);
      answers[block.id]=(source.rows||[]).map(row=>ids.map(i=>String(row[i]??'').replaceAll('|','/').replace(/[\r\n]/g,' ')).join(' | ')).join('\n');
      if(bindLive)sourceBindings[block.id]={key:source.key,name:source.name,columns,headers:block.columns.slice()};
      render();return true;
    }
  };

  // V4.02: direct preview targeting; template-origin order remains protected.
  function target402(el){const w=el.closest('[data-qd402-block]');const b=w&&blocks.find(x=>x.id===w.dataset.qd402Block);const cell=el.closest('[data-qd402-row][data-qd402-col]');return {b,w,cell};}
  function open402(b){const el=[...display.querySelectorAll('[data-block-id]')].find(x=>x.dataset.blockId===b.id);if(el)el.open=true;return el;}
  let target422=null;
  window.QdmsDocumentEditor.bind422=(source,field,key)=>{if(!target422&&paragraphCaret)target422={id:paragraphCaret.id,r:null,c:null};if(!target422&&selectedCells.length===1)target422={id:selectedCells[0].id,r:selectedCells[0].r,c:selectedCells[0].c};if(!target422)return false;const b=blocks.find(x=>x.id===target422.id);if(!b)return false;const w=[...fullPreview.querySelectorAll('[data-qd402-block]')].find(x=>x.dataset.qd402Block===b.id);const cell=target422.r===null?null:w?.querySelector(`[data-qd402-row="${target422.r}"][data-qd402-col="${target422.c}"]`);return !!(cell||w)&&window.QdmsDocumentEditor.drop402(source,[field],key,cell||w);};
  window.QdmsDocumentEditor.drop402=(source,chosen,key,target,mode='active')=>{const {b,cell}=target402(target);if(!b)return false;if(cell){selectedCells=[{id:b.id,r:Number(cell.dataset.qd402Row),c:Number(cell.dataset.qd402Col)}];return window.QdmsDocumentEditor.addSourceDefinition(source,chosen,key,mode,'cell');}if(b.type==='paragraph'){paragraphCaret={id:b.id,pos:String(currentValue(b)).length};return window.QdmsDocumentEditor.addSourceDefinition(source,chosen,key,mode,'inline');}return false;};
  fullPreview?.addEventListener('pointerdown',e=>{const {b,cell}=target402(e.target);if(b&&(cell||b.type==='paragraph'))target422={id:b.id,r:cell?Number(cell.dataset.qd402Row):null,c:cell?Number(cell.dataset.qd402Col):null};},true);
  fullPreview?.addEventListener('click',e=>{const remove=e.target.closest('[data-qd402-remove-history]');if(remove){const {b}=target402(remove);if(b?.type==='revision_history'){const btn=open402(b)?.querySelector('[data-remove-custom]');btn?.click();}return;}const {b,cell}=target402(e.target);if(!b)return;target422={id:b.id,r:cell?Number(cell.dataset.qd402Row):null,c:cell?Number(cell.dataset.qd402Col):null};for(const n of fullPreview.querySelectorAll('.q422-cell-selected'))n.classList.remove('q422-cell-selected');if(cell)cell.classList.add('q422-cell-selected');const el=open402(b);if(cell&&el){const input=[...el.querySelectorAll('[data-grid-cell]')].find(x=>x.dataset.row===cell.dataset.qd402Row&&x.dataset.col===cell.dataset.qd402Col);if(input){selectedCells=[{id:b.id,r:Number(input.dataset.row),c:Number(input.dataset.col)}];input.focus({preventScroll:true});}}});
  fullPreview?.addEventListener('dblclick',e=>{const {b,cell}=target402(e.target);if(!b)return;const el=open402(b);if(!el)return;let input;const header=e.target.closest('[data-qd403-header]');if(header&&b.type==='table'){const i=Number(header.dataset.qd403Header);window.QdmsEditInline421?.(header,b.columns[i],value=>{if(!String(value).trim())return;b.columns[i]=String(value).slice(0,180);if(sourceBindings[b.id])sourceBindings[b.id].headers=b.columns.slice();render();});return;}if(cell&&!sourceBindings[b.id]&&!b.table_design?.dynamic_rows?.enabled)input=[...el.querySelectorAll('[data-grid-cell]')].find(x=>x.dataset.row===cell.dataset.qd402Row&&x.dataset.col===cell.dataset.qd402Col);else if(b.type==='paragraph'&&!b.inline_data?.items?.length)input=el.querySelector('textarea[data-answer]');else if(b.type==='heading'&&b.origin==='user')input=el.querySelector('[data-custom-heading]');if(input){window.QdmsEditInline421?.(cell||e.target.closest('[data-qd402-block]'),input.value,value=>{input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));});}else el.scrollIntoView({block:'nearest'});});
  let move402=null;
  fullPreview?.addEventListener('dragstart',e=>{const h=e.target.closest('.qd402-handle');if(!h)return;move402=h.closest('[data-qd402-block]').dataset.qd402Block;e.dataTransfer.setData('text/qdms402-move',move402);e.dataTransfer.effectAllowed='move';});
  fullPreview?.addEventListener('dragover',e=>{if(move402){e.preventDefault();e.dataTransfer.dropEffect='move';}});
  fullPreview?.addEventListener('drop',e=>{if(!move402)return;e.preventDefault();const {b,w}=target402(e.target);const moving=blocks.find(x=>x.id===move402);move402=null;if(!b||!moving||moving===b||(moving.origin!=='user'&&moving.type!=='revision_history'))return;for(const input of display.querySelectorAll('[data-answer]'))answers[input.dataset.answer]=input.type==='checkbox'?input.checked:input.value;const before=e.clientY<w.getBoundingClientRect().top+w.offsetHeight/2;blocks.splice(blocks.indexOf(moving),1);blocks.splice(blocks.indexOf(b)+(before?0:1),0,moving);render();});
  document.addEventListener('dragend',()=>{move402=null;});

  let sample422='', ticket422=0, sampleValues422=new Map();
  window.QdmsDocumentEditor.preview422=async(value,read)=>{
    sample422=String(value||'');const ticket=++ticket422;sampleValues422.clear();refreshFullPreview();if(!sample422)return;
    const jobs=[];const queue=(id,cfg,fields,scalar)=>{if(!cfg?.source_key||!fields.length)return;const mode=cfg.record_mode||'manual';const value=mode==='active'?sample422:cfg.filter_value;if(mode!=='all'&&(!cfg.filter_field||!value))return;
      jobs.push(read(cfg,fields,value).then(data=>{if(ticket!==ticket422)return;const rows=data.rows||[];const columns=data.columns||[];if(scalar&&rows.length!==1)return;let matrix=rows.map(row=>fields.map(f=>row[columns.indexOf(f)]??''));const p=cfg.presentation;if(p){const ix=fields.indexOf(p.sort);if(ix>=0)matrix.sort((a,b)=>(p.direction==='desc'?-1:1)*String(a[ix]??'').localeCompare(String(b[ix]??''),'tr',{numeric:true,sensitivity:'base'}));if(p.limit>0)matrix=matrix.slice(0,p.limit);}sampleValues422.set(id,matrix);}));};
    for(const b of blocks){if(b.type==='field')queue(b.id,b.source_binding,[b.source_binding?.field].filter(Boolean),true);if(b.type==='paragraph')queue(b.id,b.inline_data,(b.inline_data?.items||[]).map(i=>i.field),true);if(b.type==='table'){for(const [pos,cfg] of Object.entries(b.table_design?.cell_bindings||{}))queue(b.id+'#'+pos,cfg,[cfg.field],true);const cfg=b.table_design?.dynamic_rows;if(cfg?.enabled)queue(b.id,cfg,(b.columns||[]).map((_,i)=>cfg.mapping?.[i]||''),false);}}
    const results=await Promise.allSettled(jobs);if(ticket===ticket422){refreshFullPreview();if(results.some(x=>x.status==='rejected'))msg.textContent='Bazı veri bağlantıları önizlenemedi. Kaynak ve ilişkiyi kontrol edin.';}
  };
  function previewParagraph422(b,val){let text=String(val??'');const row=sampleValues422.get(b.id)?.[0];for(const [i,item] of (b.inline_data?.items||[]).entries())text=text.split(item.token).join(row?String(row[i]??''):'');return text;}
  function relatedPreview403(block,rows){
    const p=block.table_design?.dynamic_rows?.presentation;if(!p)return null;const cols=block.columns||[];
    if(!rows.length){if(p.empty==='hide')return '';if(p.empty==='message')return '<p>Kayıt bulunamadı.</p>';return null;}
    if(p.layout==='rows')return null;
    const table=(head,matrix)=>'<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr>'+head.map(x=>'<th>'+esc(x)+'</th>').join('')+'</tr></thead><tbody>'+matrix.map(r=>'<tr>'+r.map(x=>'<td>'+esc(x??'')+'</td>').join('')+'</tr>').join('')+'</tbody></table></div>';
    if(p.layout==='horizontal'){let result='';for(let n=0;n<rows.length;n+=5){const part=rows.slice(n,n+5);result+=table(['Alan',...part.map((_,i)=>'Kayıt '+(n+i+1))],cols.map((h,i)=>[h,...part.map(r=>r[i])]));}return result;}
    return '<div style="display:grid;grid-template-columns:'+ (p.layout==='cards'?'repeat(2,minmax(0,1fr))':'1fr')+';gap:8px">'+rows.map((r,i)=>table(['Alan','Kayıt '+(i+1)],cols.map((h,j)=>[h,r[j]]))).join('')+'</div>';
  }
  function refreshFullPreview() {
    if(!fullPreview) return;
    fullPreview.style.setProperty("--qdms-page-width", ((pageLayout.size==="A3"? (pageLayout.orientation==="landscape"?420:297):(pageLayout.orientation==="landscape"?297:210)))+"mm");
    const code=esc(form.querySelector('[name="doc_no"]')?.value||'DOC-...');
    const title=esc(form.querySelector('[name="title"]')?.value||'Doküman Başlığı');
    const rev=esc(form.querySelector('[name="revision_no"]')?.value||'00');
    const publish=esc(form.querySelector('[name="publish_date"]')?.value||'Belirlenmedi');
    const logo=form.dataset.logoUrl ? `<img src="${esc(form.dataset.logoUrl)}" alt="KYS logosu" style="max-width:70px;max-height:52px">` : '<span class="text-muted small">LOGO</span>';
    let html=`<div class="qdms-v15-paper-header"><div>${logo}</div><strong>${title}</strong><div class="small">Dok. No: ${code}<br>Rev: ${rev}<br>Planlanan yayın: ${publish}</div></div>`;
    const nums=[0,0,0,0];
    let pairIndex=-1;
    blocks.forEach((block,index)=>{
      const finishPreviousPair=pairIndex>=0 && index===pairIndex+1;
      if(finishPreviousPair)html+='</div><div class="qdms-doc-pair-cell">';
      else if(pairIndex<0 && layoutOf(block.id).pair && index<blocks.length-1){
        pairIndex=index;
        html+=`<div class="qdms-doc-pair" style="--qdms-first-width:${layoutOf(block.id).width}%"><div class="qdms-doc-pair-cell">`;
      }
      const val=currentValue(block);
      html+=`<section class="qd402-block" data-qd402-block="${esc(block.id)}">${(block.origin==='user'||block.type==='revision_history')?'<button type="button" class="qd402-handle" draggable="true" title="Bloğu taşı">↕</button>':''}`;
      if(block.type==='heading') {
        const level=Math.max(1,Math.min(4,Number(block.level)||1));
        for(let i=0;i<level-1;i++) if(nums[i]===0) nums[i]=1;
        nums[level-1]++;
        for(let i=level;i<4;i++) nums[i]=0;
        const number=block.number_override || nums.slice(0,level).join('.');
        html+=`<div class="qdms-preview-heading mt-3" style="${inlineStyle(block)}font-weight:${level===1?700:400} !important;">${esc(number)}. ${renderInline(block.text)}</div>`;
      } else if(block.type==='paragraph') html+=`<div class="qdms-rich-display my-2" style="${inlineStyle(block)}">${renderInline(previewParagraph422(block,val))}</div>`;
      else if(block.type==='bullet_list'||block.type==='ordered_list') {
        let n=0; html+='<div class="mb-3">';
        String(val||'').split(/\r?\n/).forEach(line=>{if(!line.trim()) return;const level=Math.min(3,Math.floor((line.match(/^ */)?.[0]?.length||0)/2));if(level===0) n++;html+=`<div style="padding-left:${level*16}px">${block.type==='ordered_list'?n+'.':'•'} ${renderInline(line.trim())}</div>`;});
        html+='</div>';
      } else if(block.type==='table') {
        const special=sampleValues422.has(block.id)?relatedPreview403(block,sampleValues422.get(block.id)):null;
        if(special!==null){html+=special;}else{
        const cols=block.columns||[];
        const widths=cols.map((_,i)=>Math.max(40,Math.min(600,Number(block.table_design?.widths?.[i])||120)));const total=widths.reduce((a,b)=>a+b,0)||1;
        html+='<div class="table-responsive"><table class="table table-sm table-bordered qdms-fit-table"><colgroup>'+widths.map(w=>`<col style="width:${w/total*100}%">`).join('')+'</colgroup><thead><tr>'+cols.map((c,i)=>`<th data-qd403-header="${i}">${renderInline(c)}</th>`).join('')+'</tr></thead><tbody>';
        const rows=(block.table_design?.dynamic_rows?.enabled&&sampleValues422.has(block.id)?sampleValues422.get(block.id):null)??(val===''&&block.rows?.length?block.rows:String(val||'').split(/\r?\n/).filter(line=>line.trim()).map(line=>line.split('|').map(x=>x.trim())));const merges=block.table_design?.merges||[];
        rows.forEach((row,r)=>{html+='<tr>'+cols.map((_,c)=>{const m=merges.find(x=>r>=x.row&&r<x.row+x.rowspan&&c>=x.col&&c<x.col+x.colspan);if(m&&(r!==m.row||c!==m.col))return '';return `<td class="${target422?.id===block.id&&target422.r===r&&target422.c===c?'q422-cell-selected':''}" data-qd402-row="${r}" data-qd402-col="${c}" ${m?`rowspan="${m.rowspan}" colspan="${m.colspan}"`:''}>${renderInline(sampleValues422.has(block.id+'#'+r+':'+c)?String(block.table_design?.cell_bindings?.[r+':'+c]?.prefix||'')+String(sampleValues422.get(block.id+'#'+r+':'+c)[0][0]??''):row[c]||'')||'&nbsp;'}</td>`;}).join('')+'</tr>';});
        html+='</tbody></table></div>';
        }
      } else if(block.type==='image') {
        const src=String(block.src||'');if(/^(data:image\/(png|jpeg|gif|webp);base64,[A-Za-z0-9+/=]+|\/[^\s\"<>]+)$/.test(src))html+=`<figure class="my-2" style="text-align:${['left','center','right'].includes(block.align)?block.align:'center'}"><img alt="${esc(block.alt||'Görsel')}" src="${esc(src)}" style="max-width:${Number(block.width_percent||70)}%;max-height:380px;object-fit:contain"><figcaption class="small">${esc(block.caption||'')}</figcaption></figure>`;
      } else if(block.type==='flowchart') {
        html+=`<div class="border rounded p-2 my-2"><strong>${esc(block.title||'İş Akışı')}</strong><div class="d-flex flex-column align-items-center gap-1 mt-2">`;
        const labels={start:'Başlangıç',end:'Bitiş',process:'İşlem',decision:'Karar'};
        for(const [i,node] of (block.nodes||[]).entries())html+=`${i?'<div>↓</div>':''}<div class="border rounded p-2 text-center" style="min-width:55%"><small>${esc(labels[node.shape]||'İşlem')}</small><div>${esc(node.label||'')}</div></div>`;
        html+='</div></div>';
      } else if(block.type==='field') html+=`<div class="my-2"><strong>${esc(block.label||block.key)}:</strong> ${renderInline(sampleValues422.has(block.id)?sampleValues422.get(block.id)[0][0]:val===true?'Evet':val===false?'Hayır':val)}</div>`;
      else if(block.type==='revision_history') html+=`<section class="my-3"><button type="button" class="btn btn-sm btn-outline-danger qd402-remove-history" data-qd402-remove-history>Kaldır</button> <strong>${esc(block.title||'REVİZYON GEÇMİŞİ')}</strong><table class="table table-sm table-bordered"><thead><tr>${(block.columns||['Revizyon','Yayın Tarihi','Değişiklik Açıklaması']).slice(0,3).map(x=>`<th>${esc(x)}</th>`).join('')}</tr></thead><tbody><tr><td colspan="3" class="text-muted small">Kaydedilen dokümanda yayımlanmış sürümlerden otomatik doldurulur.</td></tr></tbody></table></section>`;
      else if(block.type==='divider') html+='<hr>';
      else if(block.type==='page_break') html+='<div class="border-top small text-muted">— Sayfa sonu —</div>';
      html+='</section>';
      if(finishPreviousPair){html+='</div></div>';pairIndex=-1;}
    });
    html+='<div class="qdms-v15-paper-footer small text-muted">Hazırlayan · Kontrol Eden · Onaylayan | Gerçek sayfa numarası PDF önizlemesinde</div>';
    fullPreview.innerHTML=html;
  }
  form.addEventListener('input',event=>{if(event.target.closest('#qdms-document-content')) return;refreshFullPreview();});
  select.addEventListener('change', () => { if (!isEdit) fetchSchema(select.value); });
  if (isEdit && initial?.format === 'blocks_v1') {
    blocks = initial.blocks || []; answers = initial.values || {}; render();
  } else if (select.value) {
    fetchSchema(select.value);
  }
  form.addEventListener('submit', event => {
    if (!ready || !blocks.length) {
      event.preventDefault(); msg.textContent = 'Şablon alanları henüz yüklenmedi.'; return;
    }
    const values = {};
    for (const element of display.querySelectorAll('[data-answer]')) {
      values[element.dataset.answer] = element.type === 'checkbox' ? element.checked : element.value;
    }
    hidden.value = JSON.stringify({values,blocks,source_bindings:sourceBindings,block_layout:documentLayout,page:pageLayout});
    if(hidden.value.length>1900000){
      event.preventDefault();
      msg.textContent='Kayıt boyutu sınırı aşıldı. Görselleri küçültüp yeniden deneyin ('+Math.ceil(hidden.value.length/1024)+' KB).';
      msg.scrollIntoView({behavior:'smooth',block:'center'});
      return;
    }
    msg.textContent = 'Taslak kaydediliyor...';
  });
})();
