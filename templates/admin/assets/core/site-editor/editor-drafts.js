const editorTexteditor_drafts=(()=>{const values=JSON.parse(globalThis.document?.documentElement?.dataset?.editorLocale||'{}');return key=>values[key]??key;})();
// Editorial drafts are private server records, not publication requests.
(() => {
  const script=document.currentScript;
  const kind=script?.dataset.draftKind;
  const allowed=JSON.parse(script?.dataset.draftFields||'[]');
  function init() {
    const form=document.querySelector('form[data-sps-editor]');
    if (!form || !kind) return;
    const controls=name=>Array.from(form.elements).filter(el=>el.name===name);
    const get=name=>controls(name)[0]?.value||'';
    const context={kind,mode:'edit',id:'',base:''};
    if(kind!=='page')return;
    context.mode=get('new_page')==='on'?'new':get('dub')==='1'?'copy':'edit';
    if(context.mode!=='new'){context.id=get('page');context.base=get('page_revision');}
    const fields=allowed;
    function capture() {
      const data={}, payload=new FormData(form);
      for(const name of fields) {
        const entries=controls(name).filter(el=>!el.disabled&&el.type!=='file');
        if(!entries.length && !name.endsWith('[]') && name!=='in_sitemap')continue;
        // FormData follows actual successful controls (including disabled
        // fieldsets) and the non-destructive page-tab submission projection.
        data[name]=payload.getAll(name).filter(value=>typeof value==='string');
      }
      return data;
    }
    const fingerprint=()=>JSON.stringify(capture());
    const create=(tag,label)=>{const el=document.createElement(tag);if(label!==undefined)el.textContent=label;return el;};
    const bar=create('div');bar.className='sps-editor-drafts';bar.setAttribute('aria-label',editorTexteditor_drafts("draft_label"));
    const status=create('span',editorTexteditor_drafts("draft_check"));status.setAttribute('role','status');status.setAttribute('aria-live','polite');
    const button=(label,action)=>{const b=create('button',label);b.type='button';b.addEventListener('click',action);bar.append(b);return b;};
    bar.append(status);
    const restore=button(editorTexteditor_drafts("draft_restore"),restoreExisting);
    const discard=button(editorTexteditor_drafts("draft_delete"),discardExisting);
    const download=button(editorTexteditor_drafts("draft_download"),()=>{if(pending)exportDraft(pending);});
    button(editorTexteditor_drafts("changes_download"),()=>exportDraft({context,data:capture()}));
    const retry=button(editorTexteditor_drafts("retry"),load);
    const manual=button(editorTexteditor_drafts("draft_save"),()=>persist(true));
    const preview=button(editorTexteditor_drafts("preview"),async()=>{
      if(submitting||form.hasAttribute('data-uploading')){render(editorTexteditor_drafts("upload_wait"));return;}
      try {
        form.dispatchEvent(new Event('sps-preview-sync'));
        const snapshot=capture(), client=await import('/templates/admin/assets/core/site-editor/preview-dialog.js?v=1');
        client.openRecordPreview({context,data:snapshot,csrf:get('csrf'),trigger:preview});
      }catch(error){render(error.message||editorTexteditor_drafts("preview_unavailable"));}
    });
    const token=create('input');token.type='hidden';token.name='draft_revision';form.append(token);form.prepend(bar);
    let revision='',pending=null,ready=false,busy=false,blocked=false,submitting=false;
    let persisted=fingerprint(),lastObserved=persisted,changedAt=Date.now();
    function render(message) {
      if(message!==undefined)status.textContent=message;
      restore.hidden=!pending||pending.context.base!==context.base;
      download.hidden=!pending;
      discard.hidden=!pending&&!revision;
      retry.hidden=ready&&!blocked;
      manual.disabled=!ready||busy||blocked||!!pending||submitting;
      for(const b of [restore,download,discard,retry])b.disabled=busy||submitting;
    }
    function exportDraft(draft) {
      const payload={schema:'sps.editor.draft.export',version:1,context:draft.context,data:draft.data};
      const url=URL.createObjectURL(new Blob([JSON.stringify(payload,null,2)],{type:'application/json'}));
      const a=create('a');a.href=url;a.download='sps-draft-'+kind+'.json';document.body.append(a);a.click();a.remove();
      setTimeout(()=>URL.revokeObjectURL(url),1000);
    }
    async function request(action,extra={}) {
      const body=new FormData();body.set('csrf',get('csrf'));body.set('context',JSON.stringify(context));body.set('action',action);
      for(const [key,value] of Object.entries(extra))body.set(key,value);
      const response=await fetch('/vid/editor-draft.php',{method:'POST',body,credentials:'same-origin',cache:'no-store'});
      let result;try{result=await response.json();}catch{throw Error(response.status===403?editorTexteditor_drafts("session_denied"):editorTexteditor_drafts("draft_rejected"));}
      if(!response.ok)throw Error(result.error||editorTexteditor_drafts("draft_failed"));
      return result;
    }
    async function load() {
      if(busy||submitting)return;
      busy=true;ready=false;render(editorTexteditor_drafts("draft_check"));
      try{
        const result=await request('read');
        revision=result.revision;pending=result.draft;ready=true;blocked=false;token.value='';
        if(pending)render(pending.context.base===context.base?editorTexteditor_drafts("draft_found"):editorTexteditor_drafts("draft_conflict"));
        else render(editorTexteditor_drafts("draft_auto"));
      }catch(error){blocked=true;render(error.message+editorTexteditor_drafts("form_unchanged"));}
      finally{busy=false;render();}
    }
    function checkField(name,values) {
      const entries=controls(name);
      if(entries.some(el=>el.type==='checkbox'||el.type==='radio')) {
        const choices=entries.filter(el=>!el.disabled&&['checkbox','radio'].includes(el.type));
        return new Set(values).size===values.length&&values.every(value=>choices.some(el=>el.value===value))
          &&(!choices.some(el=>el.type==='radio')||values.length<=1);
      }
      return entries.length===values.length&&entries.every((el,i)=>
        (!el.readOnly||el.value===values[i])&&(el.tagName!=='SELECT'||Array.from(el.options).some(o=>o.value===values[i])));
    }
    function setField(name,values) {
      const entries=controls(name);
      if(entries.some(el=>el.type==='checkbox'||el.type==='radio'))for(const el of entries)el.checked=values.includes(el.value);
      else for(let i=0;i<entries.length;i++)entries[i].value=values[i];
    }
    function restoreExisting() {
      if(busy||form.hasAttribute('data-uploading')||!pending||pending.context.base!==context.base)return;
      if(fingerprint()!==persisted&&!confirm(editorTexteditor_drafts("draft_replace_confirm")))return;
      const data=pending.data;
      const special=name=>name.startsWith('tab_');
      try{
        // Verify the shape and available fields before changing the form.
        const tabNames=['tab_title[]','tab_id[]','tab_html[]','tab_blocks[]','tab_appearance[]','tab_uid[]'];
        const count=data['tab_title[]']?.length||0;
        if(tabNames.some(name=>(data[name]?.length||0)!==count))throw Error(editorTexteditor_drafts("draft_tabs_changed"));
        for(const name of ['page_blocks','tab_blocks[]'])for(const raw of data[name]||[]){
          const parsed=JSON.parse(raw);
          if(!Array.isArray(parsed)||parsed.length)throw Error(editorTexteditor_drafts("draft_corrupt"));
        }
        if((data['tab_appearance[]']||[]).some(value=>value!=='standard'))throw Error(editorTexteditor_drafts("draft_tabs_changed"));
        const uids=(data['tab_uid[]']||[]).filter(Boolean);
        if(uids.some(uid=>!/^[a-f0-9]{32}$/.test(uid))||new Set(uids).size!==uids.length)throw Error(editorTexteditor_drafts("draft_tabs_changed"));
        for(const [name,values] of Object.entries(data)){
          if(!fields.includes(name)||!Array.isArray(values)||(!special(name)&&!checkField(name,values)))
            throw Error(editorTexteditor_drafts("draft_fields_missing"));
        }
        for(const [name,values] of Object.entries(data))if(!special(name))setField(name,values);
        if(kind==='page'){
          if(Object.hasOwn(data,'tab_title[]'))form.dispatchEvent(new CustomEvent('sps-restore-tabs',{detail:data}));
        }
        form.dispatchEvent(new Event('sps-restore-article'));
        for(const el of form.elements){
          if(el.tagName==='TEXTAREA')el.dispatchEvent(new Event('sps-reload-editor'));
          if(fields.includes(el.name)&&el.tagName!=='TEXTAREA'&&el.type!=='hidden'&&el.name!=='page_view'){
            el.dispatchEvent(new Event('input',{bubbles:true}));el.dispatchEvent(new Event('change',{bubbles:true}));
          }
        }
        const recovered=capture();
        for(const [name,values] of Object.entries(data)){
          const actual=recovered[name]||[];
          const structured=['page_blocks','tab_blocks[]'].includes(name);
          const same=structured?actual.length===values.length&&actual.every((value,i)=>JSON.stringify(JSON.parse(value))===JSON.stringify(JSON.parse(values[i]))):
            JSON.stringify(actual)===JSON.stringify(values);
          if(!same)throw Error(editorTexteditor_drafts("draft_partial"));
        }
        token.value=revision;pending=null;persisted=lastObserved=fingerprint();changedAt=Date.now();
        render(editorTexteditor_drafts("draft_restored"));
      }catch(error){render(error.message||editorTexteditor_drafts("draft_restore_failed"));}
    }
    async function discardExisting() {
      if(busy||form.hasAttribute('data-uploading')||!revision||!confirm(editorTexteditor_drafts("draft_delete_confirm")))return;
      busy=true;render();
      try{
        await request('discard',{revision});
        revision=token.value='';pending=null;blocked=false;ready=true;persisted=lastObserved=fingerprint();
        render(editorTexteditor_drafts("draft_deleted"));
      }catch(error){blocked=true;render(error.message);}
      finally{busy=false;render();}
    }
    async function persist(force=false) {
      if(!ready||busy||blocked||pending||submitting||form.hasAttribute('data-uploading'))return false;
      const data=capture(),signature=JSON.stringify(data);
      if(!force&&signature===persisted)return true;
      busy=true;render(editorTexteditor_drafts("draft_saving"));
      try{
        const result=await request('save',{revision,data:signature});
        revision=result.revision;token.value=revision;persisted=signature;
        render(editorTexteditor_drafts("draft_saved"));
        return true;
      }catch(error){
        blocked=true;render(error.message+editorTexteditor_drafts("changes_can_download"));return false;
      }finally{busy=false;render();}
    }
    // Poll the editable values too: some existing controls change them in code.
    setInterval(()=>{
      if(submitting||busy||pending||blocked||!ready)return;
      const now=fingerprint();
      if(now!==lastObserved){lastObserved=now;changedAt=Date.now();}
      if(now!==persisted&&Date.now()-changedAt>=1500)void persist();
    },1000);
    form.addEventListener('submit',event=>{
      if(event.defaultPrevented||form.hasAttribute('data-uploading'))return;
      if(submitting){event.preventDefault();return;}
      if(busy){event.preventDefault();render(editorTexteditor_drafts("draft_wait"));return;}
      if(!ready||blocked||pending){
        if(!confirm(editorTexteditor_drafts("draft_submit_confirm"))){event.preventDefault();return;}
        if(pending)token.value='';submitting=true;return;
      }
      if(fingerprint()!==persisted){
        event.preventDefault();
        const signature=fingerprint(),submitter=event.submitter;
        void persist().then(ok=>{
          if(ok&&fingerprint()===signature&&!form.hasAttribute('data-uploading')
            &&(!submitter||(submitter.isConnected&&submitter.form===form&&!submitter.disabled)))
            submitter?form.requestSubmit(submitter):form.requestSubmit();
          else if(ok)render(editorTexteditor_drafts("form_changed"));
        });
        return;
      }
      submitting=true;
    });
    window.addEventListener('pageshow',event=>{if(event.persisted){submitting=false;void load();}});
    render();void load();
  }
  if(document.readyState==='complete')init();else document.addEventListener('DOMContentLoaded',init,{once:true});
})();
