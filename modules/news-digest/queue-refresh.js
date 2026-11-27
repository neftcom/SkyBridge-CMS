// Fresh HTML is rendered by the same authenticated queue controller.
export function digestQueueUrl(filter) {
  if (!['pending','ready','published','dismissed','excluded'].includes(filter)) throw Error('Неизвестная очередь.');
  return '/vid/module.php?module=news-digest&filter='+filter;
}
export async function digestLoadQueue(preferred,load) {
  let view=await load(preferred);
  if (view.filter!==preferred || !Number.isSafeInteger(view.count) || view.count<0) throw Error('Некорректный ответ очереди.');
  if(preferred==='ready' && view.count===0) {
    view=await load('pending');
    if(view.filter!=='pending'||!Number.isSafeInteger(view.count)||view.count<0) throw Error('Некорректный ответ очереди.');
  }
  return view;
}
export async function digestRefreshQueue(box,preferred,canReplace=()=>true) {
  const view=await digestLoadQueue(preferred,async filter=>{
    const url=digestQueueUrl(filter);
    const response=await fetch(url,{method:'GET',credentials:'same-origin',cache:'no-store'});
    if(!response.ok)throw Error('Список материалов недоступен.');
    const doc=new DOMParser().parseFromString(await response.text(),'text/html');
    const results=doc.querySelector('#digest-results'),description=doc.querySelector('#digest-description'),context=doc.querySelector('.panel-context');
    if(!results||!description||!context)throw Error('Не удалось получить актуальную очередь. Возможно, требуется повторный вход.');
    return {filter:results.dataset.filter,count:Number(results.dataset.count),results,description,context,url};
  });
  // A user may be editing a moderation note while a scan is running.
  if(!canReplace())return {updated:false,filter:view.filter,count:view.count};
  const current=box.querySelector('#digest-results'),description=box.querySelector('#digest-description'),context=document.querySelector('.panel-context');
  if(!current||!description||!context)throw Error('Очередь недоступна.');
  current.replaceWith(document.importNode(view.results,true));
  description.replaceWith(document.importNode(view.description,true));
  context.replaceWith(document.importNode(view.context,true));
  const manual=box.querySelector('.digest-manual form');
  if(manual)manual.action=view.url;
  history.replaceState(history.state,'',view.url);
  return {updated:true,filter:view.filter,count:view.count};
}
