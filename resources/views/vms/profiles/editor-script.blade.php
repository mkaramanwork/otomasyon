@once
<script>
(()=>{
function init(){
 const labels=@js(config('vms_ui.labels'));
 const label=k=>labels[k]||k.replaceAll('_',' ');
 const el=(tag,cls,text)=>{const e=document.createElement(tag);if(cls)e.className=cls;if(text!==undefined)e.textContent=text;return e;};
 const number=s=>{s=String(s).trim().replace(',','.');if(!s||!/^[-+]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[-+]?\d+)?$/i.test(s)||!Number.isFinite(Number(s)))throw Error('Geçerli bir sayı girin: '+s);return Number(s);};
 const list=s=>{const a=s.trim().split(/[\s;]+/).filter(Boolean);if(!a.length)throw Error('En az bir değer girin.');return a.map(number);};
 function field(k,v,container,template=v){
  const wrap=el('div','col-12');container.append(wrap);wrap.append(el('label','form-label fw-semibold',label(k)));
  if(Array.isArray(v)&&v.every(x=>typeof x==='number')&&(!v.length?Array.isArray(template)&&template.every(x=>typeof x==='number'):true)){
   const t=el('textarea','form-control');t.rows=3;t.value=v.join('\n');wrap.append(t,el('div','form-text','Her satıra bir değer veya Excel sütunu.'));return ()=>list(t.value);
  }
  if(Array.isArray(v)){
   const box=el('div','border rounded p-2');wrap.append(box);const readers=[];
   const add=x=>{const row=el('div','border-bottom p-2 mb-2');box.append(row);const title=el('div','d-flex justify-content-between align-items-center');row.append(title);title.append(el('strong','','Grup / satır'));const del=el('button','btn btn-sm btn-outline-danger','Kaldır');del.type='button';title.append(del);const sub=el('div','row g-2');row.append(sub);const read=field('value',x,sub,Array.isArray(template)?template[0]:x);const item={read,row};readers.push(item);del.onclick=()=>{readers.splice(readers.indexOf(item),1);row.remove();};};
   v.forEach(add);const b=el('button','btn btn-sm btn-outline-primary mt-2','+ Grup / satır ekle');b.type='button';box.append(b);b.onclick=()=>add(JSON.parse(JSON.stringify((Array.isArray(template)&&template.length?template[0]:v[0])??0)));return ()=>readers.map(r=>r.read());
  }
  if(v!==null&&typeof v==='object'){
   const box=el('div','row g-2 border rounded p-2');wrap.append(box);const readers=Object.create(null);Object.entries(v).forEach(([key,val])=>readers[key]=field(key,val,box));
   if(k==='variables'){const b=el('button','btn btn-sm btn-outline-primary','+ Değişken');b.type='button';box.append(b);b.onclick=()=>{const n=prompt('Formül sembolü');if(n&&/^[A-Za-z_][A-Za-z0-9_]*$/.test(n)&&!['__proto__','constructor','prototype'].includes(n)&&!Object.hasOwn(readers,n))readers[n]=field(n,0,box);};}
   return ()=>Object.fromEntries(Object.entries(readers).map(([key,r])=>[key,r()]));
  }
  wrap.className='col-md-6';const t=el('input','form-control');t.type='text';t.value=v??'';if(typeof v==='number')t.inputMode='decimal';wrap.append(t);return ()=>typeof v==='number'?number(t.value):t.value;
 }
 document.querySelectorAll('[data-vms-editor]').forEach(root=>{
  const spec=JSON.parse(root.querySelector('[data-spec]').textContent),raw=root.querySelector('[data-json]'),fields=root.querySelector('[data-fields]'),error=root.querySelector('[data-error]');let reader,advanced=false;
  const render=()=>{fields.replaceChildren();try{const obj=JSON.parse(raw.value);if(!obj||Array.isArray(obj)||typeof obj!=='object')throw Error('JSON nesnesi gerekli.');const rr=Object.entries(obj).map(([k,v])=>[k,field(k,v,fields,spec.example[k])]);reader=()=>Object.fromEntries(rr.map(([k,r])=>[k,r()]));error.textContent='';}catch(e){advanced=true;error.textContent=e.message;}raw.hidden=!advanced;fields.style.display=advanced?'none':'';};
  const sync=()=>{if(!advanced)raw.value=JSON.stringify(reader(),null,2);else JSON.parse(raw.value);};
  root.querySelector('[data-advanced]').onclick=()=>{try{sync();advanced=!advanced;render();}catch(e){error.textContent=e.message;}};
  root.querySelector('[data-example]').onclick=()=>{if(confirm('Mevcut veri örnek değerlerle değiştirilsin mi?')){raw.value=JSON.stringify(spec.example,null,2);advanced=false;render();}};
  root.addEventListener('vms-example',e=>{spec.example=e.detail;raw.value=JSON.stringify(spec.example,null,2);advanced=false;render();});
  raw.removeAttribute('required');render();root.closest('form').addEventListener('submit',e=>{try{sync();error.textContent='';}catch(err){e.preventDefault();error.textContent=err.message;}});
 });
}
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
</script>
@endonce
