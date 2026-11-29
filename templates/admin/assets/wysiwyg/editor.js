(() => {
  const messages=JSON.parse(globalThis.document?.documentElement?.dataset?.editorLocale||'{}');
  const editorText=key=>messages[key]??key;
  function clipboardFragment(doc, data) {
    const out = doc.createDocumentFragment();
    const template = doc.createElement('template');
    template.innerHTML = data.getData('text/html');
    const blocks = 'p,div,h1,h2,h3,h4,h5,h6,ol,ul,li,blockquote,table';
    function copy(input, target) {
      if (input.nodeType === 3) { target.append(doc.createTextNode(input.data)); return; }
      if (input.nodeType !== 1) return;
      let tag = input.localName.toLowerCase();
      if (/^(style|script|meta|link|svg|object|iframe|template|noscript|head|xml)$/.test(tag)
          || (input.getAttribute('style') || '').match(/mso-list:\s*ignore/i)) return;
      if (tag==='img') {
        const src=input.getAttribute('src');
        try {
          const url=new URL(src,location.origin);
          if (src && url.origin===location.origin && url.pathname.startsWith('/files/')) {
            const img=doc.createElement('img');img.src=url.pathname;img.alt=input.getAttribute('alt') || '';target.append(img);
          }
        } catch {}
        return;
      }
      if (input.namespaceURI==='http://www.w3.org/1998/Math/MathML') {
        if (!/^(math|mrow|mi|mn|mo|mtext|mspace|ms|msub|msup|msubsup|mfrac|msqrt|mroot|mtable|mtr|mtd|mover|munder|munderover|mfenced|menclose|semantics)$/.test(tag)) return;
        const math=doc.createElementNS(input.namespaceURI,tag);target.append(math);children(input,math);return;
      }
      if (tag === 'b') tag = 'strong';
      if (tag === 'i') tag = 'em';
      if (tag === 'div' && !input.querySelector(blocks)) tag = 'p';

      const weight = input.style?.fontWeight || '';
      if (tag === 'strong' && /^(normal|[1-5]00)$/.test(weight)) tag = 'span';
      let parent = target;
      if (/^(p|h[1-6]|ul|ol|li|blockquote|br|em|strong|sub|sup|a|table|thead|tbody|tfoot|tr|td|th|caption|figure|figcaption)$/.test(tag)) {
        const el = doc.createElement(tag);
        if (tag === 'td' || tag === 'th') {
          for (const key of ['rowspan','colspan']) {
            const value=input.getAttribute(key);
            if (/^[1-9]\d*$/.test(value || '')) el.setAttribute(key,value);
          }
        }
        if (tag === 'a') {
          const href = input.getAttribute('href');
          let url;
          try { if (href?.trim()) url = new URL(href, location.href); } catch {}
          if (url && ['http:', 'https:', 'mailto:', 'tel:'].includes(url.protocol)) el.setAttribute('href', url.href);
        }
        if (tag !== 'a' || el.hasAttribute('href')) { parent.append(el); parent = el; }
        if (tag === 'ol' && /^\d+$/.test(input.getAttribute('start') || '')) el.start = Number(input.getAttribute('start'));
      }
      if (tag !== 'strong' && /^(bold|[6-9]00)$/.test(weight)) {
        const strong = doc.createElement('strong'); parent.append(strong); parent = strong;
      }
      if (tag !== 'em' && input.style?.fontStyle === 'italic') {
        const em = doc.createElement('em'); parent.append(em); parent = em;
      }
      children(input, parent);
    }
    function children(input, target) {
      let wordList, listKey;
      for (const child of input.childNodes) {
        const info = child.nodeType === 1 && child.localName === 'p' &&
          /mso-list:\s*(l\d+)\s+level(\d+)\s+(lfo\d+)/i.exec(child.getAttribute('style') || '');
        if (info) {
          const marker = [...child.querySelectorAll('span')].find(s => /mso-list:\s*ignore/i.test(s.getAttribute('style') || ''));
          const comment = [...child.childNodes].find(n => n.nodeType === 8 && n.data.includes('supportLists'));
          const label = marker?.textContent || comment?.data.replace(/<[^>]*>|\[if[^\]]*\]>/gi, '') || '';
          const kind = /^\s*(\d+|[a-z])[.)]/i.test(label) ? 'ol' : 'ul';
          const key = info.slice(1).join('-') + kind;
          if (key !== listKey) {
            wordList = doc.createElement(kind); target.append(wordList); listKey = key;
          }
          const item = doc.createElement('li'); wordList.append(item); children(child,item);
        } else {
          if (child.nodeType === 1 || (child.nodeType === 3 && child.data.trim())) listKey = null;
          copy(child,target);
        }
      }
    }
    children(template.content, out);
    if (!out.textContent.trim() && !out.querySelector('br,img,math,table')) {
      out.replaceChildren();
      data.getData('text/plain').replace(/\r\n?/g,'\n').split('\n').forEach((line, i) => {
        if (i) out.append(doc.createElement('br'));
        out.append(doc.createTextNode(line));
      });
    }
    return out;
  }
  function pasteAtSelection(event, doc, transfer=event.clipboardData) {
    event.preventDefault();
    const selection = doc.getSelection();
    if (!transfer || !selection.rangeCount) return;
    const range = selection.getRangeAt(0);
    if (!doc.body.contains(range.commonAncestorContainer)) return;
    const content = clipboardFragment(doc, transfer);
    if (!content.textContent && !content.querySelector('br,img,math,table')) return;
    range.deleteContents();
    const container = range.startContainer.nodeType === 1 ? range.startContainer : range.startContainer.parentElement;
    const block = container.closest('p,h1,h2,h3,h4,h5,h6,li');
    const meaningful = [...content.childNodes].filter(n => n.nodeType !== 3 || n.textContent.trim());
    if (block && meaningful.length === 1 && meaningful[0].nodeName === 'P') {
      content.replaceChildren(...meaningful[0].childNodes);
    }
    if (block && content.querySelector('p,h1,h2,h3,h4,h5,h6,ul,ol,blockquote,table,figure')) {
      const rest = doc.createRange(); rest.selectNodeContents(block);
      rest.setStart(range.startContainer,range.startOffset);
      const tail = block.cloneNode(false); tail.removeAttribute('id'); tail.append(rest.extractContents());
      if (block.localName === 'li') {
        // A list item may contain paragraphs and a nested list.
        range.selectNodeContents(block); range.collapse(false);
        if (tail.hasChildNodes()) block.append(...tail.childNodes);
      } else {
        range.setStartAfter(block); range.collapse(true);
        if (tail.hasChildNodes()) block.after(tail);
        if (!block.hasChildNodes()) block.remove();
      }
    }
    const last = content.lastChild;
    if (!last) return;
    range.insertNode(content); range.setStartAfter(last); range.collapse(true);
    selection.removeAllRanges(); selection.addRange(range);
    doc.body.dispatchEvent(new Event('input', {bubbles:true}));
  }
  const fields = 'textarea.editor, textarea#editor, textarea[name=content], textarea[name=prev_content]';
  function initializeEditors(root) {
  for (const source of root.querySelectorAll(fields)) {
    if (source.dataset.spsEditor) continue;
    source.dataset.spsEditor = '1';

    const toolbar = document.createElement('div');
    toolbar.setAttribute('role', 'group');
    toolbar.setAttribute('aria-label', editorText("format_text"));
    const frame = document.createElement('iframe');
    frame.title = editorText("page_contents");
    frame.setAttribute('sandbox', 'allow-same-origin');
    frame.style.cssText = 'width:100%;min-height:300px;border:1px solid #aaa;background:white';
    frame.hidden = true;
    const mode = document.createElement('button');
    mode.type = 'button';
    source.before(mode, toolbar);
    source.after(frame);
    let changed = false;
    let savedRange = null;
    const uploadEnabled=!!source.form?.hasAttribute('data-sps-editor');
    let failedFiles=[];
    const uploadStatus=document.createElement('span');uploadStatus.setAttribute('role','status');
    const retryFiles=document.createElement('button');retryFiles.type='button';retryFiles.textContent=editorText("upload_retry");retryFiles.hidden=true;
    function currentRange(doc) {
      const range=savedRange?.cloneRange()||doc.createRange();
      if(!savedRange||!doc.body.contains(range.commonAncestorContainer)){range.selectNodeContents(doc.body);range.collapse(false);}
      return range;
    }
    function selectDropPoint(event,doc){
      const range=doc.caretRangeFromPoint?.(event.clientX,event.clientY);
      if(range&&doc.body.contains(range.commonAncestorContainer)){
        const sel=doc.getSelection();sel.removeAllRanges();sel.addRange(range);savedRange=range.cloneRange();
      }
    }
    async function uploadFiles(files,doc,at=currentRange(doc)) {
      if(!uploadEnabled||!files.length||!source.isConnected||source.form?.hasAttribute('data-uploading'))return;
      const range=at.cloneRange();range.collapse(false);const form=source.form;
      let oldEditable=doc.body.contentEditable;const wasDisabled=mode.disabled;
      try{
        const client=await import('/templates/admin/assets/core/site-editor/media-client.js');
        if(!source.isConnected||frame.contentDocument!==doc||frame.hidden||form.hasAttribute('data-uploading'))return;
        await client.withMediaLock(form,async()=>{
          doc.body.contentEditable='false';mode.disabled=true;retryFiles.disabled=true;
          const result=await client.uploadQueue(files,file=>client.uploadForEditor(form,file,'file'),(saved,file)=>{
            if(!source.isConnected||frame.contentDocument!==doc||!doc.body.contains(range.commonAncestorContainer))throw Error(editorText("uploaded_preserved"));
            const image=/\.(?:png|jpe?g|webp|gif)$/i.test(saved.path);
            const node=doc.createElement(image?'img':'a');
            if(image){node.setAttribute('src',saved.path);node.alt=saved.name||file.name||'';}
            else{node.setAttribute('href',saved.path);node.textContent=saved.name||file.name||editorText("file");}
            range.insertNode(node);range.setStartAfter(node);range.collapse(true);
            const sep=doc.createElement('br');range.insertNode(sep);range.setStartAfter(sep);range.collapse(true);
            changed=true;sync();
          },({file,index,total})=>{uploadStatus.textContent=editorText("upload_progress")+index+'/'+total+': '+file.name;});
          failedFiles=result.failed.map(item=>item.file);
          retryFiles.hidden=!failedFiles.length;
          uploadStatus.textContent=editorText("inserted_count")+result.done+(result.failed.length?editorText("upload_errors")+result.failed.map(item=>item.file.name+' — '+item.message).join(' · '):'');
          if(source.isConnected&&frame.contentDocument===doc&&doc.body.contains(range.commonAncestorContainer))savedRange=range.cloneRange();
        });
      }catch(error){uploadStatus.textContent=error.message||editorText("uploads_failed");}
      finally{if(frame.contentDocument===doc)doc.body.contentEditable=oldEditable;mode.disabled=wasDisabled;retryFiles.disabled=false;}
    }
    function previewImages(body) {
      for (const img of body.querySelectorAll('img[src]')) {
        const path = img.getAttribute('src');
        if (path.startsWith('/files/')) img.setAttribute('src','/vid/media-preview.php?path='+encodeURIComponent(path));
      }
    }
    function sync() {
      const body=frame.contentDocument?.body;
      if (frame.hidden || !changed || !body) return;
      previewImages(body);
      const copy=body.cloneNode(true);
      for (const img of copy.querySelectorAll('img[src]')) {
        const src=img.getAttribute('src');
        if (!src.startsWith('/vid/media-preview.php?path=')) continue;
        const path=new URL(src,location.origin).searchParams.get('path');
        if (path?.startsWith('/files/')) img.setAttribute('src',path);
      }
      if (source.value!==copy.innerHTML) {
        source.value=copy.innerHTML;
        source.dispatchEvent(new Event('article-input'));
      }
    }
    function toggle() {
      if (!frame.hidden) {
        sync();
        frame.hidden = toolbar.hidden = true;
        source.hidden = false;
        mode.textContent = editorText("visual_edit");
        return;
      }
      changed = false;
      savedRange = null;
      frame.onload = () => {
        const doc = frame.contentDocument;
        const body = doc.body;
        previewImages(body);
        body.contentEditable = 'true';
        body.addEventListener('paste', event => {
          const files=Array.from(event.clipboardData?.files||[]);
          if(uploadEnabled&&files.length){
            event.preventDefault();
            // Preserve rich text when it accompanies clipboard files.
            if(event.clipboardData.getData('text/plain').trim()||event.clipboardData.getData('text/html').includes('<table'))
              pasteAtSelection(event,doc);
            const sel=doc.getSelection(),at=sel.rangeCount?sel.getRangeAt(0):currentRange(doc);
            void uploadFiles(files,doc,at);
          }else pasteAtSelection(event,doc);
        });
        if(uploadEnabled){
          body.addEventListener('dragover',event=>{event.preventDefault();if(event.dataTransfer)event.dataTransfer.dropEffect='copy';});
          body.addEventListener('drop',event=>{
            event.preventDefault();if(!event.dataTransfer)return;
            selectDropPoint(event,doc);
            const files=Array.from(event.dataTransfer.files||[]);
            if(files.length)void uploadFiles(files,doc);
            else pasteAtSelection(event,doc,event.dataTransfer);
          });
        }
        body.addEventListener('input', () => { changed = true; sync(); });
        doc.addEventListener('keydown',event=>{
          if (!(source.form?.hasAttribute('data-sps-editor') || source.form?.hasAttribute('data-sps-catalog-editor')) || !(event.ctrlKey||event.metaKey)
              || event.altKey || event.key.toLowerCase()!=='s') return;
          event.preventDefault();
          if (event.repeat || event.isComposing) return;
          sync();source.form.dispatchEvent(new Event('sps-editor-save'));
        });
        doc.addEventListener('selectionchange', () => {
          const sel = doc.getSelection();
          if (sel.rangeCount && body.contains(sel.anchorNode) && body.contains(sel.focusNode))
            savedRange = sel.getRangeAt(0).cloneRange();
        });
      };
      frame.srcdoc = '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src &#39;none&#39;; img-src &#39;self&#39; data:; style-src &#39;unsafe-inline&#39;; form-action &#39;none&#39;"><body>' + source.value;
      source.hidden = true;
      frame.hidden = toolbar.hidden = false;
      mode.textContent = editorText("html_edit");
    }
    function address(value, image) {
      if (!value || !value.trim()) return null;
      try {
        const url = new URL(value.trim(), location.origin);
        if (image) return url.origin === location.origin && url.pathname.startsWith('/files/') ? url.pathname + url.search : null;
        if (['https:', 'http:', 'mailto:', 'tel:'].includes(url.protocol)) return url.origin===location.origin ? url.pathname+url.search+url.hash : url.href;
      } catch {}
      return null;
    }
    async function chooseMedia(kind) {
      const doc = frame.contentDocument;
      if (!doc.body.isContentEditable) return;
      const range = savedRange?.cloneRange() || doc.createRange();
      if (!savedRange) { range.selectNodeContents(doc.body); range.collapse(false); }
      try {
        let selected;
        if (kind === 'img' && uploadEnabled) {
          const {editPhoto}=await import('/templates/admin/assets/core/site-editor/media-dialog.js?v=20261126-2');
          const {withMediaLock,uploadForEditor}=await import('/templates/admin/assets/core/site-editor/media-client.js');
          const form=source.form;
          selected=await withMediaLock(form,()=>editPhoto({send:(file,type)=>uploadForEditor(form,file,type)}));
        } else {
          const {pickFile} = await import('/templates/admin/assets/core/file_manager/choose.js?v=20261126-3');
          selected = await pickFile(kind === 'img' ? 'image' : 'file',kind==='img'?'body':null);
        }
        if (!selected) return;
        if(!source.isConnected||frame.contentDocument!==doc||!doc.body.contains(range.commonAncestorContainer))throw Error(editorText("selection_preserved"));
        const node = doc.createElement(kind);
        if (kind === 'img') {
          const alt = window.prompt(editorText("image_description"),range.toString());
          if (alt === null) return;
          node.src = selected.path; node.alt = alt;
        } else {
          const label = window.prompt(editorText("link_text"),range.toString() || selected.name);
          if (!label) return;
          node.setAttribute('href',selected.path); node.textContent = label;
        }
        range.deleteContents(); range.insertNode(node);
        range.setStartAfter(node); range.collapse(true); finish(doc,range);
      } catch(error) { window.alert(error.message || editorText("library_open_failed")); }
    }
    function insert(kind) {
      if (kind === 'img' || kind === 'file') { chooseMedia(kind === 'img' ? 'img' : 'a'); return; }
      const doc = frame.contentDocument;
      if (!doc.body.isContentEditable) return;
      const range = savedRange || doc.createRange();
      if (!savedRange) { range.selectNodeContents(doc.body); range.collapse(false); }
      const selected = range.toString();
      const node = doc.createElement(kind);
      // Blocks replace the selected top-level paragraphs so headings and lists stay valid HTML.
      if (kind === 'ul' || kind === 'h2') {
        const blocks = [...doc.body.childNodes].filter(child => range.intersectsNode(child));
        const plainBlocks = blocks.length && blocks.every(child => child.nodeType === 1 && /^(P|H[1-6]|DIV)$/.test(child.tagName)
          && !child.querySelector('p,div,table,ul,ol,h1,h2,h3,h4,h5,h6'));
        if (plainBlocks) {
          const fragment = doc.createDocumentFragment();
          if (kind === 'ul') fragment.append(node);
          for (const block of blocks) {
            const item = doc.createElement(kind === 'ul' ? 'li' : 'h2');
            item.append(...block.childNodes);
            if (kind === 'ul') node.append(item); else fragment.append(item);
          }
          const last = fragment.lastChild;
          blocks[0].before(fragment);
          for (const block of blocks) block.remove();
          range.setStartAfter(last);
          range.collapse(true);
          finish(doc, range);
          return;
        }
        if (blocks.some(child => child.nodeType === 1 && child.tagName !== 'BR')) {
          window.alert(editorText("paragraph_required"));
          return;
        }
      }
      if (kind === 'a') {
        const raw = window.prompt(editorText("link_address"));
        if (raw === null) return;
        const url = address(raw, false);
        if (!url) { window.alert(editorText("link_check")); return; }
        const label = selected || window.prompt(editorText("link_text"), raw);
        if (!label) return;
        node.href = url; node.textContent = label;
      } else if (kind === 'ul') {
        const list = selected || window.prompt(editorText("first_item"));
        if (!list) return;
        for (const line of list.split(/\r?\n/).filter(Boolean)) {
          const item = doc.createElement('li');
          item.textContent = line;
          node.append(item);
        }
      } else {
        if (range.collapsed) {
          const label = window.prompt(kind === 'h2' ? editorText("heading_text") : editorText("format_value"));
          if (!label) return;
          node.textContent = label;
        } else {
          node.append(range.extractContents());
        }
      }
      range.deleteContents();
      range.insertNode(node);
      range.setStartAfter(node);
      range.collapse(true);
      finish(doc, range);
    }
    function finish(doc, range) {
      doc.body.focus();
      const sel = doc.getSelection();
      sel.removeAllRanges();
      sel.addRange(range);
      savedRange = range.cloneRange();
      changed = true;
      sync();
    }
    for (const [kind, label] of [['h2',editorText("heading")],['strong',editorText("bold")],['em',editorText("italic")],['ul',editorText("list")],['a',editorText("link")],['file',editorText("file")],['img',editorText("photo")]]) {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = label;
      button.addEventListener('mousedown', e => e.preventDefault());
      button.addEventListener('click', () => insert(kind));
      toolbar.append(button);
    }
    if(uploadEnabled){
      const picker=document.createElement('input');picker.type='file';picker.multiple=true;picker.hidden=true;
      picker.accept='.pdf,.zip,.txt,.png,.jpg,.jpeg,.gif,.webp';
      const uploadButton=document.createElement('button');uploadButton.type='button';uploadButton.textContent=editorText("upload_files");
      uploadButton.onclick=()=>{if(!source.form?.hasAttribute('data-uploading'))picker.click();};
      picker.onchange=()=>{const files=Array.from(picker.files||[]);picker.value='';void uploadFiles(files,frame.contentDocument);};
      retryFiles.onclick=()=>{const files=failedFiles.slice();void uploadFiles(files,frame.contentDocument);};
      toolbar.append(uploadButton,picker,retryFiles,uploadStatus);
    }
    mode.textContent = editorText("visual_edit");
    toolbar.hidden = true;
    mode.addEventListener('click', toggle);
    source.addEventListener('sps-reload-editor', () => {
      if (!frame.hidden) { changed = false; frame.hidden = true; toggle(); }
    });
    source.form?.addEventListener('submit', sync);
    source.form?.addEventListener('sps-preview-sync', sync);
    // Keep embedded templates in source mode. Ordinary editorial text opens for typing.
    if (!/<(?:script|style|html)\b|<\?/i.test(source.value)) toggle();
  }
  }
  initializeEditors(document);
  document.addEventListener('sps-init-editors', event => initializeEditors(event.detail));
})();
