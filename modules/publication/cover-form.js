import {editPhoto} from '../site-editor/media-dialog.js?v=20261126-2';
import {withMediaLock,uploadForEditor} from '../site-editor/media-client.js';
import {automaticCover,coverPhotoUrl,bindCoverPreview} from './cover-preview.js?v=1';
for(const root of document.querySelectorAll('[data-publication-cover]')) {
  const field=root.querySelector('#inputimg'),select=root.querySelector('[data-cover-theme]'),preview=root.querySelector('[data-cover-preview]');
  const choices=new Set([...select.options].map(o=>o.value));
  const title=field.form?.elements.namedItem(root.dataset.titleField);
  const rules=JSON.parse(root.dataset.coverRules||'[]');
  const automatic=()=>automaticCover(rules,title?.value,root.dataset.fallback);
  const show=bindCoverPreview(preview,automatic,()=>{status.textContent='Изображение недоступно — показана автоматическая обложка.';});
  function update() {
    const value=field.value.trim();
    select.value=choices.has(value)?value:'';
    show(coverPhotoUrl(value,choices,location.origin));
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
  update();
}
