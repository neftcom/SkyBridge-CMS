import {editPhoto} from '../site-editor/media-dialog.js?v=20261126-1';
import {withMediaLock,uploadForEditor} from '../site-editor/media-client.js';
for(const root of document.querySelectorAll('[data-publication-cover]')) {
  const field=root.querySelector('#inputimg'),select=root.querySelector('[data-cover-theme]'),preview=root.querySelector('[data-cover-preview]');
  const choices=new Set([...select.options].map(o=>o.value));
  const title=field.form?.elements.namedItem('name_development');
  const rules=JSON.parse(root.dataset.coverRules||'[]');
  const automatic=()=>rules.find(item=>item.pattern && new RegExp(item.pattern,'iu').test((title?.value||'').trim().replace(/\s+/gu,' ')))?.image || root.dataset.fallback;
  function update() {
    const value=field.value.trim();
    select.value=choices.has(value)?value:'';
    let url=automatic();
    if(value.startsWith('/files/'))url='/vid/media-preview.php?path='+encodeURIComponent(value);
    else if(choices.has(value)&&value)url=value;
    else if(/^https?:\/\//i.test(value)) {
      try {const u=new URL(value);if(!u.username&&!u.password)url=u.href;}catch(_){}
    }
    preview.src=url;
  }
  const change=value=>{field.value=value;field.dispatchEvent(new Event('input',{bubbles:true}));};
  select.onchange=()=>change(select.value);
  root.querySelector('[data-cover-auto]').onclick=()=>change('');
  const status=document.createElement('span');status.setAttribute('role','status');root.append(status);
  const pick=root.querySelector('[data-cover-pick]');
  pick.onclick=async()=>{
    pick.disabled=true;
    try{
      const form=field.form;
      const result=await withMediaLock(form,()=>editPhoto({current:field.value,cover:true,presetScope:root.dataset.coverKind,send:(file,kind)=>uploadForEditor(form,file,kind)}));
      if(result){change(result.path);status.textContent=result.summary||'Фотография подготовлена.';}
    }catch(error){status.textContent=error.message||'Не удалось подготовить фотографию.';}
    finally{pick.disabled=false;}
  };
  field.addEventListener('input',update);
  title?.addEventListener('input',update);
  preview.onerror=()=>{if(preview.getAttribute('src')!==root.dataset.fallback)preview.src=root.dataset.fallback;};
  update();
}
