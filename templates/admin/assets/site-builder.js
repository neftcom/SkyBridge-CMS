for (const root of document.querySelectorAll('[data-site-builder]')) {
  const tabs=[...root.querySelectorAll('[data-builder-tab]')];
  const panes=[...root.querySelectorAll('[data-builder-pane]')];
  const form=root.closest('form');
  const section=form?.elements.namedItem('section_uid')?.value;
  const storageKey=section?'cms-structure-pane:'+section:null;
  const toolbar=form?.querySelector(':scope > .structure-actions');
  function select(name,remember=false) {
    if(toolbar)toolbar.hidden=name==='subforums'||name==='navigation';
    for(const tab of tabs) tab.setAttribute('aria-current',tab.dataset.builderTab===name?'page':'false');
    for(const pane of panes) pane.hidden=pane.dataset.builderPane!==name;
    if(remember&&storageKey)try{sessionStorage.setItem(storageKey,name);}catch{}
  }
  if(!tabs.length||!panes.length)continue;
  tabs[0].closest('nav').hidden=false;
  root.classList.add('builder-tabs-active');
  let initial=tabs[0].dataset.builderTab;
  if(storageKey)try{
    const saved=sessionStorage.getItem(storageKey);
    if(tabs.some(tab=>tab.dataset.builderTab===saved))initial=saved;
  }catch{}
  for(const tab of tabs) tab.addEventListener('click',()=>select(tab.dataset.builderTab,true));
  if(location.hash==='#navigation'&&tabs.some(tab=>tab.dataset.builderTab==='navigation'))initial='navigation';
  select(initial);
  const groups=new Map();
  for(const row of root.querySelectorAll('[data-builder-row]')) {
    const id=row.dataset.builderRow;
    if(!groups.has(id))groups.set(id,[]);
    groups.get(id).push(row);
  }
  for(const rows of groups.values()) {
    const row=rows.find(element=>element.querySelector('[data-builder-active]'));
    const field=row.querySelector('[data-builder-active]');
    const title=row.querySelector('[data-builder-title]');
    const peers=rows.filter(element=>element!==row);
    const sync=()=>{
      const inactive=row.dataset.builderExisting==='0'&&field.value==='0';
      for(const input of row.querySelectorAll('input:not([type=hidden]),select:not([data-builder-active])')) input.disabled=inactive;
      for(const peer of peers) {
        peer.hidden=inactive;
        for(const input of peer.querySelectorAll('input,select,textarea')) input.disabled=inactive;
      }
    };
    const rename=()=>{for(const element of rows) element.querySelector('[data-builder-name]').textContent=title.value;};
    field.addEventListener('change',sync);title.addEventListener('input',rename);sync();
  }
  let firstInvalid=false;
  form?.addEventListener('invalid',event=>{
    const pane=event.target.closest('[data-builder-pane]');
    if(!pane||firstInvalid)return;
    firstInvalid=true;select(pane.dataset.builderPane,true);
    for(let p=event.target.parentElement;p&&p!==pane;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true;
    setTimeout(()=>{firstInvalid=false;},0);
  },true);
}

// Adding opens an unsaved row. Only the separate submit writes the record.
for (const form of document.querySelectorAll('[data-structure-create]')) {
  const draft=form.querySelector('[data-structure-draft]');
  const save=form.querySelector('[data-structure-save]');
  const add=form.querySelector('[data-structure-add]');
  if(!draft||!save||!add)continue;
  const open=form.hasAttribute('data-structure-open');
  draft.hidden=!open;save.disabled=!open;add.hidden=false;
  add.setAttribute('aria-expanded',String(open));
  add.addEventListener('click',()=>{
    draft.hidden=false;save.disabled=false;
    add.setAttribute('aria-expanded','true');
    draft.querySelector('input:not([type=hidden])')?.focus();
  });
  form.addEventListener('submit',event=>{if(draft.hidden)event.preventDefault();});
}
