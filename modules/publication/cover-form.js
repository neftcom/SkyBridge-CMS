import {editPhoto} from '/templates/admin/assets/core/site-editor/media-dialog.js?v=20261126-2';
import {withMediaLock,uploadForEditor} from '/templates/admin/assets/core/site-editor/media-client.js';
import {coverPhotoUrl,bindCoverPreview} from '/templates/admin/assets/media-preview.js?v=1';
for(const root of document.querySelectorAll('[data-publication-cover]')) {
  const field=root.querySelector('#inputimg'),preview=root.querySelector('[data-cover-preview]');
  const show=bindCoverPreview(preview,()=>{status.textContent='Изображение недоступно.';});
  const update=()=>show(coverPhotoUrl(field.value,location.origin));
  const change=value=>{field.value=value;field.dispatchEvent(new Event('input',{bubbles:true}));};
  root.querySelector('[data-cover-auto]').onclick=()=>change('');
  const status=document.createElement('span');status.setAttribute('role','status');root.append(status);
  const pick=root.querySelector('[data-cover-pick]');
  pick.onclick=async()=>{
    pick.disabled=true;
    try{
      const form=field.form;
      const result=await withMediaLock(form,()=>editPhoto({current:field.value,cover:true,send:(file,kind)=>uploadForEditor(form,file,kind)}));
      if(result){change(result.path);status.textContent=result.summary||'Фотография подготовлена.';}
    }catch(error){status.textContent=error.message||'Не удалось подготовить фотографию.';}
    finally{pick.disabled=false;}
  };
  field.addEventListener('input',update);
  update();
}
