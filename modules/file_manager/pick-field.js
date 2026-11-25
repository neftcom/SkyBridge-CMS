import {pickFile} from './choose.js?v=20261126-3';
for (const button of document.querySelectorAll('[data-file-field]:not([data-file-bound])')) {
  const field=document.getElementById(button.dataset.fileField);
  if(!field)continue;
  button.dataset.fileBound='1';
  button.addEventListener('click',async()=>{
    button.disabled=true;
    try {
      const file=await pickFile('file');
      if(file&&field.isConnected){
        field.value=file.path;
        field.dispatchEvent(new Event('input',{bubbles:true}));
        field.dispatchEvent(new Event('change',{bubbles:true}));
        field.form?.dispatchEvent(new Event('sps-draft-change'));
      }
    } finally {button.disabled=false;}
  });
}
