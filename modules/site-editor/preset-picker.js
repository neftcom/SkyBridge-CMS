// One accessible visual picker, shared by all image editors. The server
// provides the allowed groups; selecting an asset never uploads or encodes it.
export function validPresetItem(item) {
  return item && typeof item.label==='string' && typeof item.path==='string' &&
    /^\/(?:templates\/sps-expert\/assets\/images\/[a-z0-9_\/-]+\.(?:webp|png|jpg|svg)(?:\?preset=1)?|modules\/(?:experts\/avatar\.png|advantages\/default\.jpg|gratitude\/skr\.jpg)|files\/advantages\/icon[1-6]\.webp)$/i.test(item.path);
}
export function presetGroups(scope, catalog) {
  if (!catalog || typeof catalog !== 'object') return [];
  const keys=scope==='body'?['scientific','jobs','newstape','sections','home']:[scope];
  return keys.flatMap(key=>{
    const group=catalog[key];
    if (!group || !Array.isArray(group.items)) return [];
    const items=group.items.filter(validPresetItem);
    return items.length?[{id:key,label:group.label,items}]:[];
  });
}
// Search within the permitted collection, never outside its original scope.
export function presetMatches(groups,active,query='') {
  const words=query.trim().toLocaleLowerCase().split(/\s+/u).filter(Boolean);
  const pool=words.length||active==='all'?groups:groups.filter(group=>group.id===active);
  const seen=new Set(),result=[];
  for(const group of pool) for(const item of group.items) {
    if(seen.has(item.path))continue;
    const haystack=(item.label+' '+group.label).toLocaleLowerCase();
    if(words.every(word=>haystack.includes(word))){seen.add(item.path);result.push(item);}
  }
  return result;
}
export function presetCatalog() {
  try {return JSON.parse(document.getElementById('sps-preset-catalog')?.textContent||'{}');}
  catch {return {};}
}
export function hasPresets(scope) {return presetGroups(scope,presetCatalog()).length>0;}
export function presetPreview(path) {
  return path.startsWith('/files/')?'/vid/media-preview.php?path='+encodeURIComponent(path):path;
}
export function pickPreset(scope,{current='',items=null,title='Выбор предустановленного изображения'}={}) {
  const groups=items?[{id:'choices',label:'Иллюстрации',items:items.filter(validPresetItem)}]:presetGroups(scope,presetCatalog());
  if (!groups.length || !groups.some(group=>group.items.length)) return Promise.resolve(null);
  return new Promise(resolve=>{
    const opener=document.activeElement,dialog=document.createElement('dialog');
    if(typeof dialog.showModal!=='function') {resolve(null);return;}
    dialog.className='sps-preset-dialog';dialog.setAttribute('aria-label',title);
    const heading=document.createElement('h2');heading.textContent=title;
    const nav=document.createElement('nav');nav.className='sps-preset-tabs';nav.setAttribute('aria-label','Тематики изображений');
    const search=document.createElement('input');search.type='search';search.placeholder='Найти иллюстрацию';search.setAttribute('aria-label','Найти иллюстрацию');
    const grid=document.createElement('div');grid.className='sps-preset-grid';
    const empty=document.createElement('p');empty.textContent='Иллюстрации не найдены.';empty.hidden=true;
    const cancel=document.createElement('button');cancel.type='button';cancel.textContent='Отмена';
    let chosen=null,active=groups.find(group=>group.items.some(x=>x.path===current))?.id||(groups.length>1?'all':groups[0].id);
    function render() {
      grid.replaceChildren();
      for(const item of presetMatches(groups,active,search.value)) {
        const button=document.createElement('button');button.type='button';button.className='sps-preset-card';
        button.setAttribute('aria-pressed',String(item.path===current));
        const image=document.createElement('img');image.loading='lazy';image.decoding='async';image.alt='';
        const label=document.createElement('span');label.textContent=item.label;
        button.disabled=true;
        image.addEventListener('load',()=>{button.disabled=false;},{once:true});
        image.addEventListener('error',()=>{button.disabled=true;label.textContent=item.label+' — недоступно';},{once:true});
        image.src=presetPreview(item.path);
        button.append(image,label);button.onclick=()=>{chosen={path:item.path,name:item.label,preset:true};dialog.close();};
        grid.append(button);
      }
      empty.hidden=grid.childElementCount>0;
      for(const button of nav.querySelectorAll('button'))button.setAttribute('aria-pressed',String(button.dataset.group===(search.value.trim()&&groups.length>1?'all':active)));
    }
    const tabs=groups.length>1?[{id:'all',label:'Все'},...groups]:groups;
    for(const group of tabs) {
      const button=document.createElement('button');button.type='button';button.dataset.group=group.id;button.textContent=group.label;
      button.onclick=()=>{active=group.id;search.value='';render();};nav.append(button);
    }
    nav.hidden=groups.length<2;search.addEventListener('input',render);
    cancel.onclick=()=>dialog.close();
    dialog.addEventListener('close',()=>{dialog.remove();if(opener?.isConnected)opener.focus();resolve(chosen);},{once:true});
    dialog.append(heading,nav,search,grid,empty,cancel);document.body.append(dialog);render();dialog.showModal();
  });
}
