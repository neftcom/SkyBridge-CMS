import {pickFile} from '/templates/admin/assets/core/file_manager/choose.js';
document.addEventListener('click',async event=>{
  const button=event.target.closest('[data-core-file]');
  if(!button)return;
  const field=document.getElementById(button.dataset.coreFile);
  if(!field||button.disabled)return;
  button.disabled=true;
  try {
    const file=await pickFile(button.dataset.kind==='image'?'image':'file');
    if(file){field.value=file.path;field.dispatchEvent(new Event('input',{bubbles:true}));}
  } finally {button.disabled=false;}
});
