import {pickPreset,hasPresets} from '../site-editor/preset-picker.js?v=2';
export function libraryPath(value) {
  if(typeof value!=='string'||!value.startsWith('/files/'))return false;
  try {
    const parts=value.slice(7).split('/');
    return parts.length>0&&parts.every(part=>{
      const name=decodeURIComponent(part);
      return name!==''&&!name.startsWith('.')&&!/[\x00-\x1f\x7f/\\<>"'&?#%]/u.test(name)&&!name.toLowerCase().endsWith('.lock');
    });
  } catch {return false;}
}
export function pickFile(kind,presetScope=null) {
  return new Promise(resolve => {
    const dialog=document.createElement('dialog');
    if(typeof dialog.showModal!=='function'||!['image','file'].includes(kind)){resolve(null);return;}
    dialog.setAttribute('aria-label',kind==='image'?'Выбор изображения':'Выбор файла');
    const panel=document.createElement('iframe');
    panel.title=dialog.getAttribute('aria-label'); panel.src='/vid/iframefiles.php?pick='+kind;
    panel.style.cssText='display:block;width:min(720px,78vw);height:50vh;border:0';
    const cancel=document.createElement('button'); cancel.type='button'; cancel.textContent='Закрыть';
    cancel.onclick=()=>dialog.close();
    const opener=document.activeElement;
    let selected=null;
    const receive=event=>{
      if(event.source!==panel.contentWindow || event.origin!==location.origin ||
         event.data?.type!=='sps-media' || !libraryPath(event.data.path)) return;
      if(!dialog.open||typeof event.data.name!=='string')return;
      selected={path:event.data.path,name:event.data.name}; dialog.close();
    };
    dialog.addEventListener('close',()=>{
      window.removeEventListener('message',receive); dialog.remove(); if(opener?.isConnected)opener.focus(); resolve(selected);
    },{once:true});
    window.addEventListener('message',receive);
    if(kind==='image' && presetScope && hasPresets(presetScope)) {
      const preset=document.createElement('button');preset.type='button';preset.textContent='Предустановленные изображения';
      preset.onclick=async()=>{const found=await pickPreset(presetScope);if(found&&dialog.open){selected=found;dialog.close();}};
      dialog.append(preset);
    }
    dialog.append(panel,cancel);document.body.append(dialog);
    try{dialog.showModal();}catch{window.removeEventListener('message',receive);dialog.remove();resolve(null);}
  });
}
