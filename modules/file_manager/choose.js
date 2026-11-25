import {pickPreset,hasPresets} from '../site-editor/preset-picker.js?v=2';
export const libraryPath = value => typeof value==='string' && value.startsWith('/files/') &&
  new URL(value,location.origin).pathname.startsWith('/files/');
export function pickFile(kind,presetScope=null) {
  return new Promise(resolve => {
    const dialog=document.createElement('dialog');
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
    dialog.append(panel,cancel); document.body.append(dialog); dialog.showModal();
  });
}
