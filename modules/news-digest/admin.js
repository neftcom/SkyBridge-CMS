(() => {
  const box=document.getElementById('news-digest'), fetchBtn=box.querySelector('#digest-fetch'), ai=box.querySelector('#digest-ai'), stop=box.querySelector('#digest-stop'), status=box.querySelector('#digest-progress');
  let stopping=false;
  stop.onclick=()=>{stopping=true;stop.disabled=true;};
  async function run(scoring) {
    stopping=false;stop.hidden=false;stop.disabled=false;fetchBtn.disabled=ai.disabled=true;let n=0;const errors=[];
    const post=async(fields)=>{const response=await fetch('/modules/news-digest/run.php',{method:'POST',body:new URLSearchParams({csrf:box.querySelector('[name="csrf"]').value,...fields})});const r=await response.json();if(!response.ok)throw Error(r.error||'Запрос не выполнен');return r;};
    try {
      if(scoring) {
        while(!stopping) {status.textContent='Оценка материалов · готово '+n;const r=await post({});if(r.title===null)break;++n;}
      } else for(const source of box.querySelector('[name="sources"]').defaultValue.split(/\r?\n/).filter(Boolean)) {
        if(stopping) break;status.textContent='Чтение '+source;
        try{n+=(await post({source})).added;}catch(e){errors.push(source+' — '+e.message);}
      }
    } catch(e){errors.push(e.message);}
    finally {
      fetchBtn.disabled=ai.disabled=false;stop.hidden=true;
      status.textContent=(scoring?'Оценено материалов · ':'Добавлено материалов · ')+n+'. '+errors.join(' · ')+' ';
      const link=document.createElement('a');link.href='?module=news-digest';link.textContent='Показать результаты';status.append(link);
    }
  }
  fetchBtn.onclick=()=>run(false);ai.onclick=()=>run(true);
})();
