for (const root of document.querySelectorAll('[data-site-builder]')) {
  const tabs=[...root.querySelectorAll('[data-builder-tab]')];
  const panes=[...root.querySelectorAll('[data-builder-pane]')];
  function select(name) {
    for(const tab of tabs) tab.setAttribute('aria-current',tab.dataset.builderTab===name?'page':'false');
    for(const pane of panes) pane.hidden=pane.dataset.builderPane!==name;
  }
  for(const tab of tabs) tab.addEventListener('click',()=>select(tab.dataset.builderTab));
  select(tabs[0].dataset.builderTab);
  const source=root.querySelector('[data-builder-pane="sections"]');
  for(const field of source.querySelectorAll('[data-builder-active]')) {
    const row=field.closest('[data-builder-row]');
    const peers=[...root.querySelectorAll('[data-builder-row]')].filter(peer=>peer!==row&&peer.dataset.builderRow===row.dataset.builderRow);
    const title=row.querySelector('[data-builder-title]');
    const sync=()=>{
      const inactive=row.dataset.builderExisting==='0'&&field.value==='0';
      title.disabled=inactive;
      for(const peer of peers) {
        peer.hidden=inactive;
        for(const input of peer.querySelectorAll('input,select,textarea')) input.disabled=inactive;
      }
    };
    const rename=()=>{for(const peer of [row,...peers]) peer.querySelector('[data-builder-name]').textContent=title.value;};
    field.addEventListener('change',sync);title.addEventListener('input',rename);sync();
  }
  const form=root.closest('form');
  form?.addEventListener('invalid',event=>{
    const pane=event.target.closest('[data-builder-pane]');
    if(pane)select(pane.dataset.builderPane);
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
