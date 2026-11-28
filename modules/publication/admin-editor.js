import {pickFile} from '/templates/admin/assets/core/file_manager/choose.js?v=20261126-3';
const form=document.querySelector('form.sps-publication-editor');
if(form) {
  const file=form.querySelector('[data-publication-file]');
  file?.addEventListener('click',async()=>{
    const target=form.elements.namedItem('link_file');
    if(!target)return;
    file.disabled=true;
    try{
      const selected=await pickFile('file');
      if(selected&&target.isConnected){
        target.value=selected.path;
        target.dispatchEvent(new Event('input',{bubbles:true}));
        target.dispatchEvent(new Event('change',{bubbles:true}));
        form.dispatchEvent(new Event('sps-draft-change'));
      }
    }finally{file.disabled=false;}
  });
  form.querySelector('[data-publication-generate]')?.addEventListener('click',()=>{
    const title=form.elements.namedItem('name_event'),id=form.elements.namedItem('id_event');
    if(!title||!id||!title.value.trim())return;
    id.value=window.urlRusLat(title.value.trim());
    id.dispatchEvent(new Event('input',{bubbles:true}));
  });
}
