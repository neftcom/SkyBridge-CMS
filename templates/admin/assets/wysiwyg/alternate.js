/* Alternate editors work on an isolated copy. The native editor owns the form. */
(() => {
  const script=document.currentScript;
  const engines=(script?.dataset.engines||'').split(',').filter(x=>['jodit','suneditor'].includes(x));
  if(!engines.length)return;
  const strings=script.dataset;
  const names={jodit:'Jodit',suneditor:'SunEditor'};
  const locale=(document.documentElement.lang||'en').toLowerCase().split(/[-_]/,1)[0];
  const language=['en','ru','be','de','fr','it'].includes(locale)?locale:'en';
  const base='/templates/admin/assets/wysiwyg/';
  function button(text,click){const b=document.createElement('button');b.type='button';b.textContent=text;b.addEventListener('click',click);return b;}
  function open(source,id){
    if(source.form?.hasAttribute('data-uploading'))return;
    source.form?.dispatchEvent(new Event('sps-preview-sync'));
    const original=source.value;
    const dialog=document.createElement('dialog');
    const title=document.createElement('h2');title.textContent=names[id];
    const note=document.createElement('p');note.textContent=strings.warning;
    const status=document.createElement('p');status.setAttribute('role','status');
    const frame=document.createElement('iframe');frame.title=names[id];frame.setAttribute('sandbox','allow-scripts');
    frame.style.cssText='display:block;width:100%;height:55vh;border:1px solid #ddd';
    const send=(type,html)=>frame.contentWindow?.postMessage({type,html,language},'*');
    let ready=false,pending=false,initialized=false,timer=null;
    const stop=()=>{clearTimeout(timer);timer=null;};
    const fail=()=>{stop();ready=false;pending=false;apply.disabled=true;status.textContent=strings.unavailable;};
    const wait=()=>{stop();timer=setTimeout(fail,15000);};
    const apply=button(strings.apply,()=>{if(!ready||pending)return;pending=true;apply.disabled=true;wait();send('cms-editor-read');});
    apply.disabled=true;
    const close=button(strings.cancel,()=>dialog.close());
    dialog.style.cssText='width:min(960px,92vw);max-height:90vh';
    dialog.append(title,note,status,frame,apply,close);
    const receive=event=>{
      if(event.source!==frame.contentWindow||event.origin!=='null'||!event.data||typeof event.data.type!=='string')return;
      const data=event.data;
      if(data.type==='cms-editor-loaded'&&!initialized){initialized=true;send('cms-editor-init',original);}
      else if(data.type==='cms-editor-ready'&&initialized){stop();ready=true;apply.disabled=false;}
      else if(data.type==='cms-editor-error')fail();
      else if(data.type==='cms-editor-result'&&pending&&typeof data.html==='string'){
        stop();source.form?.dispatchEvent(new Event('sps-preview-sync'));
        if(!source.isConnected||source.value!==original||source.form?.hasAttribute('data-uploading')){dialog.close();return;}
        source.value=data.html;
        source.dispatchEvent(new Event('sps-reload-editor'));
        source.dispatchEvent(new Event('article-input'));
        source.dispatchEvent(new Event('input',{bubbles:true}));
        source.form?.dispatchEvent(new Event('sps-draft-change'));
        dialog.close();
      }
    };
    window.addEventListener('message',receive);
    dialog.addEventListener('close',()=>{stop();window.removeEventListener('message',receive);dialog.remove();},{once:true});
    frame.addEventListener('error',fail);
    document.body.append(dialog);frame.src=base+'alternate.html?engine='+id+'&v=20261208018';
    dialog.showModal();wait();
  }
  function init(root){
    for(const source of root.querySelectorAll('textarea.editor, textarea#editor, textarea[name=content], textarea[name=prev_content]')){
      if(source.dataset.cmsAlternate)continue;source.dataset.cmsAlternate='1';
      const bar=document.createElement('div');bar.className='cms-alternate-editors';
      for(const id of engines)bar.append(button(names[id],()=>open(source,id)));
      source.before(bar);
    }
  }
  init(document);
  document.addEventListener('sps-init-editors',event=>init(event.detail));
})();
