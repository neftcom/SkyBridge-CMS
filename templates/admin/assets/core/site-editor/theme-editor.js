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
  // Syntax decoration is deliberately lexical, never an evaluator. The textarea
  // is the only editable/submitted source; all highlighted tokens are text nodes.
  const code=form.querySelector('[data-theme-code]'), colors=form.querySelector('[data-theme-colors]'), highlight=form.querySelector('[data-theme-highlight]');
  // Store display preferences only, for the current browser tab. Never store
  // source text, selection, draft identity, credentials or snippet content.
  const preference=(key,value)=>{
    try{
      const name='sps.theme.editor.'+key;
      if(value===undefined)return sessionStorage.getItem(name);
      sessionStorage.setItem(name,value);
    }catch{}
    return null;
  };
  document.querySelectorAll('[data-theme-panel]').forEach(panel=>{
    const key='panel.'+panel.dataset.themePanel;
    const saved=preference(key);
    if(saved==='0'||saved==='1')panel.open=saved==='1';
    panel.addEventListener('toggle',()=>preference(key,panel.open?'1':'0'));
  });
  const wrap=form.querySelector('[data-theme-wrap]');
  if(code&&wrap){
    const applyWrap=()=>{
      source.wrap=wrap.checked?'soft':'off';
      code.classList.toggle('cms-theme-nowrap',!wrap.checked);
      if(wrap.checked)source.scrollLeft=0;
      source.dispatchEvent(new Event('scroll'));
    };
    const saved=preference('wrap');
    if(saved==='0'||saved==='1')wrap.checked=saved==='1';
    wrap.addEventListener('change',()=>{applyWrap();preference('wrap',wrap.checked?'1':'0');});
    applyWrap();
  }
  if(code&&colors&&highlight) {
    const rules={
      php:/\/\*[\s\S]*?\*\/|<!--[\s\S]*?-->|\/\/[^\n]*|"(?:\\[\s\S]|[^"\\])*"|'(?:\\[\s\S]|[^'\\])*'|<\?(?:php|=)?|\?>|<\/?[A-Za-z][A-Za-z0-9:-]*|\$[A-Za-z_][A-Za-z0-9_]*|\b(?:if|else|elseif|endif|foreach|endforeach|function|return|require_once|require|include|echo|match|true|false|null|throw|try|catch|finally|static|new|class|as|isset|empty)\b|\b\d+(?:\.\d+)?\b/g,
      js:/\/\*[\s\S]*?\*\/|\/\/[^\n]*|"(?:\\[\s\S]|[^"\\])*"|'(?:\\[\s\S]|[^'\\])*'|\b(?:const|let|var|function|return|if|else|for|while|class|new|async|await|try|catch|throw|import|export|true|false|null|undefined)\b|\b\d+(?:\.\d+)?\b/g,
      css:/\/\*[\s\S]*?\*\/|"(?:\\[\s\S]|[^"\\])*"|'(?:\\[\s\S]|[^'\\])*'|#[a-fA-F0-9]{3,8}\b|@[\w-]+|[\w-]+(?=\s*:)|\b\d+(?:\.\d+)?(?:px|rem|em|%|vh|vw)?/g,
      json:/"(?:\\[\s\S]|[^"\\])*"|\b(?:true|false|null)\b|-?\b\d+(?:\.\d+)?\b/g
    };
    const sync=()=>{colors.scrollTop=source.scrollTop;colors.scrollLeft=source.scrollLeft;};
    const resize=()=>{colors.style.width=source.clientWidth+'px';colors.style.height=source.clientHeight+'px';sync();};
    let frame=0;
    const paint=()=>{
      frame=0;const pattern=rules[code.dataset.language];
      const enabled=highlight.checked&&Boolean(pattern);code.classList.toggle('cms-theme-colored',enabled);
      colors.replaceChildren();if(!enabled)return;
      const fragment=document.createDocumentFragment(), value=source.value;let at=0;
      for(const token of value.matchAll(pattern)){
        const part=token[0];fragment.append(document.createTextNode(value.slice(at,token.index)));
        const span=document.createElement('span');
        span.className='cms-token-'+(/^(?:\/[/*]|<!--)/.test(part)?'comment':/^["']/.test(part)?'string':/^[<$?]/.test(part)?'symbol':/^(?:\d|-?\d|#[0-9a-f])/i.test(part)?'number':'keyword');
        span.textContent=part;fragment.append(span);at=token.index+part.length;
      }
      fragment.append(document.createTextNode(value.slice(at)+'\n'));colors.append(fragment);resize();
    };
    const refresh=()=>{if(!frame)frame=requestAnimationFrame(paint);};
    source.addEventListener('input',refresh);source.addEventListener('scroll',sync);highlight.addEventListener('change',refresh);wrap?.addEventListener('change',resize);
    if(typeof ResizeObserver==='function')new ResizeObserver(resize).observe(source);
    if(!rules[code.dataset.language]){highlight.checked=false;highlight.disabled=true;}paint();
  }
  // Completion is sourced from the same authorized/contextual snippet list as
  // the sidebar. A partial opening tag is replaced rather than duplicated.
  const complete=form.querySelector('[data-theme-complete]'), panel=form.querySelector('[data-theme-completions]'),
    choices=form.querySelector('[data-theme-completion-list]'), apply=form.querySelector('[data-theme-completion-apply]'),
    completionStatus=form.querySelector('[data-theme-completion-status]');
  if(complete&&panel&&choices&&apply&&completionStatus){
    let snapshot=null;
    const hide=()=>{panel.hidden=true;snapshot=null;};
    const show=()=>{
      if(source.readOnly)return;
      const start=source.selectionStart,end=source.selectionEnd,before=source.value.slice(0,start);
      const tag=start===end?before.match(/<\?(?:=|php)?[^<>\r\n]*$/):null;
      const prefix=tag?tag[0]:'',from=tag?start-prefix.length:start;
      const available=[...document.querySelectorAll('[data-theme-snippet-copy][data-completion="1"]')].map(button=>({
        text:button.dataset.themeSnippetCopy,label:button.closest('.cms-theme-snippet')?.querySelector('strong')?.textContent||button.dataset.themeSnippetCopy
      })).filter(item=>!prefix||item.text.startsWith(prefix));
      choices.replaceChildren();
      for(const item of available){const option=document.createElement('option');option.value=item.text;option.textContent=item.label+' · '+item.text;choices.append(option);}
      if(available.length)choices.selectedIndex=0;
      snapshot={value:source.value,start,end,from};panel.hidden=false;apply.disabled=!available.length;completionStatus.textContent=available.length?'':completionStatus.dataset.empty;
      if(available.length)choices.focus();
    };
    const insert=()=>{
      if(!snapshot||source.readOnly||source.value!==snapshot.value||source.selectionStart!==snapshot.start||source.selectionEnd!==snapshot.end||!choices.value){hide();return;}
      source.setRangeText(choices.value,snapshot.from,snapshot.end,'end');hide();source.focus();source.dispatchEvent(new Event('input',{bubbles:true}));
    };
    complete.addEventListener('click',show);apply.addEventListener('click',insert);
    choices.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();insert();}else if(e.key==='Escape'){hide();source.focus();}});
    source.addEventListener('keydown',e=>{if((e.ctrlKey||e.metaKey)&&e.code==='Space'){e.preventDefault();show();}else if(e.key==='Escape')hide();});
    source.addEventListener('input',hide);
  }
  // Parse only in an inert template. Copy a narrow tag allowlist into a new
  // tree, without URLs, form controls, attributes, CSS or active elements.
  const preview=document.querySelector('[data-theme-preview]');
  if(preview){
    const input=document.createElement('template'),output=document.createElement('template');
    input.innerHTML=preview.querySelector('textarea').value;
    const allowed=new Set('article aside blockquote br caption code dd div dl dt em figcaption figure footer h1 h2 h3 h4 h5 h6 header hr li main nav ol p pre section small span strong table tbody td th thead tr ul'.split(' '));
    const discard=new Set('script style iframe frame object embed template svg math form input button select textarea link meta base img video audio source picture canvas'.split(' '));
    const walk=(src,dst)=>{for(const child of src.childNodes){
      if(child.nodeType===3){dst.append(document.createTextNode(child.data));continue;}
      if(child.nodeType!==1||child.namespaceURI!=='http://www.w3.org/1999/xhtml'||discard.has(child.localName))continue;
      if(allowed.has(child.localName)){const node=document.createElement(child.localName);walk(child,node);dst.append(node);}
      else walk(child,dst);
    }};
    walk(input.content,output.content);
    preview.querySelector('iframe').srcdoc='<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; base-uri \'none\'; form-action \'none\'"><style>body{font:16px system-ui;margin:1rem;color:#222;background:#fff}table{border-collapse:collapse}td,th{border:1px solid #bbb;padding:.4em}article,section{margin:.5em 0;padding:.5em;border:1px solid #ddd}pre{white-space:pre-wrap}</style>'+output.innerHTML;
  }
  const discard=form.querySelector('[data-theme-discard]');
  if(discard)form.addEventListener('submit',e=>{
    if(e.submitter!==discard)return;
    const dirty=source.value!==initial||form.dataset.themeDirty==='1';
    const confirmation=form.elements.confirm_discard;
    if(confirmation)confirmation.value='0';
    if(dirty){if(!window.confirm(discard.dataset.themeDiscard)){e.preventDefault();return;}if(confirmation)confirmation.value='1';}
  });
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
  // The sidebar is a reference catalog, not an editing operation. Copy
  // exactly the displayed snippet; never modify the draft or its selection.
  const copyStatus=document.querySelector('[data-theme-copy-status]');
  document.querySelectorAll('[data-theme-snippet-copy]').forEach(button=>button.addEventListener('click',async()=>{
    const snippet=button.dataset.themeSnippetCopy;
    try {
      await navigator.clipboard.writeText(snippet);
      if(copyStatus)copyStatus.textContent=copyStatus.dataset.copied;
    } catch {
      const code=button.closest('.cms-theme-snippet')?.querySelector('code');
      if(code) {
        const range=document.createRange();range.selectNodeContents(code);
        const selected=window.getSelection();
        if(selected){selected.removeAllRanges();selected.addRange(range);}
      }
      if(copyStatus)copyStatus.textContent=copyStatus.dataset.manual;
    }
  }));
  form.querySelector('[data-theme-copy]').addEventListener('click',async()=>{
    try{await navigator.clipboard.writeText(source.value);}catch{source.focus();source.select();}
  });
  const download=(value,name)=>{
    const link=document.createElement('a');const url=URL.createObjectURL(new Blob([value],{type:'text/plain;charset=utf-8'}));
    link.href=url;link.download=name;link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
  };
  document.querySelector('[data-theme-review-download]')?.addEventListener('click',()=>download(document.querySelector('[data-theme-review]').value,'theme-review.json'));
  form.querySelector('[data-theme-download]').addEventListener('click',()=>{
    download(source.value,(new URL(location.href).searchParams.get('file')||'site/page.php').split('/').pop()+'.txt');
  });
})();
