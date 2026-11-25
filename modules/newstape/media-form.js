import {editPhoto,pickFile,upload} from './media.js?v=20261126-1';
import {withMediaLock,uploadQueue} from '../site-editor/media-client.js';
const root=document.getElementById('news-media');
if (root) {
  const form=root.closest('form'), token=root.dataset.token, preview=document.getElementById('news-preview');
  const cover=form.elements.link_prev, status=document.getElementById('news-media-status');
  const theme=root.querySelector('[data-cover-theme]'), themeValues=new Set([...theme.options].map(o=>o.value));
  const files=document.getElementById('news-files'), list=document.getElementById('news-attachments');
  const newsId=()=>form.elements.id_news.value.trim();
  const owner=()=>form.elements.news_owner.value;
  const idField=form.elements.id_news;
  let lastUploadId='',failedFiles=[];
  const retry=document.getElementById('news-retry'),drop=document.getElementById('news-drop');
  const noteId=()=>{if(lastUploadId && newsId()!==lastUploadId)status.textContent='Адрес новости изменен. Имена ранее загруженных файлов сохранятся.';};
  idField.addEventListener('change',noteId);
  const previewUrl=path=>path.startsWith('/files/')?'/vid/media-preview.php?path='+encodeURIComponent(path):path;
  const title=form.elements.namedItem('name_news');
  const rules=JSON.parse(root.dataset.coverRules);
  const auto=()=>{
    const text=(title?.value||'').trim().replace(/\s+/gu,' ');
    return rules.find(item=>item.pattern && new RegExp(item.pattern,'iu').test(text))?.image
      || rules.find(item=>!item.pattern)?.image || root.dataset.coverAuto;
  };
  const update=()=>{
    const raw=cover.value.trim();theme.value=themeValues.has(raw)?raw:'';
    let image=auto();
    if(raw.startsWith('/files/')) image=previewUrl(raw);
    else if(raw && themeValues.has(raw)) image=raw;
    else if(/^https?:\/\//i.test(raw)){try{const u=new URL(raw);if(!u.username&&!u.password)image=u.href;}catch(_){}}
    preview.hidden=false;preview.src=image;
  };
  update();
  cover.addEventListener('input',update);
  title?.addEventListener('input',update);
  document.getElementById('news-photo').onclick=async()=>{
    if(form.hasAttribute('data-uploading'))return;
    const id=newsId();
    try {const result=await withMediaLock(form,()=>editPhoto({current:cover.value,cover:true,token,newsId:id,owner:owner()}));
      if(result) {if(!result.preset)lastUploadId=id;cover.value=result.path;update();status.textContent=result.preset?'Выбрана иллюстрация: '+result.name:'Обложка готова · '+result.summary;form.dispatchEvent(new Event('sps-draft-change'));}
    } catch(error){status.textContent=error.message||'Не удалось подготовить обложку.';}
  };
  const changeCover=value=>{cover.value=value;cover.dispatchEvent(new Event('input',{bubbles:true}));form.dispatchEvent(new Event('sps-draft-change'));};
  theme.addEventListener('change',()=>changeCover(theme.value));
  document.getElementById('news-default').onclick=()=>changeCover('');
  function attach(result) {
    if([...list.querySelectorAll('input')].some(input=>input.value===result.path)) return;
    const li=document.createElement('li'), input=document.createElement('input'), link=document.createElement('a'), remove=document.createElement('button');
    input.type='hidden'; input.name='news_attachments[]'; input.value=result.path;
    link.href=previewUrl(result.path); link.target='_blank'; link.rel='noopener'; link.textContent=result.name;
    remove.type='button'; remove.textContent='Убрать из новости';
    li.append(input,link,' ',remove); list.append(li);form.dispatchEvent(new Event('sps-draft-change'));
  }
  list.onclick=e=>{if(e.target.matches('button')){e.target.closest('li').remove();form.dispatchEvent(new Event('sps-draft-change'));}};
  form.addEventListener('sps-restore-attachments',event=>{list.replaceChildren();for(const path of event.detail||[])if(typeof path==='string'&&path.startsWith('/files/')){let name=path.split('/').pop();try{name=decodeURIComponent(name);}catch{}attach({path,name});}update();});
  document.getElementById('news-library').onclick=async()=>{const result=await pickFile('file'); if(result)attach(result);};
  async function batchUpload(batch){
    if(!batch.length||form.hasAttribute('data-uploading'))return;
    const id=newsId();files.disabled=retry.disabled=true;
    try {
      await withMediaLock(form,async()=>{
        const result=await uploadQueue(batch,file=>upload(file,'file',token,id,owner()),saved=>{attach(saved);lastUploadId=id;},
          ({file,index,total})=>{status.textContent='Загрузка '+index+'/'+total+': '+file.name;});
        failedFiles=result.failed.map(item=>item.file);retry.hidden=!failedFiles.length;
        status.textContent='Прикреплено: '+result.done+(result.failed.length?' · '+result.failed.map(item=>item.file.name+' — '+item.message).join(' · '):'');
      });
    }catch(error){status.textContent=error.message||'Не удалось загрузить файлы.';}
    finally{files.value='';files.disabled=retry.disabled=false;}
  }
  files.onchange=()=>void batchUpload(Array.from(files.files||[]));
  retry.onclick=()=>void batchUpload(failedFiles.slice());
  drop.addEventListener('dragover',e=>{e.preventDefault();if(e.dataTransfer)e.dataTransfer.dropEffect='copy';});
  drop.addEventListener('drop',e=>{e.preventDefault();void batchUpload(Array.from(e.dataTransfer?.files||[]));});
  form.addEventListener('submit',e=>{if(form.hasAttribute('data-uploading')){e.preventDefault();status.textContent='Подождите окончания загрузки файлов.';}});
}

window.addEventListener('beforeunload',e=>{if(document.querySelector('[data-uploading]')){e.preventDefault();e.returnValue='';}});
