/* MK QDMS Studio V1.3 - safe inline markup + @-document lookup (no third-party JS). */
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
  const newId = () => window.crypto?.randomUUID?.() || 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, x => {const r = Math.random()*16|0; return (x === 'x' ? r : (r&3|8)).toString(16);});
  let popup = null, popupInput = null, currentMatches = [], activeMatch = 0, matchStart = 0, matchEnd = 0;
  let requestNo = 0, timer = null, lastLookup = new Map();

  function renderInline(raw) {
    const parts = String(raw ?? '').split(/(@\{[1-9]\d{0,17}\})/g);
    return parts.map((part, i) => {
      if (i % 2 === 1) {
        const id = part.slice(2, -1);
        const found = lastLookup.get(id);
        return `<span class="qdms-ref-pill">@${esc(found ? found.doc_no : '#'+id)}</span>`;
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
      if (block.origin === 'user') return `<div class="qdms-custom-structure border-start border-primary ps-3 mb-2 mt-3"><div class="d-flex align-items-center gap-2 flex-wrap"><strong class="small text-primary">Özel başlık</strong><select class="form-select form-select-sm" style="width:120px" data-custom-level="${esc(block.id)}">${[1,2,3,4].map(n=>`<option value="${n}" ${n===level?'selected':''}>${n===1?'1 Ana başlık':n===2?'1.1 Alt başlık':n===3?'1.1.1 Alt-alt başlık':'1.1.1.1 Dördüncü düzey'}</option>`).join('')}</select><button type="button" class="btn btn-sm btn-outline-danger" data-remove-custom="${esc(block.id)}">Kaldır</button></div><input class="form-control mt-2" maxlength="350" data-custom-heading="${esc(block.id)}" value="${esc(block.text || '')}" placeholder="Başlık metni">${typographyToolbar(block)}</div>`;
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
          <span class="qdms-toolbar-tip">Seçili metni biçimlendir; <kbd>@</kbd> ile doküman bağla</span>
        </div>
        <textarea ${answerAttrs} rows="6" class="form-control qdms-rich-textarea" data-rich-preview="1">${esc(value)}</textarea>
        <div class="qdms-mention-list d-none" role="listbox" aria-label="Doküman önerileri"></div>
        <div class="qdms-rich-preview"><div class="qdms-rich-preview-label">Canlı önizleme</div><div class="qdms-rich-preview-body" style="${inlineStyle(block)}">${renderInline(value)}</div></div>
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
        <textarea ${answerAttrs} rows="5" class="form-control">${esc(value)}</textarea></div>`;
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
      return `<div class="mb-3 ${ft === 'textarea' ? 'qdms-answer-wrap' : ''}">${editor}<label class="form-label" for="${esc(id)}">${label}${block.required ? ' *' : ''}</label>${control}${ft === 'textarea' ? '<div class="qdms-mention-list d-none" role="listbox" aria-label="Doküman önerileri"></div>' : ''}</div>`;
    }
    if (block.type === 'divider') return '<hr>';
    if (block.type === 'page_break') return '<div class="alert alert-light py-1 small">Sayfa sonu (PDF yayını sonraki sürümde)</div>';
    return '';
  }

  function render() {
    closePopup();
    display.innerHTML = blocks.map(b => `<section class="qdms-v23-block border-bottom pb-3 mb-3" data-block-id="${esc(b.id)}">
      <div class="small text-muted mb-1 d-flex align-items-center justify-content-between">
        <span>${b.origin === 'user' ? 'Dokümana özel blok' : 'Şablondan gelen blok'}</span>
        ${b.origin === 'user' ? `<button type="button" class="btn btn-sm btn-light" data-qdms-drag-block="${esc(b.id)}" draggable="true" title="Bu bloğu sürükle">↕ Taşı</button>` : ''}
      </div>${contentElement(b)}</section>`).join('');
    loading.style.display = 'none';
    ready = true;
    refreshInsertTargets();
    refreshFullPreview();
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
    if (output) output.innerHTML = renderInline(input.value);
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
      if (block && block.type==='table') block.columns=target.value.split('|').map(v=>v.trim()).filter(Boolean).slice(0,12);
    }
    if (target.matches('[data-answer]')) {
      answers[target.dataset.answer]=target.type==='checkbox' ? target.checked : target.value;
    }
    if (target.matches('textarea[data-answer]:not([id^="unused-"])')) onTextInput(target);
    refreshFullPreview();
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
    const index=blocks.findIndex(b=>b.id===button.dataset.removeCustom && b.origin==='user');
    if (index<0 || !window.confirm('Bu özel bölüm taslaktan kaldırılsın mı?')) return;
    const [removed]=blocks.splice(index,1); delete answers[removed.id]; delete sourceBindings[removed.id]; render();
  });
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
  display.addEventListener('dragover',ev=>{if(dragging && ev.target.closest('[data-block-id]'))ev.preventDefault();});
  display.addEventListener('drop',ev=>{
    const target=ev.target.closest('[data-block-id]');if(!dragging||!target)return;
    ev.preventDefault();
    for(const input of display.querySelectorAll('[data-answer]'))answers[input.dataset.answer]=input.type==='checkbox'?input.checked:input.value;
    const afterId=target.dataset.blockId;
    if(dragging.type==='new')addCustom(dragging.blockType,dragging.level,afterId);
    if(dragging.type==='move'){
      const idx=blocks.findIndex(b=>b.id===dragging.id);
      if(idx>=0 && blocks[idx].origin==='user' && dragging.id!==afterId){
        const [one]=blocks.splice(idx,1),after=blocks.findIndex(b=>b.id===afterId);
        blocks.splice(after+1,0,one);render();
      }
    }
    dragging=null;
  });
  display.addEventListener('click',ev=>{
    const btn=ev.target.closest('[data-source-unbind]');if(!btn)return;
    delete sourceBindings[btn.dataset.sourceUnbind];render();
  });
  window.QdmsDocumentEditor={
    addSourceTable(source,chosen,afterId=null){
      if(!ready||!source||!Array.isArray(source.columns))return false;
      const columns=Array.isArray(chosen)&&chosen.length?chosen:source.columns;
      const ids=columns.map(c=>source.columns.indexOf(c));
      if(ids.some(i=>i<0)||columns.length>10||blocks.length>=250)return false;
      const block={id:newId(),type:'table',origin:'user',columns,rows:[]};
      let idx=afterId?blocks.findIndex(b=>b.id===afterId):blocks.length-1;
      if(idx<0)idx=blocks.length-1;
      blocks.splice(idx+1,0,block);
      answers[block.id]=(source.rows||[]).map(row=>ids.map(i=>String(row[i]??'').replaceAll('|','/').replace(/[\r\n]/g,' ')).join(' | ')).join('\n');
      sourceBindings[block.id]={key:source.key,name:source.name,columns};
      render();return true;
    }
  };

  function refreshFullPreview() {
    if(!fullPreview) return;
    const code=esc(form.querySelector('[name="doc_no"]')?.value||'DOC-...');
    const title=esc(form.querySelector('[name="title"]')?.value||'Doküman Başlığı');
    const rev=esc(form.querySelector('[name="revision_no"]')?.value||'00');
    const publish=esc(form.querySelector('[name="publish_date"]')?.value||'Belirlenmedi');
    const logo=form.dataset.logoUrl ? `<img src="${esc(form.dataset.logoUrl)}" alt="KYS logosu" style="max-width:70px;max-height:52px">` : '<span class="text-muted small">LOGO</span>';
    let html=`<div class="qdms-v15-paper-header"><div>${logo}</div><strong>${title}</strong><div class="small">Dok. No: ${code}<br>Rev: ${rev}<br>Planlanan yayın: ${publish}</div></div>`;
    const nums=[0,0,0,0];
    blocks.forEach(block=>{
      const val=currentValue(block);
      if(block.type==='heading') {
        const level=Math.max(1,Math.min(4,Number(block.level)||1));
        for(let i=0;i<level-1;i++) if(nums[i]===0) nums[i]=1;
        nums[level-1]++;
        for(let i=level;i<4;i++) nums[i]=0;
        const number=block.number_override || nums.slice(0,level).join('.');
        html+=`<div class="qdms-preview-heading mt-3" style="${inlineStyle(block)}"><strong>${esc(number)}. ${esc(block.text)}</strong></div>`;
      } else if(block.type==='paragraph') html+=`<div class="qdms-rich-display my-2" style="${inlineStyle(block)}">${renderInline(val)}</div>`;
      else if(block.type==='bullet_list'||block.type==='ordered_list') {
        let n=0; html+='<div class="mb-3">';
        String(val||'').split(/\r?\n/).forEach(line=>{if(!line.trim()) return;const level=Math.min(3,Math.floor((line.match(/^ */)?.[0]?.length||0)/2));if(level===0) n++;html+=`<div style="padding-left:${level*16}px">${block.type==='ordered_list'?n+'.':'•'} ${renderInline(line.trim())}</div>`;});
        html+='</div>';
      } else if(block.type==='table') {
        const cols=block.columns||[];
        html+='<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr>'+cols.map(c=>`<th>${esc(c)}</th>`).join('')+'</tr></thead><tbody>';
        String(val||'').split(/\r?\n/).filter(s=>s.trim()).forEach(line=>{const cells=line.split('|');html+='<tr>'+cols.map((_,i)=>`<td>${esc((cells[i]||'').trim())}</td>`).join('')+'</tr>';});
        html+='</tbody></table></div>';
      } else if(block.type==='field') html+=`<div class="my-2"><strong>${esc(block.label||block.key)}:</strong> ${renderInline(val===true?'Evet':val===false?'Hayır':val)}</div>`;
      else if(block.type==='divider') html+='<hr>';
      else if(block.type==='page_break') html+='<div class="border-top small text-muted">— Sayfa sonu —</div>';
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
    hidden.value = JSON.stringify({values,blocks,source_bindings:sourceBindings});
    msg.textContent = 'Taslak kaydediliyor...';
  });
})();
