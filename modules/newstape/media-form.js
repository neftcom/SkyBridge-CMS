import {editPhoto,pickFile,upload} from './media.js';
const root=document.getElementById('news-media');
if (root) {
  const form=root.closest('form'), token=root.dataset.token, preview=document.getElementById('news-preview');
  const cover=form.elements.link_prev, status=document.getElementById('news-media-status');
  const files=document.getElementById('news-files'), list=document.getElementById('news-attachments');
  const newsId=()=>form.elements.id_news.value.trim();
  let busy=false;
  const previewUrl=path=>path.startsWith('/files/')?'/vid/media-preview.php?path='+encodeURIComponent(path):path;
  const update=()=>{preview.hidden=!cover.value; if(cover.value) preview.src=previewUrl(cover.value); else preview.removeAttribute('src');};
  update();
  cover.addEventListener('input',update);
  document.getElementById('news-photo').onclick=async()=>{
    const result=await editPhoto({current:cover.value,cover:true,token,newsId:newsId()});
    if(result) {cover.value=result.path; update();status.textContent='Обложка готова · '+result.summary;}
  };
  document.getElementById('news-default').onclick=()=>{cover.value='/modules/newstape/default.jpg';update();};
  function attach(result) {
    if([...list.querySelectorAll('input')].some(input=>input.value===result.path)) return;
    const li=document.createElement('li'), input=document.createElement('input'), link=document.createElement('a'), remove=document.createElement('button');
    input.type='hidden'; input.name='news_attachments[]'; input.value=result.path;
    link.href=previewUrl(result.path); link.target='_blank'; link.rel='noopener'; link.textContent=result.name;
    remove.type='button'; remove.textContent='Убрать из новости';
    li.append(input,link,' ',remove); list.append(li);
  }
  list.onclick=e=>{if(e.target.matches('button'))e.target.closest('li').remove();};
  document.getElementById('news-library').onclick=async()=>{const result=await pickFile('file'); if(result)attach(result);};
  files.onchange=async()=>{
    const batch=[...files.files]; if(!batch.length) return;
    busy=true; files.disabled=true; const errors=[];
    try {
      for(const file of batch) {
        status.textContent='Загружается '+file.name+'…';
        try {attach(await upload(file,'file',token,newsId()));} catch(error) {errors.push(file.name+' — '+error.message);}
      }
      status.textContent=errors.length?errors.join(' · '):'Файлы прикреплены.';
    } finally {busy=false; files.value=''; files.disabled=false;}
  };
  form.addEventListener('submit',e=>{if(busy){e.preventDefault();status.textContent='Подождите окончания загрузки файлов.';}});
}
