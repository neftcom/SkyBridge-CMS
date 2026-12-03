import {pickFile} from '/templates/admin/assets/core/file_manager/choose.js?v=20261128-2';
import {coverPhotoUrl,bindCoverPreview} from '/templates/admin/assets/media-preview.js?v=1';
function changed(field) {
  field.dispatchEvent(new Event('input',{bubbles:true}));
  field.dispatchEvent(new Event('change',{bubbles:true}));
  field.form?.dispatchEvent(new Event('sps-draft-change'));
}
function bind(root) {
  for(const open of root.querySelectorAll('button[data-file-field]:not([data-file-bound])')) {
    const field=document.getElementById(open.dataset.fileField);
    if(!field)continue;
    open.dataset.fileBound='1';
    open.addEventListener('click',async()=>{
      open.disabled=true;
      try {const file=await pickFile('file');if(file&&field.isConnected){field.value=file.path;changed(field);}}
      finally {open.disabled=false;}
    });
  }
  for(const clear of root.querySelectorAll('button[data-clear-field]:not([data-clear-bound])')) {
    const field=document.getElementById(clear.dataset.clearField);
    if(!field)continue;
    clear.dataset.clearBound='1';
    clear.addEventListener('click',()=>{field.value='';changed(field);});
  }
  for(const open of root.querySelectorAll('button[data-image-field]:not([data-image-bound])')) {
    const field=document.getElementById(open.dataset.imageField);
    if(!field)continue;
    open.dataset.imageBound='1';
    const preview=document.getElementById(open.dataset.imagePreview||field.id.replace(/^inputimg/,'img'));
    const show=preview?.tagName==='IMG'?bindCoverPreview(preview):()=>{};
    const updatePreview=()=>show(coverPhotoUrl(field.value,location.origin));
    field.addEventListener('input',updatePreview);field.addEventListener('change',updatePreview);
    open.addEventListener('click',async()=>{
      open.disabled=true;
      try {const file=await pickFile('image');if(file&&field.isConnected){field.value=file.path;changed(field);}}
      finally {open.disabled=false;}
    });
    updatePreview();
  }

}
bind(document);
document.addEventListener('sps-init-editors',e=>{if(e.detail?.querySelectorAll)bind(e.detail);});
