import {libraryPath} from '../file_manager/choose.js';
export async function uploadNews(file,kind,token,newsId,owner) {
  if(!newsId || !/^(?:[a-f0-9]{32}|[a-f0-9]{64})$/.test(owner||'')) throw Error('Укажите ID новости и откройте актуальную форму редактора.');
  const data=new FormData();
  data.append('kind',kind); data.append('csrf',token); data.append('news_id',newsId); data.append('news_owner',owner); data.append('file',file);
  const response=await fetch('/modules/newstape/upload-media.php',{method:'POST',body:data});
  const result=await response.json().catch(()=>null);
  if (!response.ok || !libraryPath(result?.path)) throw Error(result?.error ||
    (response.status===413?'Размер загрузки превышает предел сервера.':'Файл не загружен. Проверьте соединение и размер файла.'));
  return result;
}

export function editorMediaScope(form) {
  if(!form?.hasAttribute('data-sps-editor'))return '';
  const fields=form.elements;
  if(fields.namedItem('id_news'))return 'newstape';
  if(fields.namedItem('new_cfg_id_page'))return 'page';
  if(fields.namedItem('id_jobs'))return 'jobs';
  if(fields.namedItem('id_development'))return 'scientific';
  if(fields.namedItem('id_event'))return 'events';
  return '';
}
export async function uploadForEditor(form,file,kind='file') {
  const scope=editorMediaScope(form), token=form?.elements.namedItem('csrf')?.value;
  if(!scope||!token)throw Error('Откройте актуальную форму редактора.');
  if(scope==='newstape')return uploadNews(file,kind,token,form.elements.id_news.value.trim(),form.elements.news_owner.value);
  const data=new FormData();
  data.set('scope',scope);data.set('kind',kind);data.set('csrf',token);data.set('file',file);
  const response=await fetch('/modules/site-editor/upload.php',{method:'POST',body:data,credentials:'same-origin'});
  const result=await response.json().catch(()=>null);
  if(!response.ok||!libraryPath(result?.path))throw Error(result?.error||
    (response.status===413?'Размер файла превышает предел сервера. Для больших файлов используйте файловый менеджер.':'Не удалось загрузить файл.'));
  return result;
}
export async function withMediaLock(form,run) {
  if(!editorMediaScope(form)||form.hasAttribute('data-uploading'))throw Error('Дождитесь окончания текущей загрузки.');
  const id=form.elements.namedItem('id_news'),readonly=id?.readOnly;
  form.setAttribute('data-uploading','');if(id)id.readOnly=true;
  try{return await run();}
  finally{
    if(id)id.readOnly=readonly;
    form.removeAttribute('data-uploading');form.dispatchEvent(new Event('sps-draft-change'));
  }
}
// A failed file never prevents later files from completing. Retry gets only failed items.
export async function uploadQueue(files,send,receive,progress=()=>{}) {
  const batch=Array.from(files), failed=[];let done=0;
  for(const file of batch){
    progress({file,index:done+failed.length+1,total:batch.length});
    try{const result=await send(file);await receive(result,file);done++;}
    catch(error){failed.push({file,message:error?.message||'Не удалось загрузить файл.'});}
  }
  return {done,failed};
}
