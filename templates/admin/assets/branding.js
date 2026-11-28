import {pickFile,libraryPath} from './core/file_manager/choose.js?v=20261126-3';
export function brandingPreview(path){
    return libraryPath(path)?'/vid/media-preview.php?path='+encodeURIComponent(path):'';
}
function setImage(id,path) {
    const field=document.getElementById(id);
    const preview=[...document.querySelectorAll('[data-branding-preview]')].find(el=>el.dataset.brandingPreview===id);
    if(!field||!preview||(path!==''&&!libraryPath(path)))return;
    field.value=path;
    const url=brandingPreview(path);
    if(url){preview.src=url;preview.hidden=false;}else{preview.removeAttribute('src');preview.hidden=true;}
    field.dispatchEvent(new Event('input',{bubbles:true}));
    field.dispatchEvent(new Event('change',{bubbles:true}));
}
if(typeof document!=='undefined'){
    for(const button of document.querySelectorAll('[data-branding-pick]'))button.addEventListener('click',async()=>{
        button.disabled=true;
        try{const item=await pickFile('image');if(item)setImage(button.dataset.brandingPick,item.path);}
        finally{button.disabled=false;}
    });
    for(const button of document.querySelectorAll('[data-branding-clear]'))button.addEventListener('click',()=>setImage(button.dataset.brandingClear,''));
}
