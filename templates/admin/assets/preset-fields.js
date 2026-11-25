import {pickFile} from '/modules/file_manager/choose.js?v=20261126-3';
import {pickPreset,hasPresets} from '/modules/site-editor/preset-picker.js?v=2';
function button(label,action) {const b=document.createElement('button');b.type='button';b.textContent=label;b.addEventListener('click',action);return b;}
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
    const preview=document.getElementById(field.id.replace(/^inputimg/,'img'));
    function updatePreview() {
      if(!preview)return;
      const value=field.value.trim();
      if(!value){preview.hidden=true;preview.removeAttribute('src');return;}
      try{
        const url=new URL(value,location.origin);
        if(!['http:','https:'].includes(url.protocol)||url.username||url.password)throw Error('invalid image');
        preview.src=url.origin===location.origin&&url.pathname.startsWith('/files/')
          ?'/vid/media-preview.php?path='+encodeURIComponent(url.pathname):url.href;
        preview.hidden=false;
      }catch{preview.hidden=true;preview.removeAttribute('src');}
    }
    field.addEventListener('input',updatePreview);field.addEventListener('change',updatePreview);
    open.addEventListener('click',async()=>{
      open.disabled=true;
      try {const file=await pickFile('image');if(file&&field.isConnected){field.value=file.path;changed(field);}}
      finally {open.disabled=false;}
    });
    updatePreview();
  }
  if(typeof HTMLDialogElement==='undefined'||typeof HTMLDialogElement.prototype.showModal!=='function')return;
  for(const select of root.querySelectorAll('select[data-cover-theme]:not([data-preset-bound])')) {
    const items=[...select.options].filter(o=>o.value).map(o=>({path:o.value,label:o.textContent.trim()}));
    if(!items.length)continue;
    select.dataset.presetBound='1';
    const label=select.closest('label')||select;
    const open=button('Выбрать иллюстрацию',async()=>{
      const selected=await pickPreset(null,{items,current:select.value});
      if(selected){select.value=selected.path;changed(select);}
    });
    label.after(open);label.hidden=true;
  }
  for(const field of root.querySelectorAll('input[data-preset-scope]:not([data-preset-bound])')) {
    const scope=field.dataset.presetScope;
    if(!hasPresets(scope))continue;
    field.dataset.presetBound='1';
    const actions=document.createElement('span');actions.className='sps-preset-field-actions';
    actions.append(button('Предустановленные',async()=>{
      const selected=await pickPreset(scope,{current:field.value});
      if(selected){field.value=selected.path;changed(field);}
    }));
    if(scope==='banner')actions.append(button('Автоматически',()=>{field.value='';changed(field);}));
    field.after(actions);
  }
}
bind(document);
document.addEventListener('sps-init-editors',e=>{if(e.detail?.querySelectorAll)bind(e.detail);});
