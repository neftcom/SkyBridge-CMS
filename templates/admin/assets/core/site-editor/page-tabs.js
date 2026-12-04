const editorTextpage_tabs=(()=>{const values=JSON.parse(globalThis.document?.documentElement?.dataset?.editorLocale||'{}');return key=>values[key]??key;})();
(() => {
  const mode = document.getElementById('page-view');
  const tabs = document.getElementById('page-tabs-editor');
  const plain = document.getElementById('plain-page-body');
  const rows = tabs.querySelector('[data-tab-rows]');
  const body = plain.querySelector('textarea');
  const rowEditor = row => row.querySelector('textarea');
  function add(title = '', html = '') {
    const row = tabs.querySelector('template').content.firstElementChild.cloneNode(true);
    row.querySelector('[name="tab_title[]"]').value = title;
    rowEditor(row).value = html;
    rows.append(row);
    document.dispatchEvent(new CustomEvent('sps-init-editors', {detail: row}));
    return row;
  }
  // Display mode is independent of the two authored content projections.
  // Initialize the first tab on an explicit first switch only.
  function switchView(userChange=false) {
    const useTabs = mode.value === 'tabs';
    if (useTabs && userChange && !rows.children.length) add(editorTextpage_tabs("overview"), body.value);
    tabs.hidden = !useTabs;
    plain.hidden = useTabs;
  }
  tabs.querySelector('[data-merge-tabs]').addEventListener('click',()=>{
    if(!rows.children.length||!confirm(editorTextpage_tabs("tabs_merge_confirm")))return;
    const box=document.createElement('div');
    for(const row of rows.children){
      const h=document.createElement('h2');
      h.textContent=row.querySelector('[name="tab_title[]"]').value;
      if(rows.children.length>1)box.append(h);
      const content=document.createElement('template');
      content.innerHTML=rowEditor(row).value;
      box.append(content.content);
    }
    body.value=box.innerHTML;
    body.dispatchEvent(new Event('sps-reload-editor'));
    body.dispatchEvent(new Event('article-input'));
    mode.value='simple';switchView();
  });
  tabs.querySelector('[data-add]').onclick = () => add().querySelector('[name="tab_title[]"]').focus();
  rows.addEventListener('click', event => {
    const button = event.target.closest('button');
    if (!button) return;
    const row = button.closest('[data-tab-row]');
    if (button.hasAttribute('data-remove') && row && confirm(editorTextpage_tabs("tab_delete_confirm"))) row.remove();
    if (!button.dataset.move || !row) return;
    const prev = row.previousElementSibling, next = row.nextElementSibling;
    if (button.dataset.move === '-1' && prev) rows.insertBefore(row,prev);
    if (button.dataset.move === '1' && next) rows.insertBefore(next,row);
    // Reparenting iframes discards their documents in some browsers.
    for (const field of rows.querySelectorAll('textarea')) field.dispatchEvent(new Event('sps-reload-editor'));
  });
  mode.form.addEventListener('sps-restore-tabs',event=>{
    const data=event.detail,titles=data['tab_title[]']||[];
    rows.replaceChildren();
    for(let i=0;i<titles.length;i++){
      const row=tabs.querySelector('template').content.firstElementChild.cloneNode(true);
      for(const name of ['tab_title[]','tab_id[]','tab_html[]','tab_blocks[]','tab_appearance[]','tab_uid[]']){
        row.querySelector('[name="'+name+'"]').value=data[name][i];
      }
      rows.append(row);
      document.dispatchEvent(new CustomEvent('sps-init-editors',{detail:row}));
    }
    switchView();
  });
  // Hidden tabs remain successful form controls; mode never erases them.
  mode.onchange = () => switchView(true);
  switchView(false);
})();
