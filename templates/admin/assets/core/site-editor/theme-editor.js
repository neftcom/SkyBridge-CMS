(() => {
  const form=document.querySelector('[data-theme-editor]');
  if(!form)return;
  const source=form.elements.source, initial=source.value;
  const history=form.elements.history_revision, restore=form.querySelector('[data-theme-restore]'), inspect=form.querySelector('[data-theme-inspect]');
  if(history&&restore) {
    const update=()=>{
      restore.disabled=restore.dataset.allowed!=='1'||source.readOnly||source.value!==initial||form.dataset.themeDirty==='1'||!history.value||history.selectedOptions[0].dataset.matchingBase!=='1';
      if(inspect)inspect.disabled=source.readOnly||!history.value;
    };
    history.addEventListener('change',update);source.addEventListener('input',update);update();
  }
  const search=document.querySelector('[data-theme-find-snippet]'), count=document.querySelector('[data-theme-snippet-count]');
  if(search&&count) {
    const snippets=[...document.querySelectorAll('.cms-theme-snippet')];
    const filter=()=>{const q=search.value.trim().toLocaleLowerCase();let visible=0;for(const row of snippets){row.hidden=!row.textContent.toLocaleLowerCase().includes(q);if(!row.hidden)visible++;}count.textContent=String(visible)+' / '+String(snippets.length);};
    search.addEventListener('input',filter);filter();
  }
  const query=form.querySelector('[data-theme-code-query]'), next=form.querySelector('[data-theme-code-next]'), position=form.querySelector('[data-theme-code-position]');
  if(query&&next&&position) {
    const locate=()=>{const before=source.value.slice(0,source.selectionStart);position.textContent=`${before.split('\n').length}:${before.length-before.lastIndexOf('\n')}`;};
    const find=()=>{const q=query.value;if(!q)return;let at=source.value.indexOf(q,source.selectionEnd);if(at<0)at=source.value.indexOf(q);if(at>=0){source.focus();source.setSelectionRange(at,at+q.length);locate();}else position.textContent='—';};
    next.addEventListener('click',find);query.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();find();}});
    for(const event of ['select','input','keyup','click'])source.addEventListener(event,locate);locate();
  }
  const comparison=document.querySelector('[data-theme-comparison]'), active=document.querySelector('[data-theme-active]'), diff=document.querySelector('[data-theme-diff]');
  if(comparison&&active&&diff) {
    // Exact common prefix/suffix of lines. This is a changed range, not an edit script.
    const refresh=()=>{
      if(!comparison.open)return;
      const a=active.textContent.split('\n'), b=source.value.split('\n');
      let first=0, endA=a.length, endB=b.length;
      while(first<endA&&first<endB&&a[first]===b[first])first++;
      while(endA>first&&endB>first&&a[endA-1]===b[endB-1]){endA--;endB--;}
      diff.textContent=first===endA&&first===endB?'=':`− ${endA-first} / + ${endB-first} @ ${first+1}`;
    };
    comparison.addEventListener('toggle',refresh);source.addEventListener('input',refresh);refresh();
  }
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
