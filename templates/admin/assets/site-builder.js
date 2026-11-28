for (const root of document.querySelectorAll('[data-site-builder]')) {
  const tabs=[...root.querySelectorAll('[data-builder-tab]')];
  const panes=[...root.querySelectorAll('[data-builder-pane]')];
  function select(name) {
    for(const tab of tabs) tab.setAttribute('aria-current',tab.dataset.builderTab===name?'page':'false');
    for(const pane of panes) pane.hidden=pane.dataset.builderPane!==name;
  }
  for(const tab of tabs) tab.addEventListener('click',()=>select(tab.dataset.builderTab));
  select(tabs[0].dataset.builderTab);
  for(const mode of root.querySelectorAll('[data-builder-mode]')) {
    const host=mode.closest('fieldset').querySelector('[data-builder-host]');
    const language=mode.closest('fieldset').querySelector('[data-builder-host-language]');
    const slug=mode.closest('fieldset').querySelector('[data-builder-slug]');
    const output=mode.closest('fieldset').querySelector('[data-builder-address]');
    const sync=()=>{
      host.readOnly=mode.value==='path';language.hidden=host.readOnly;if(host.readOnly)host.value='';
      output.textContent=host.readOnly?root.dataset.builderPrimary+'/'+encodeURIComponent(slug.value):host.value.replace(/\/+$/,'')+'/';
    };
    mode.addEventListener('change',sync);host.addEventListener('input',sync);slug.addEventListener('input',sync);sync();
  }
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
