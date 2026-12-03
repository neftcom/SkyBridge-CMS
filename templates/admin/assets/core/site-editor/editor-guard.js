// Shared, in-memory guard for page and publication forms. No editorial data is
// written to browser storage; hidden fields and dynamically inserted rows count.
(() => {
  function snapshot(form) {
    return JSON.stringify(Array.from(form.elements).filter(field=>field.name && field.name!=='draft_revision' &&
      ['INPUT','TEXTAREA','SELECT'].includes(field.tagName) && !['submit','button','reset','image'].includes(field.type)).map(field=>{
      let value=field.value;
      if (field.type==='checkbox' || field.type==='radio') value=[field.checked,value];
      else if (field.type==='file') value=Array.from(field.files||[],file=>[file.name,file.size,file.lastModified]);
      else if (field.multiple && field.tagName==='SELECT') value=Array.from(field.selectedOptions,option=>option.value);
      return [field.name,field.type,value];
    }));
  }
  function init() {
    const form=document.querySelector('form[data-sps-editor]') || document.querySelector('form[data-sps-catalog-editor]');
    if (!form) return;
    const initial=snapshot(form);
    let submitting=false;
    const save=()=>{const button=form.querySelector?.('[data-editor-save]');if(!form.closest?.('[hidden]')&&!submitting && !button?.disabled && !document.querySelector('dialog[open]')) form.requestSubmit(button||undefined);};
    // This is observed after field handlers (including media upload validation).
    window.addEventListener('submit',event=>{
      if(event.target!==form || event.defaultPrevented)return;
      if(submitting || form.hasAttribute('data-uploading')) {event.preventDefault();return;}
      submitting=true;
    });
    window.addEventListener('pageshow',()=>{submitting=false;});
    window.addEventListener('beforeunload',event=>{
      if (form.hasAttribute('data-uploading') || (!submitting && (form.getAttribute?.('data-theme-dirty')==='1'||snapshot(form)!==initial))) {event.preventDefault();event.returnValue='';}
    });
    form.addEventListener('sps-editor-save',save);
    document.addEventListener('keydown',event=>{
      if (form.closest?.('[hidden]')||!(event.ctrlKey||event.metaKey) || event.altKey || event.key.toLowerCase()!=='s') return;
      event.preventDefault();if(!event.repeat && !event.isComposing)save();
    });
  }
  if(document.readyState==='complete')init();else document.addEventListener('DOMContentLoaded',init,{once:true});
})();
