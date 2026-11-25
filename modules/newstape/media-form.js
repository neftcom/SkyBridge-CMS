import {editPhoto,pickFile,upload} from './media.js';
const root=document.getElementById('news-media');
if (root) {
  const form=root.closest('form'), token=root.dataset.token, preview=document.getElementById('news-preview');
  const cover=form.elements.link_prev, status=document.getElementById('news-media-status');
  const theme=root.querySelector('[data-cover-theme]'), themeValues=new Set([...theme.options].map(o=>o.value));
  const files=document.getElementById('news-files'), list=document.getElementById('news-attachments');
  const newsId=()=>form.elements.id_news.value.trim();
  const owner=()=>form.elements.news_owner.value;
  let busy=false;
  const idField=form.elements.id_news;
  let lastUploadId='';
  const setBusy=value=>{busy=value;idField.readOnly=value;form.toggleAttribute('data-uploading',value);};
  const noteId=()=>{if(lastUploadId && newsId()!==lastUploadId)status.textContent='Адрес новости изменен. Имена ранее загруженных файлов сохранятся.';};
  idField.addEventListener('change',noteId);
  const previewUrl=path=>path.startsWith('/files/')?'/vid/media-preview.php?path='+encodeURIComponent(path):path;
  const update=()=>{
    const raw=cover.value.trim();theme.value=themeValues.has(raw)?raw:'';
    let image='/templates/sps-expert/assets/images/quarry.webp';
    if(raw.startsWith('/files/')) image=previewUrl(raw);
    else if(raw && themeValues.has(raw)) image=raw;
    else if(/^https?:\/\//i.test(raw)){try{const u=new URL(raw);if(!u.username&&!u.password)image=u.href;}catch(_){}}
    preview.hidden=false;preview.src=image;
  };
  update();
  cover.addEventListener('input',update);
  document.getElementById('news-photo').onclick=async()=>{
    if(busy)return;
    const id=newsId();setBusy(true);
    try {const result=await editPhoto({current:cover.value,cover:true,token,newsId:id,owner:owner()});
      if(result) {lastUploadId=id;cover.value=result.path;update();status.textContent='Обложка готова · '+result.summary;form.dispatchEvent(new Event('sps-draft-change'));}
    } finally {setBusy(false);}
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
  files.onchange=async()=>{
    const batch=[...files.files]; if(!batch.length) return;
    if(busy)return;
    const id=newsId();setBusy(true);files.disabled=true; const errors=[];
    try {
      for(const file of batch) {
        status.textContent='Загружается '+file.name+'…';
        try {attach(await upload(file,'file',token,id,owner()));lastUploadId=id;} catch(error) {errors.push(file.name+' — '+error.message);}
      }
      status.textContent=errors.length?errors.join(' · '):'Файлы прикреплены.';
    } finally {setBusy(false); files.value=''; files.disabled=false;form.dispatchEvent(new Event('sps-draft-change'));}
  };
  form.addEventListener('submit',e=>{if(busy||form.hasAttribute('data-uploading')){e.preventDefault();status.textContent='Подождите окончания загрузки файлов.';}});
}

window.addEventListener('beforeunload',e=>{if(document.querySelector('[data-uploading]')){e.preventDefault();e.returnValue='';}});
