// Only explicitly declared panes/lists participate; native form submission stays unchanged.
for (const root of document.querySelectorAll('[data-admin-workspace]')) {
  const panes=[...root.children].filter(e=>e.hasAttribute('data-admin-pane'));
  if(panes.length<2)continue;
  const nav=document.createElement('nav');nav.className='panel-tabs workspace-tabs';
  nav.setAttribute('aria-label',root.dataset.adminLabel);
  const key='cms-workspace:'+location.pathname+':'+root.dataset.adminWorkspace;
  const buttons=panes.map((pane,i)=>{
    const b=document.createElement('button');b.type='button';b.textContent=pane.dataset.label;
    pane.id||='workspace-'+root.dataset.adminWorkspace+'-'+i;b.setAttribute('aria-controls',pane.id);
    b.addEventListener('click',()=>show(i));nav.append(b);return b;
  });
  function show(i,remember=true){
    panes.forEach((p,j)=>{p.hidden=i!==j;buttons[j].setAttribute('aria-current',i===j?'page':'false');});
    if(remember)try{sessionStorage.setItem(key,panes[i].dataset.adminPane);}catch{}
  }
  let selected=root.dataset.adminInitial;
  if(!selected)try{selected=sessionStorage.getItem(key);}catch{}
  const index=panes.findIndex(p=>p.dataset.adminPane===selected);
  root.classList.add('workspace-active');root.before(nav);show(index<0?0:index,false);
  // Invalid controls on another pane must be revealed, not skipped.
  const form=root.closest('form')||root;
  let firstInvalid=false;
  form.addEventListener('invalid',e=>{
    const i=panes.findIndex(p=>p.contains(e.target));
    if(i<0||firstInvalid)return;
    firstInvalid=true;show(i);for(let p=e.target.parentElement;p&&p!==root;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true;
    setTimeout(()=>{firstInvalid=false;},0);
  },true);
}
for(const list of document.querySelectorAll('[data-admin-list]')){
  const items=[...list.children];if(items.length<2)continue;
  const nav=document.createElement('nav');nav.className='workspace-pager core-inline';
  const button=(label,text)=>{const b=document.createElement('button');b.type='button';b.textContent=text;b.title=label;b.setAttribute('aria-label',label);return b;};
  const prev=button(list.dataset.previous,'‹'),next=button(list.dataset.next,'›'),count=document.createElement('output');count.setAttribute('aria-live','polite');
  nav.append(prev,count,next);list.after(nav);
  const perPage=Number(list.dataset.adminList)||8;let current=0;
  function render(){const pages=Math.ceil(items.length/perPage);current=Math.min(Math.max(0,current),pages-1);items.forEach((e,i)=>e.hidden=Math.floor(i/perPage)!==current);count.textContent=(current+1)+' / '+pages;prev.disabled=current===0;next.disabled=current===pages-1;nav.hidden=pages<=1;}
  prev.addEventListener('click',()=>{current--;render();});next.addEventListener('click',()=>{current++;render();});
  list.addEventListener('invalid',e=>{const i=items.findIndex(x=>x.contains(e.target));if(i>=0){current=Math.floor(i/perPage);render();if(items[i].tagName==='DETAILS')items[i].open=true;}},true);render();
}

// Keep the selected route and unsaved controls in place when folding the navigation.
for (const panelDrawer of document.querySelectorAll('[data-panel-drawer]')) {
  const wide = matchMedia('(min-width: 700px)');
  const storageKey = () => 'skybridge.admin.navigation.' + (wide.matches ? 'wide' : 'narrow');
  const restore = () => {
    let saved = null;
    try { saved = localStorage.getItem(storageKey()); } catch {}
    panelDrawer.open = saved === null ? wide.matches : saved === 'open';
  };
  restore();
  wide.addEventListener('change', restore);
  panelDrawer.addEventListener('toggle', () => {
    try { localStorage.setItem(storageKey(), panelDrawer.open ? 'open' : 'closed'); } catch {}
  });
}
