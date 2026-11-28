(() => {
  const form=document.querySelector('form[name="form_name"]');
  if(!form)return;
  const nav=form.querySelector('.page-editor-tabs');
  const buttons=[...nav.querySelectorAll('[data-editor-view]')];
  const panels=[...form.querySelectorAll('[data-editor-panel]')];
  function show(id) {
    for(const panel of panels)panel.hidden=panel.dataset.editorPanel!==id;
    for(const button of buttons)button.setAttribute('aria-pressed',String(button.dataset.editorView===id));
  }
  nav.addEventListener('click',e=>{const b=e.target.closest('[data-editor-view]');if(b)show(b.dataset.editorView);});
  form.addEventListener('invalid',e=>{const panel=e.target.closest('[data-editor-panel]');if(panel)show(panel.dataset.editorPanel);},true);
  show('content');
})();
