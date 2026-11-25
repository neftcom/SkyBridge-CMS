import {pickPreset} from '../site-editor/preset-picker.js?v=2';
import {editPhoto} from '../site-editor/media-dialog.js?v=20261126-2';
import {withMediaLock,uploadForEditor} from '../site-editor/media-client.js';
import {coverPhotoUrl,bindCoverPreview} from '../publication/cover-preview.js?v=1';
const topic=document.getElementById('job-topic');
const field=document.getElementById('inputimg');
const preview=document.getElementById('job-photo-preview');
const note=document.getElementById('job-photo-note');
if (topic && field && preview && note) {
    const fallback=()=>topic.selectedOptions[0]?.dataset.image || '';
    const show=bindCoverPreview(preview,fallback,()=>{note.textContent='Фотография недоступна — показана тематическая иллюстрация.';});
    function update() {
        const url=coverPhotoUrl(field.value,new Set(),location.origin);
        note.textContent=url?'Фотография объекта':'Тематическая иллюстрация';
        show(url);
    }
    topic.addEventListener('change',update);
    field.addEventListener('input',update);
    function applyPreset(file) {
        const option=[...topic.options].find(o=>o.dataset.image===file.path);
        if(!option)return false;
        topic.value=option.value;field.value='';
        topic.dispatchEvent(new Event('change',{bubbles:true}));
        field.dispatchEvent(new Event('input',{bubbles:true}));
        field.form?.dispatchEvent(new Event('sps-draft-change'));return true;
    }
    document.getElementById('job-photo-default').addEventListener('click',async()=>{
        const file=await pickPreset('jobs',{current:fallback()});
        if(file)applyPreset(file);
    });
    const choose=document.getElementById('job-photo-pick');
    choose.addEventListener('click',async()=>{
        choose.disabled=true;
        try {
            const form=field.form;
            const file=await withMediaLock(form,()=>editPhoto({current:field.value,cover:true,presetScope:'jobs',send:(file,kind)=>uploadForEditor(form,file,kind)}));
            if(file?.preset){applyPreset(file);} else if(file){field.value=file.path;field.dispatchEvent(new Event('input',{bubbles:true}));note.textContent=file.summary||'Фотография объекта';}
        } catch (error) {
            note.textContent=error.message||'Не удалось открыть выбор файла. Повторите попытку.';
        } finally {choose.disabled=false;}
    });
    update();
}
