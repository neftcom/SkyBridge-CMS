const editorTextpage_tabs=(()=>{const values=JSON.parse(globalThis.document?.documentElement?.dataset?.editorLocale||'{}');return key=>values[key]??key;})();
(() => {
  const mode = document.getElementById('page-view');
  const tabs = document.getElementById('page-tabs-editor');
  const plain = document.getElementById('plain-page-body');
  const rows = tabs.querySelector('[data-tab-rows]');
  const body = plain.querySelector('textarea');
  const rowEditor = row => row.querySelector('textarea');
  let merged = body.value;
  function add(title = '', html = '') {
    const row = tabs.querySelector('template').content.firstElementChild.cloneNode(true);
    row.querySelector('[name="tab_title[]"]').value = title;
    rowEditor(row).value = html;
    rows.append(row);
    document.dispatchEvent(new CustomEvent('sps-init-editors', {detail: row}));
    return row;
  }
  function switchView(userChange,restoring=false) {
    const useTabs = mode.value === 'tabs';
    if (useTabs && userChange && body.value !== merged && rows.children.length) {
      if (!confirm(editorTextpage_tabs("tabs_replace_confirm"))) {mode.value='simple';return;}
      rows.replaceChildren();
    }
    if (useTabs && !rows.children.length && !restoring) add(editorTextpage_tabs("overview"), body.value);
    if (!useTabs && userChange && rows.children.length) {
      if (!confirm(editorTextpage_tabs("tabs_merge_confirm"))) {mode.value='tabs';return;}
      const box = document.createElement('div');
      for (const row of rows.children) {
        const name = row.querySelector('[name="tab_title[]"]').value;
        const h = document.createElement('h2');
        h.textContent = name;
        if (rows.children.length > 1) box.append(h);
        const content = document.createElement('template');
        content.innerHTML = rowEditor(row).value;
        box.append(content.content);
      }
      body.value = box.innerHTML;
      body.dispatchEvent(new Event('sps-reload-editor'));
      body.dispatchEvent(new Event('article-input'));
      merged = body.value;
    }
    tabs.hidden = !useTabs;
    plain.hidden = useTabs;
    const blocks=document.getElementById('plain-page-blocks');
    if(blocks)blocks.hidden=useTabs;
  }
  tabs.querySelector('[data-add]').onclick = () => add().querySelector('input').focus();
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
    // A draft created before tab UIDs were introduced can match unchanged slugs.
    const oldUids=new Map(Array.from(rows.children,row=>[row.querySelector('[name="tab_id[]"]').value,row.querySelector('[name="tab_uid[]"]').value]));
    rows.replaceChildren();
    for(let i=0;i<titles.length;i++){
      const row=tabs.querySelector('template').content.firstElementChild.cloneNode(true);
      for(const name of ['tab_title[]','tab_id[]','tab_html[]','tab_blocks[]','tab_appearance[]','tab_uid[]']){
        row.querySelector('[name="'+name+'"]').value=name==='tab_uid[]'&&!data[name]?(oldUids.get(data['tab_id[]'][i])||''):(data[name]?.[i] ?? '');
      }
      rows.append(row);
      document.dispatchEvent(new CustomEvent('sps-init-editors',{detail:row}));
    }
    merged=body.value;switchView(false,true);
  });
  // A submit may still be canceled by the draft guard or upload validation.
  // Omit stale tab data from the outgoing payload, not from the editor DOM.
  // Draft capture uses the same successful form controls and projection.
  mode.form.addEventListener('formdata', event => {
    if (mode.value === 'simple' && merged !== body.value) {
      for (const name of ['tab_title[]','tab_id[]','tab_html[]','tab_blocks[]','tab_appearance[]','tab_uid[]'])
        event.formData.delete(name);
    }
  });
  mode.onchange = () => switchView(true);
  switchView(false);
})();
