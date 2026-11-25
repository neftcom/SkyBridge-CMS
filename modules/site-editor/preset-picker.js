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
    let chosen=null,active=groups.find(group=>group.items.some(x=>x.path===current))||groups[0];
    function render() {
      grid.replaceChildren();
      const query=search.value.trim().toLocaleLowerCase();
      for(const item of active.items) {
        if(!item.label.toLocaleLowerCase().includes(query)) continue;
        const button=document.createElement('button');button.type='button';button.className='sps-preset-card';
        button.setAttribute('aria-pressed',String(item.path===current));
        const image=document.createElement('img');image.loading='lazy';image.decoding='async';image.alt='';
        const label=document.createElement('span');label.textContent=item.label;
        image.addEventListener('error',()=>{button.disabled=true;label.textContent=item.label+' — недоступно';});
        image.src=presetPreview(item.path);
        button.append(image,label);button.onclick=()=>{chosen={path:item.path,name:item.label,preset:true};dialog.close();};
        grid.append(button);
      }
      empty.hidden=grid.childElementCount>0;
      for(const button of nav.querySelectorAll('button'))button.setAttribute('aria-pressed',String(button.dataset.group===active.id));
    }
    for(const group of groups) {
      const button=document.createElement('button');button.type='button';button.dataset.group=group.id;button.textContent=group.label;
      button.onclick=()=>{active=group;search.value='';render();};nav.append(button);
    }
    nav.hidden=groups.length<2;search.addEventListener('input',render);
    cancel.onclick=()=>dialog.close();
    dialog.addEventListener('close',()=>{dialog.remove();if(opener?.isConnected)opener.focus();resolve(chosen);},{once:true});
    dialog.append(heading,nav,search,grid,empty,cancel);document.body.append(dialog);render();dialog.showModal();
  });
}
