const editorTextpreview_dialog=(()=>{const values=JSON.parse(globalThis.document?.documentElement?.dataset?.editorLocale||'{}');return key=>values[key]??key;})();
// Both the AI suggestion and the record preview use the same inert document
// builder. Never inject editable HTML into the administrative DOM.
export function previewImagePath(value,origin) {
  try {
    if(typeof value!=='string'||!value||/[\x00-\x20\x7f\\<>"']/.test(value))return '';
    const url=new URL(value,origin);
    if(url.origin!==new URL(origin).origin||!['http:','https:'].includes(url.protocol)||url.username||url.password)return '';
    const decoded=decodeURIComponent(url.pathname);
    if(/(?:^|\/)\.|\/\/|[\x00-\x1f\x7f\\:%?#<>"]/.test(decoded))return '';
    if(!/\.(?:png|jpe?g|webp|gif)$/i.test(decoded))return '';
    if(decoded.startsWith('/files/'))return '/vid/media-preview.php?path='+encodeURIComponent(url.pathname);
  }catch{}
  return '';
}
export function previewWidth(mode) {return ({desktop:'100%',tablet:'820px',phone:'375px'})[mode]||'100%';}
export function previewStyle(property,value) {
  const allowed=new Set(['text-align','vertical-align','font-weight','font-style','text-decoration','color','background-color','width','max-width','height','border-collapse','white-space']);
  return allowed.has(property)&&typeof value==='string'&&value.length<=80&&/^[a-zA-Z0-9\s#.,()%+-]+$/.test(value)&&!/(?:url|var|expression|attr)\s*\(/i.test(value)?value:'';
}
const tags=new Set('p div span h1 h2 h3 h4 h5 h6 ul ol li b strong i em u s strike sub sup br blockquote pre code table caption tbody thead tfoot tr th td figure figcaption img a hr dl dt dd details summary abbr cite q small mark section article aside nav header footer'.split(' '));
const mathTags=new Set('math mrow mi mn mo mtext mspace ms msub msup msubsup mfrac msqrt mroot mtable mtr mtd mover munder munderover mfenced menclose semantics'.split(' '));
const mathAttrs=new Set('display mathvariant mathsize stretchy fence separator lspace rspace accent accentunder columnalign rowalign columnspacing rowspacing notation'.split(' '));
function sanitizeBody(doc,html,container,origin) {
  const template=doc.createElement('template');template.innerHTML=html;
  function copy(node,parent) {
    if(node.nodeType===3){parent.append(doc.createTextNode(node.textContent));return;}
    if(node.nodeType!==1||/^(script|style|template|iframe|object|embed|link|meta|base|form|input|button|textarea|select|svg|noscript)$/i.test(node.localName))return;
    let target=parent;
    if(node.namespaceURI==='http://www.w3.org/1998/Math/MathML'){
      if(!mathTags.has(node.localName))return;
      target=doc.createElementNS(node.namespaceURI,node.localName);parent.append(target);
      for(const attr of node.attributes)if(mathAttrs.has(attr.name)&&attr.value.length<=120)target.setAttribute(attr.name,attr.value);
    }else if(tags.has(node.localName)){
      // Links are deliberately inert: no navigation, no form submissions.
      target=doc.createElement(node.localName==='a'?'span':node.localName);parent.append(target);
      for(const name of ['class','title','lang','dir']){
        const value=node.getAttribute(name);
        if(value&&value.length<=500)target.setAttribute(name,value);
      }
      if(node.localName==='a')target.classList.add('sps-preview-link');
      for(const name of ['colspan','rowspan','start','width','height']){
        const value=node.getAttribute(name)||'';
        if(/^\d{1,4}$/.test(value))target.setAttribute(name,value);
      }
      if(node.localName==='details'&&node.hasAttribute('open'))target.open=true;
      for(const property of Array.from(node.style||[])){
        const value=previewStyle(property,node.style.getPropertyValue(property).trim());
        if(value)target.style.setProperty(property,value);
      }
      if(node.localName==='img'){
        const path=previewImagePath(node.getAttribute('src'),origin);
        target.alt=node.getAttribute('alt')||editorTextpreview_dialog("image");
        if(path)target.setAttribute('src',path);
      }
    }
    for(const child of node.childNodes)copy(child,target);
  }
  for(const child of template.content.childNodes)copy(child,container);
}
export function previewDocument(model,origin=location.origin) {
  // A document without a browsing context prevents loads while constructing
  // the sanitized markup. The only resource loads happen inside the frame.
  const doc=document.implementation.createHTMLDocument('');
  const clean=doc.createElement('main');clean.className='sps-inner sps-prose';
  const h=doc.createElement('h1');h.className='sps-heading';h.textContent=model.title||editorTextpreview_dialog("untitled");clean.append(h);
  if(model.subtitle){const date=doc.createElement('p');date.className='sps-date';date.textContent=model.subtitle;clean.append(date);}
  if(model.tabs?.length){const nav=doc.createElement('nav');nav.className='sps-tabs';
    model.tabs.forEach((title,index)=>{const item=doc.createElement('span');item.textContent=title;if(index===model.selected)item.setAttribute('aria-current','page');nav.append(item);});
    clean.append(nav);
  }
  const cover=previewImagePath(model.cover,origin);
  if(cover){const figure=doc.createElement('figure');figure.className='sps-story-photo';const img=doc.createElement('img');img.src=cover;img.alt=editorTextpreview_dialog("cover");figure.append(img);clean.append(figure);}
  const body=doc.createElement('div');body.className=model.kind==='page'?'sps-panel':'sps-story-text';sanitizeBody(doc,model.html||'',body,origin);clean.append(body);
  if(model.files?.length){const list=doc.createElement('ul');list.className='sps-preview-files';for(const path of model.files){const li=doc.createElement('li');li.textContent=path;list.append(li);}clean.append(list);}
  if(model.summary){const summary=doc.createElement('p');summary.className='sps-copy-feedback';summary.textContent=editorTextpreview_dialog("summary_prefix")+model.summary;clean.append(summary);}
  // No scripts, remote images, forms, or executable links. Same-origin is
  // necessary for the authenticated media preview, never allow-scripts.
  return '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    +'<meta http-equiv="Content-Security-Policy" content="default-src &#39;none&#39;; script-src &#39;none&#39;; style-src &#39;self&#39; &#39;unsafe-inline&#39;; img-src &#39;self&#39;; font-src &#39;self&#39;; base-uri &#39;none&#39;; form-action &#39;none&#39;">'
    +'<link rel="stylesheet" href="/templates/base-minimal/style.css"><style>body{margin:0;font:16px/1.5 sans-serif;background:white}main.sps-inner{padding:1rem;overflow-wrap:anywhere}img{max-width:100%}td,th{padding:.25em;border:1px solid #ccc}.sps-preview-link{color:#182263;text-decoration:underline}.sps-tabs span{padding:.45rem .7rem}.sps-tabs [aria-current=page]{font-weight:bold;border-bottom:2px solid currentColor}.sps-preview-files{clear:both}</style></head><body class="sps-layout">'+clean.outerHTML+'</body></html>';
}
export function previewFrame() {
  const frame=document.createElement('iframe');frame.title=editorTextpreview_dialog("material_preview");frame.setAttribute('sandbox','allow-same-origin');frame.className='sps-preview-frame';
  return frame;
}
function el(tag,label) {const node=document.createElement(tag);if(label!==undefined)node.textContent=label;return node;}
export function openRecordPreview({context,data,csrf,trigger}) {
  if(document.querySelector('dialog[open]'))return;
  const dialog=el('dialog');dialog.className='sps-record-preview';dialog.setAttribute('aria-label',editorTextpreview_dialog("material_preview"));
  const heading=el('h2',editorTextpreview_dialog("material_preview"));
  const toolbar=el('div');toolbar.className='sps-preview-controls';
  const device=el('select');device.setAttribute('aria-label',editorTextpreview_dialog("preview_width"));
  for(const [value,label] of [['desktop',editorTextpreview_dialog("desktop")],['tablet',editorTextpreview_dialog("tablet")],['phone',editorTextpreview_dialog("smartphone")]]){const option=el('option',label);option.value=value;device.append(option);}
  const tabs=el('select');tabs.setAttribute('aria-label',editorTextpreview_dialog("page_tab"));tabs.hidden=true;
  const close=el('button',editorTextpreview_dialog("close"));close.type='button';close.onclick=()=>dialog.close();
  toolbar.append(device,tabs,close);
  const status=el('p',editorTextpreview_dialog("preview_preparing"));status.setAttribute('role','status');status.setAttribute('aria-live','polite');
  const frame=previewFrame(),stage=el('div');stage.className='sps-preview-stage';stage.append(frame);
  dialog.append(heading,toolbar,status,stage);let controller=null;
  function size(){frame.style.width=previewWidth(device.value);}
  device.onchange=size;size();
  async function refresh(selected=0) {
    controller?.abort();const request=new AbortController();controller=request;
    status.textContent=editorTextpreview_dialog("preview_preparing");frame.removeAttribute('srcdoc');tabs.disabled=true;
    try {
      const payload=new FormData();payload.set('csrf',csrf);payload.set('action','preview-record');
      payload.set('context',JSON.stringify(context));payload.set('data',JSON.stringify(data));payload.set('selected',String(selected));
      const response=await fetch('/vid/editor-format.php',{method:'POST',body:payload,credentials:'same-origin',cache:'no-store',signal:request.signal});
      const result=await response.json().catch(()=>null);
      if(!response.ok||!result)throw Error(result?.error||(response.status===403?editorTextpreview_dialog("session_expired"):editorTextpreview_dialog("preview_unavailable")));
      if(controller!==request||!dialog.open)return;
      tabs.replaceChildren();
      result.tabs.forEach((title,index)=>{const option=el('option',title);option.value=String(index);tabs.append(option);});
      tabs.hidden=!result.tabs.length;tabs.value=String(result.selected);
      frame.srcdoc=previewDocument(result);status.textContent=result.note;
    }catch(error){if(error.name!=='AbortError'&&controller===request&&dialog.open)status.textContent=error.message;}
    finally{if(controller===request)tabs.disabled=false;}
  }
  tabs.onchange=()=>void refresh(Number(tabs.value));
  dialog.addEventListener('close',()=>{controller?.abort();dialog.remove();trigger?.focus();},{once:true});
  document.body.append(dialog);dialog.showModal();void refresh();
}
