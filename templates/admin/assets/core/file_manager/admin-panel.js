(()=>{
const fmText = (()=>{const values=JSON.parse(globalThis.document?.documentElement?.dataset?.fmLocale||'{}');return key=>values[key]??key;})();
(() => {
  const root=document.querySelector('.sps-media-panel');
  if(!root)return;
  const select=root.querySelector('[data-media-select-all]');
  select?.addEventListener('change',()=>{for(const field of root.querySelectorAll('input[form="media-batch"][name="obj[]"]'))field.checked=select.checked;});
  root.querySelector('#media-batch')?.addEventListener('submit',event=>{
    if(!root.querySelector('input[form="media-batch"][name="obj[]"]:checked')){
      event.preventDefault();alert(fmText('select_items'));return;
    }
    if(event.submitter?.hasAttribute('data-confirm-trash')&&!confirm(fmText('trash_confirm')))event.preventDefault();
  });
  root.addEventListener('click',async event=>{
    const button=event.target.closest('[data-copy-media]');if(!button)return;
    const status=root.querySelector('[data-media-copy-status]'),fallback=root.querySelector('[data-media-copy-fallback]');
    const path=button.dataset.copyMedia;
    try{await navigator.clipboard.writeText(path);status.textContent=fmText('copied');fallback.hidden=true;}
    catch{fallback.value=path;fallback.hidden=false;fallback.select();status.textContent=fmText('copy_manual');}
  });
})();

})();
