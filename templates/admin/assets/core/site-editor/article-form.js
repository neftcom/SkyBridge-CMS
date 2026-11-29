const editorTextarticle_form=(()=>{const values=JSON.parse(globalThis.document?.documentElement?.dataset?.editorLocale||'{}');return key=>values[key]??key;})();
import {previewDocument,previewFrame} from './preview-dialog.js';
const labels = {title:editorTextarticle_form("article_name"), summary:editorTextarticle_form("article_summary"), phrase:editorTextarticle_form("search_phrase"), seo_title:editorTextarticle_form("seo_title"), description:editorTextarticle_form("seo_description")};

function element(tag,text) {
  const el=document.createElement(tag);
  if (text!==undefined) el.textContent=text;
  return el;
}
function button(label,fn) {
  const el=element('button',label);el.type='button';el.addEventListener('click',fn);return el;
}
for (const panel of document.querySelectorAll('.article-tools')) {
  const kind=panel.dataset.kind,form=panel.closest('form'),field=name=>form.elements.namedItem(name);
  if(kind!=='page')continue;
  const body=field('editor'), title=field('new_cfg_name'), layout=field('article_layout');
  const targets={title,phrase:field('new_cfg_keywords'),seo_title:field('new_cfg_title'),description:field('new_cfg_description')};
  const status=panel.querySelector('[role=status]'),suggest=panel.querySelector('[data-suggest]');
  const reset=button(editorTextarticle_form("remove_layout"),()=>{layout.value='';reset.hidden=true;status.textContent=editorTextarticle_form("layout_removed");});
  panel.insertBefore(reset,status);reset.hidden=!layout.value;
  let approvedSource=body.value;
  form.addEventListener('sps-restore-article',()=>{approvedSource=body.value;reset.hidden=!layout.value;});
  function invalidate() {
    if (layout.value && approvedSource!==body.value) {
      layout.value='';reset.hidden=true;status.textContent=editorTextarticle_form("layout_changed");
    }
  }
  body.addEventListener('input',invalidate);
  body.addEventListener('article-input',invalidate);
  async function request(params) {
    const response=await fetch('/vid/editor-format.php',{method:'POST',body:new URLSearchParams({csrf:panel.dataset.token,kind,...params})});
    if (response.status===403) throw Error(editorTextarticle_form("session_relogin"));
    const result=await response.json();
    if (!response.ok) throw Error(result.error || editorTextarticle_form("proposal_failed"));
    return result;
  }
  async function open(scoring) {
    invalidate();
    const source=body.value, initialTitle=title.value;
    status.textContent=scoring?editorTextarticle_form("proposal_loading"):editorTextarticle_form("preview_opening");
    suggest.disabled=true;
    try {
      const proposal=scoring?await request({action:'suggest',source,title:initialTitle,ai_language:panel.querySelector('[data-ai-language]')?.value||'auto'}):null;
      if (body.value!==source || title.value!==initialTitle) throw Error(editorTextarticle_form("proposal_refresh"));
      const dialog=element('dialog');dialog.style.cssText='width:min(900px,92vw);max-height:86vh;overflow:auto;padding:1rem';
      const frame=previewFrame();frame.style.cssText='width:100%;height:36vh;border:1px solid #bbb';
      const content=element('div'),notice=element('p');notice.setAttribute('role','status');
      const choices=[],operations=[];
      function choice(label,value,parent) {
        const row=element('p'),control=element('input'),caption=element('label');control.type='checkbox';control.checked=true;
        caption.append(control,' '+label+(value?' — '+value:''));row.append(caption);parent.append(row);return control;
      }
      if (proposal) {
        for (const [key,target] of Object.entries(targets)) {
          const value=proposal.fields[key];if (!value || value===target.value) continue;
          choices.push({key,target,value,enabled:choice(labels[key],value,content)});
        }
        for (const op of proposal.ops) {
          const text=op.type==='heading'?editorTextarticle_form("heading_prefix")+op.label+editorTextarticle_form("heading_suffix")+(op.block+1):
            op.type==='list'?editorTextarticle_form("list_paragraphs")+(op.block+1)+'–'+(op.end+1):editorTextarticle_form("split_paragraph")+(op.block+1);
          operations.push({op,enabled:choice(text,'',content)});
        }
      }
      const currentPlan=()=>{
        const ops=operations.filter(x=>x.enabled.checked).map(x=>x.op);
        return ops.length?JSON.stringify({hash:proposal.hash,ops}):layout.value;
      };
      const valueOf=key=>choices.find(x=>x.key===key && x.enabled.checked)?.value ?? targets[key]?.value ?? '';
      let counter=0;
      const apply=button(editorTextarticle_form("apply_selected"),()=>{
        if (body.value!==source || title.value!==initialTitle) {dialog.close();status.textContent=editorTextarticle_form("proposal_reopen");return;}
        layout.value=currentPlan();approvedSource=source;reset.hidden=!layout.value;
        for (const x of choices) if (x.enabled.checked) x.target.value=x.value;
        dialog.close();status.textContent=editorTextarticle_form("proposal_applied");
      });
      async function refresh() {
        const ticket=++counter;apply.disabled=true;
        try {
          const plan=currentPlan();
          const html=plan?(await request({action:'preview',source,layout:plan})).html:source;
          if (ticket!==counter || !dialog.open) return;
          frame.srcdoc=previewDocument({kind,title:valueOf('title'),html});
          notice.textContent='';apply.disabled=false;
        } catch(e) {if(ticket===counter) notice.textContent=e.message;}
      }
      const heading=element('h2',proposal?editorTextarticle_form("ai_suggestions"):editorTextarticle_form("article_preview"));
      if (proposal) content.prepend(element('p',editorTextarticle_form("proposal_help")));
      dialog.append(heading,content,frame,notice);
      if (proposal) dialog.append(apply,' ');
      dialog.append(button(proposal?editorTextarticle_form("cancel"):editorTextarticle_form("close"),()=>dialog.close()));
      dialog.addEventListener('close',()=>dialog.remove(),{once:true});
      content.addEventListener('change',refresh);
      document.body.append(dialog);dialog.showModal();status.textContent='';await refresh();
    } catch(e) {status.textContent=e.message;}
    finally {suggest.disabled=false;}
  }
  suggest.addEventListener('click',()=>open(true));
}
