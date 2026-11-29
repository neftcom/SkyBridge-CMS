const digestTextsource_check=(()=>{const values=JSON.parse(globalThis.document?.documentElement?.dataset?.digestLocale||'{}');return key=>values[key]??key;})();
const root=document.getElementById('digest-source-check');
if(root){
  const rows=[...root.querySelectorAll('[data-probe-source]')],all=root.querySelector('[data-probe-all]'),stop=root.querySelector('[data-probe-stop]'),summary=root.querySelector('[data-probe-summary]');
  let busy=false,stopping=false;
  function line(parent,text){const p=document.createElement('p');p.textContent=text;parent.append(p);}
  async function probe(row){
    const status=row.querySelector('[data-probe-status]'),details=row.querySelector('[data-probe-details]'),log=row.querySelector('[data-probe-log]');
    status.textContent=digestTextsource_check("probe_loading");details.hidden=true;details.open=false;log.replaceChildren();
    try{
      const response=await fetch('/modules/news-digest/run.php',{method:'POST',credentials:'same-origin',body:new URLSearchParams({
        csrf:root.querySelector('[data-probe-csrf]').value,phase:'probe',source:row.dataset.probeSource
      })});
      const result=await response.json();
      if(!response.ok)throw Error(result.error||digestTextsource_check("probe_failed"));
      if(result.source!==row.dataset.probeSource||!Number.isSafeInteger(result.found)||result.found<0)throw Error(digestTextsource_check("probe_invalid"));
      if(result.disabled){status.textContent=digestTextsource_check("probe_disabled");return false;}
      const partial=(result.errors||[]).length>0;
      status.textContent=(partial?digestTextsource_check("probe_partial"):(result.fallback?digestTextsource_check("probe_via")+result.fallback:digestTextsource_check("probe_available")))+digestTextsource_check("received")+result.found;
      for(const warning of result.warnings||[])line(log,digestTextsource_check("warning")+warning.source+' — '+warning.error);
      for(const error of result.errors||[])line(log,error.source+' — '+error.error);
      details.hidden=!log.childElementCount;
      return !partial;
    }catch(error){
      status.textContent=digestTextsource_check("probe_no_items");line(log,error.message);details.hidden=false;
      return false;
    }
  }
  async function check(targets){
    if(busy)return;busy=true;stopping=false;all.disabled=true;stop.hidden=false;stop.disabled=false;
    for(const row of rows)row.querySelector('[data-probe-one]').disabled=true;
    let done=0,good=0;
    try{
      for(const row of targets){
        if(stopping)break;
        summary.textContent=digestTextsource_check("probe_check")+(done+1)+digestTextsource_check("probe_of")+targets.length;
        if(await probe(row))good++;done++;
      }
      summary.textContent=(stopping?digestTextsource_check("probe_stopped"):digestTextsource_check("probe_done"))+digestTextsource_check("probe_checked")+done+digestTextsource_check("probe_good")+good+digestTextsource_check("probe_errors")+(done-good)+'.';
    }finally{
      all.disabled=false;stop.hidden=true;busy=false;
      for(const row of rows)row.querySelector('[data-probe-one]').disabled=false;
    }
  }
  all.addEventListener('click',()=>check(rows));
  stop.addEventListener('click',()=>{stopping=true;stop.disabled=true;});
  for(const row of rows)row.querySelector('[data-probe-one]').addEventListener('click',()=>check([row]));
}
