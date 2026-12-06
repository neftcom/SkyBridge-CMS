const digestTextadmin=(()=>{const values=JSON.parse(globalThis.document?.documentElement?.dataset?.digestLocale||'{}');return key=>values[key]??key;})();
import {digestQueueUrl,digestRefreshQueue} from './queue-refresh.js?v=3';
(() => {
  const box=document.getElementById('news-digest');if(!box)return;
  const fetchBtn=box.querySelector('#digest-fetch'),ai=box.querySelector('#digest-ai'),scan=box.querySelector('#digest-scan'),
    limit=box.querySelector('#digest-limit'),stop=box.querySelector('#digest-stop'),status=box.querySelector('#digest-progress'),report=box.querySelector('#digest-report');
  const reportPanel=box.querySelector('#digest-report-panel');
  let stopping=false,busy=false,dirty=false;
  box.addEventListener('input',event=>{if(event.target.closest('#digest-results'))dirty=true;});
  box.addEventListener('change',event=>{if(event.target.closest('#digest-results'))dirty=true;});
  stop.onclick=()=>{stopping=true;stop.disabled=true;};
  const post=async(fields)=>{const response=await fetch('/modules/news-digest/run.php',{method:'POST',
    body:new URLSearchParams({csrf:box.querySelector('[data-digest-csrf]').value,...fields})});const r=await response.json();if(!response.ok)throw Error(r.error||digestTextadmin("request_failed"));return r;};
  function note(text){const p=document.createElement('p');p.textContent=text;report.append(p);}
  async function run(mode) {
    if(busy)return;busy=true;
    stopping=false;stop.hidden=false;stop.disabled=false;fetchBtn.disabled=ai.disabled=scan.disabled=limit.disabled=true;
    report.replaceChildren();reportPanel.hidden=false;reportPanel.open=false;
    let imported=0,updatedSources=0,reviewed=0,drafted=0,ready=0,rejected=0,events=0,errors=0,filtered=0,duplicates=0;
    const seen=new Set();
    async function process(ids) {
      for(const target of ids) {
        if(stopping)break;if(seen.has(target))continue;seen.add(target);
        try{
          let state=(await post({phase:'item-status',target})).status;
          if(state==='event'){events++;continue;}
          if(state==='filtered'){filtered++;continue;}if(state==='duplicate'){duplicates++;continue;}
          if(state==='score'){status.textContent=digestTextadmin("score_selected")+reviewed;
            if((await post({phase:'score',target})).title!==null)reviewed++;
            state=(await post({phase:'item-status',target})).status;
          }
          if(stopping)break;
          if(state==='draft'){status.textContent=digestTextadmin("draft_selected")+drafted;
            if((await post({phase:'draft',target})).title!==null)drafted++;
            state=(await post({phase:'item-status',target})).status;
          }
          if(state==='ready')ready++;
          if(state==='rejected')rejected++;
        }catch(e){errors++;note(digestTextadmin("item_error")+target.slice(0,12)+': '+e.message);}
      }
    }
    async function source(label,fields){
      try{
        status.textContent=digestTextadmin("reading")+label;
        const r=await post(fields);imported+=r.added;updatedSources+=r.updated||0;filtered+=r.filtered||0;duplicates+=r.duplicates||0;
        if(r.disabled){note(label+digestTextadmin("source_disabled_suffix"));return;}
        note(label+digestTextadmin("found")+r.found+digestTextadmin("checked")+r.selected+digestTextadmin("new_count")+r.added+digestTextadmin("queued")+r.known+digestTextadmin("changed")+(r.updated||0)+digestTextadmin("transferred")+r.transferred+digestTextadmin("filtered")+(r.filtered||0)+digestTextadmin("duplicates")+(r.duplicates||0)+(r.past?digestTextadmin("past")+r.past:'')+(r.order==='source'?digestTextadmin("source_order"):''));
        if(r.fallback)note(digestTextadmin("fallback_source")+r.fallback+(r.fallback==='Crossref'?digestTextadmin("metadata_only"):digestTextadmin("feed_only")));
        for(const w of r.warnings||[])note(digestTextadmin("warning")+w.source+': '+w.error);
        for(const e of r.errors||[]){errors++;note(e.source+': '+e.error);}
        if(mode==='scan'&&!stopping)await process(r.ids||[]);
      }catch(e){errors++;note(label+': '+e.message);}
    }
    try{
      if(mode==='score'){
        while(!stopping){status.textContent=digestTextadmin("score_items")+reviewed;const r=await post({phase:'score'});if(r.title===null)break;reviewed++;}
        while(!stopping){status.textContent=digestTextadmin("draft_items")+drafted;const r=await post({phase:'draft'});if(r.title===null)break;drafted++;}
      }else{
        const lines=JSON.parse(box.dataset.sources||'[]').filter(Boolean);
        for(const line of lines){
          if(stopping)break;if(/^telegram(?:-group|-editor)?\s/i.test(line.trim()))continue;
          const url=line.trim().replace(/^(auto|rss|json|page|event)\s+/i,'');
          await source(url,{phase:'scan',source:url,limit:limit.value});
        }
        if(mode==='scan'&&!stopping&&lines.some(line=>/^telegram(?:-group|-editor)?\s/i.test(line.trim())))
          await source(digestTextadmin("telegram_received"),{phase:'scan-telegram',limit:limit.value});
      }
    }catch(e){errors++;note(e.message);}
    finally{
      stop.hidden=true;
      const summary=(stopping?digestTextadmin("scan_stopped"):digestTextadmin("scan_done"))+digestTextadmin("new_total")+imported+digestTextadmin("updated")+updatedSources+digestTextadmin("scored")+reviewed+digestTextadmin("drafted")+drafted
        +(mode==='scan'?digestTextadmin("selected_ready")+ready+digestTextadmin("offtopic")+rejected:'')+digestTextadmin("rules_filtered")+filtered+digestTextadmin("duplicates")+duplicates+digestTextadmin("events_review")+events+digestTextadmin("errors")+errors+'. ';
      reportPanel.querySelector('summary').textContent=digestTextadmin("report")+(errors?digestTextadmin("report_errors")+errors:'');
      reportPanel.hidden=!report.childElementCount;
      const preferred=mode==='fetch'?'pending':'ready';
      status.textContent=summary+digestTextadmin("refreshing");
      let filter=preferred,updated=false;
      try{
        const result=await digestRefreshQueue(box,preferred,()=>!dirty);
        filter=result.filter;updated=result.updated;
        status.textContent=summary+(updated?digestTextadmin("current_list")+result.count+'. ':digestTextadmin("unsaved_list"));
      }catch(e){status.textContent=summary+digestTextadmin("refresh_failed")+e.message+' ';}
      const link=document.createElement('a');link.href=digestQueueUrl(filter);link.textContent=updated?digestTextadmin("open_list"):digestTextadmin("show_results");
      if(!updated&&dirty)link.addEventListener('click',event=>{if(!confirm(digestTextadmin("discard_confirm")))event.preventDefault();});
      status.append(link);
      if(events){const a=document.createElement('a');a.href=digestQueueUrl('ready');a.textContent=digestTextadmin("ready_items");status.append(' · ',a);}
      fetchBtn.disabled=ai.disabled=scan.disabled=limit.disabled=false;busy=false;
    }
  }
  fetchBtn.onclick=()=>run('fetch');ai.onclick=()=>run('score');scan.onclick=()=>run('scan');
})();
