import {editPhoto} from '../site-editor/media-dialog.js?v=20261126-2';
import {withMediaLock,uploadForEditor} from '../site-editor/media-client.js';
import {coverPhotoUrl,bindCoverPreview} from '../publication/cover-preview.js?v=2';
const topic=document.getElementById('job-topic');
const field=document.getElementById('inputimg');
const preview=document.getElementById('job-photo-preview');
const note=document.getElementById('job-photo-note');
if (topic && field && preview && note) {
    const fallback=()=>topic.selectedOptions[0]?.dataset.image || '';
    const show=bindCoverPreview(preview,fallback,()=>{note.textContent='Фотография недоступна.';});
    function update() {
        const url=coverPhotoUrl(field.value,new Set(),location.origin);
        note.textContent=url?'Фотография объекта':'Фотография не выбрана';
        show(url);
    }
    topic.addEventListener('change',update);
    field.addEventListener('input',update);
    document.getElementById('job-photo-default').addEventListener('click',()=>{
        field.value='';
        field.dispatchEvent(new Event('input',{bubbles:true}));
        field.form?.dispatchEvent(new Event('sps-draft-change'));
    });
    const choose=document.getElementById('job-photo-pick');
    choose.addEventListener('click',async()=>{
        choose.disabled=true;
        try {
            const form=field.form;
            const file=await withMediaLock(form,()=>editPhoto({current:field.value,cover:true,presetScope:'jobs',send:(file,kind)=>uploadForEditor(form,file,kind)}));
            if(file && !file.preset){field.value=file.path;field.dispatchEvent(new Event('input',{bubbles:true}));note.textContent=file.summary||'Фотография объекта';}
        } catch (error) {
            note.textContent=error.message||'Не удалось открыть выбор файла. Повторите попытку.';
        } finally {choose.disabled=false;}
    });
    update();
}
