/* V4.02.1: presentation adapter; original editor controls remain authoritative. */
(()=>{'use strict';
 const $=id=>document.getElementById(id);
 const paper=$('qdms-paper-content')||$('qdms-live-paper');if(!paper)return;
 const template=!!$('qdms-template-form'),form=$('qdms-template-form')||$('qdms-document-form');
 const scroll=paper.parentElement;
 const oldGrid=template?form.querySelector('.qdms-studio-grid'): $('qdms-document-fields')?.parentElement?.parentElement;
 if(!oldGrid)return;
 const el=(tag,cls,text)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(text)n.textContent=text;return n;};
 const button=(text,fn)=>{const b=el('button','q421-button',text);b.type='button';b.addEventListener('click',fn);return b;};
 const shell=el('section','q421-studio'),head=el('div','q421-head'),ribbon=el('div','q421-ribbon'),work=el('div','q421-work'),left=el('aside','q421-side q421-left'),center=el('main','q421-center'),right=el('aside','q421-side q421-right'),foot=el('div','q421-foot');
 const caption=el('div','q421-brand','MKWeP  /  QDMS STUDIO');head.append(caption,el('span','q421-mode',template?'Şablon tasarımı':'Doküman düzenleme'));
 const save=form.querySelector('button[type=submit]');
 head.append(button('Kaydet',()=>save?.click()),button('Tam ekran',()=>{shell.classList.toggle('q421-full');}));
 const tabs=el('div','q421-tabs'),tools=el('div','q421-tools');ribbon.append(tabs,tools);
 const groups=new Map();let activeTab='';
 function group(name,nodes){const pane=el('div','q421-tools-group');for(const n of nodes)if(n)pane.append(n);groups.set(name,pane);tools.append(pane);const b=button(name,()=>activate(name));b.dataset.tab=name;tabs.append(b);}
 function activate(name){activeTab=name;for(const [k,p] of groups)p.hidden=k!==name;for(const b of tabs.children){b.classList.toggle('active',b.dataset.tab===name);b.setAttribute('aria-pressed',String(b.dataset.tab===name));}}
 const leftTitle=el('div','q421-panel-title','TASARIM / İÇERİK'),rightTitle=el('div','q421-panel-title','CANLI VERİ VE ÖZELLİKLER');left.append(leftTitle);right.append(rightTitle);
 const paneTabs=el('div','q421-tabs'),data=el('div','q421-pane'),props=el('div','q421-pane');right.append(paneTabs,data,props);
 function pane(which){data.hidden=which!=='data';props.hidden=which!=='props';for(const b of paneTabs.children)b.classList.toggle('active',b.dataset.pane===which);}
 for(const [key,label] of [['data','Canlı veri'],['props','Özellikler']]){const b=button(label,()=>pane(key));b.dataset.pane=key;paneTabs.append(b);}
 const page=el('div','q421-page-tools'),headerTools=el('div','q421-page-tools');
 const insertTools=el('div','q421-insert-tools');
 if(template){
  const panels=[...oldGrid.querySelectorAll(':scope > section')];const toolPanel=panels[0],blockPanel=panels[1],propPanel=panels[2];
  if(!toolPanel||!blockPanel||!propPanel)return;
  const originalButtons=toolPanel.querySelector('.qdms-tool-grid');if(originalButtons)insertTools.append(originalButtons);
  headerTools.append(toolPanel);left.append(blockPanel);
  const pal=propPanel.querySelector('.qd402-palette');if(pal)data.append(pal);
  blockPanel.classList.add('q423-block-panel');
  const prop=$('qdms-properties');if(prop)props.append(prop);
  const context=$('qdms-v332-context-panel');if(context){const details=el('details','q421-context');details.open=false;details.append(el('summary','','Ana kayıt ve modül ataması'),context);data.append(details);}
  const history=el('div','q421-inline-tools');for(const id of ['qdms-undo','qdms-redo'])if($(id))history.append($(id));group('Giriş',[history,button('Blok özellikleri',()=>pane('props'))]);
 }else{
  const fields=$('qdms-document-fields'),toolbar=fields.querySelector('.qdms-v15-toolbar'),source=$('qdms-v23-source-panel');
  if(toolbar)insertTools.append(toolbar);if(source)data.append(source);
  left.append(fields); // retains loading/content and all existing delegated handlers
  const previewCard=scroll.closest('.card');const pageRow=$('qdms-doc-page-size')?.closest('.row');if(pageRow)page.append(pageRow);
  props.append(el('p','q421-help','Belge üzerinde bir blok veya hücre seç. Ayrıntılı düzenleme araçları İçerik panelinde açılır.'));
  props.append(button('İçerik panelini göster',()=>{left.hidden=false;}));
  group('Giriş',[button('İçerik paneli',()=>{left.hidden=false;}),button('Canlı veri',()=>pane('data'))]);
 }
 group('Ekle',[insertTools]);group('Sayfa düzeni',[page,headerTools]);
 group('Canlı veri',[button('Veri kaynakları',()=>{right.hidden=false;pane('data');}),button('Bağlantı özellikleri',()=>{right.hidden=false;pane('props');})]);
 let zoom=100;const zoomText=el('span','q421-zoom','100%');function changeZoom(v){zoom=Math.max(50,Math.min(150,v));paper.style.zoom=zoom/100;zoomText.textContent=zoom+'%';}
 function toggleSide(s){s.hidden=!s.hidden;}
 group('Görünüm',[button('Sol panel',()=>toggleSide(left)),button('Sağ panel',()=>toggleSide(right)),button('Panelleri değiştir',()=>work.classList.toggle('q421-swap')),button('Odak modu',()=>{const hide=!left.hidden||!right.hidden;left.hidden=right.hidden=hide;}),button('Varsayılan görünüm',()=>{left.hidden=right.hidden=false;work.classList.remove('q421-swap');changeZoom(100);})]);
 const centerBar=el('div','q421-canvas-title','BELGE  /  Canlı çalışma alanı');center.append(centerBar,scroll);
 work.append(left,center,right);foot.append(el('span','','Çift tık: düzenle  •  Tutamaç: taşı  •  Alanı sürükle: bağla'),button('−',()=>changeZoom(zoom-10)),zoomText,button('+',()=>changeZoom(zoom+10)));
 shell.append(head,ribbon,work,foot);oldGrid.before(shell);oldGrid.hidden=true;oldGrid.classList.add('q421-old-grid');
 activate('Ekle');pane('data');
 const targetStatus=el('div','q423-target','1. Belgeden paragraf veya veri hücresi seçin.');data.prepend(targetStatus);
 paper.addEventListener('click',e=>{const w=e.target.closest('[data-qd402-block]');if(!w)return;const c=e.target.closest('[data-tb-r],[data-qd402-row]');const r=c?.dataset.tbR??c?.dataset.qd402Row;const col=c?.dataset.tbC??c?.dataset.qd402Col;targetStatus.textContent=c&&Number(r)>=0?'Seçili hücre: '+(Number(r)+1)+'. satır / '+(Number(col)+1)+'. sütun':w.querySelector('.qdms-preview-p')||w.querySelector('p')?'Paragraf seçildi.':'Blok seçildi. Tekil veri için paragraf veya veri hücresi seçin.';right.hidden=false;});
 paper.addEventListener('dblclick',()=>{if(template){right.hidden=false;pane('props');}});
 document.addEventListener('qdms423-properties',()=>{right.hidden=false;pane('props');});
 paper.addEventListener('click',e=>{const b=e.target.closest('[data-qd402-block]');if(!b)return;for(const n of paper.querySelectorAll('.q421-selected'))n.classList.remove('q421-selected');b.classList.add('q421-selected');if(template&&!e.target.closest('button,input,textarea,select')){right.hidden=false;}});
 document.addEventListener('keydown',e=>{if(e.key==='Escape')shell.classList.remove('q421-full');});
 // Inline editing with explicit commit; never writes DOM markup to the content model.
 window.QdmsEditInline421=(target,value,apply)=>{if(!target||target.querySelector('.q421-inline-editor'))return;const wrap=el('div','q421-inline-editor'),input=el('textarea','q421-inline-input');input.value=String(value??'');input.rows=2;const actions=el('div','q421-inline-actions');const close=()=>wrap.remove();const commit=()=>{const v=input.value;close();apply(v);};actions.append(button('Uygula',commit),button('Vazgeç',close));wrap.append(input,actions);for(const type of ['click','dblclick','dragstart','mousedown','pointerdown','input','change'])wrap.addEventListener(type,e=>e.stopPropagation());input.addEventListener('keydown',e=>{if(e.key==='Escape'){e.stopPropagation();close();}if(e.key==='Enter'&&(e.ctrlKey||e.metaKey)){e.preventDefault();commit();}});target.append(wrap);input.focus();input.select();};
})();
