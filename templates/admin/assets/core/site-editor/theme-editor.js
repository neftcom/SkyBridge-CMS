(() => {
  const form=document.querySelector('[data-theme-editor]');
  if(!form)return;
  const source=form.elements.source;
  document.querySelectorAll('[data-theme-insert]').forEach(button=>button.addEventListener('click',()=>{
    if(source.readOnly)return;
    source.setRangeText(button.dataset.themeInsert,source.selectionStart,source.selectionEnd,'end');
    source.focus();source.dispatchEvent(new Event('input',{bubbles:true}));
  }));
  form.querySelector('[data-theme-copy]').addEventListener('click',async()=>{
    try{await navigator.clipboard.writeText(source.value);}catch{source.focus();source.select();}
  });
  form.querySelector('[data-theme-download]').addEventListener('click',()=>{
    const link=document.createElement('a');const url=URL.createObjectURL(new Blob([source.value],{type:'text/plain;charset=utf-8'}));
    link.href=url;link.download=(new URL(location.href).searchParams.get('file')||'site/page.php').split('/').pop()+'.txt';
    link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
  });
})();
