(() => {
  const box=document.getElementById('news-digest'); if(!box)return;
  const fetchBtn=box.querySelector('#digest-fetch'), ai=box.querySelector('#digest-ai'), stop=box.querySelector('#digest-stop'), status=box.querySelector('#digest-progress');
  let stopping=false;
  stop.onclick=()=>{stopping=true;stop.disabled=true;};
  async function run(scoring) {
    stopping=false;stop.hidden=false;stop.disabled=false;fetchBtn.disabled=ai.disabled=true;let n=0;const errors=[];
    const post=async(fields)=>{const response=await fetch('/modules/news-digest/run.php',{method:'POST',body:new URLSearchParams({csrf:box.querySelector('[data-digest-csrf]').value,...fields})});const r=await response.json();if(!response.ok)throw Error(r.error||'Запрос не выполнен');return r;};
    try {
      if(scoring) {
        while(!stopping) {status.textContent='Оценка материалов · готово '+n;const r=await post({});if(r.title===null)break;++n;}
        let drafts=0;
        while(!stopping) {status.textContent='Подготовка черновиков · готово '+drafts;const r=await post({phase:'draft'});if(r.title===null)break;++drafts;}
        n+=drafts;
      } else for(const source of JSON.parse(box.dataset.sources || '[]').filter(Boolean)) {
        if(stopping) break;
        if (/^telegram(?:-group|-editor)?\s/i.test(source.trim())) continue;
        const url=source.trim().replace(/^(auto|rss|json)\s+/i,'');
        status.textContent='Чтение '+url;
        try{n+=(await post({source:url})).added;}catch(e){errors.push(source+' — '+e.message);}
      }
    } catch(e){errors.push(e.message);}
    finally {
      fetchBtn.disabled=ai.disabled=false;stop.hidden=true;
      status.textContent=(scoring?'Выполнено операций оценки и подготовки · ':'Добавлено материалов · ')+n+'. '+errors.join(' · ')+' ';
      const link=document.createElement('a');link.href='?module=news-digest&filter='+(scoring?'ready':'pending');link.textContent='Показать результаты';status.append(link);
    }
  }
  fetchBtn.onclick=()=>run(false);ai.onclick=()=>run(true);
})();
