(() => {
  const box=document.getElementById('news-digest');if(!box)return;
  const fetchBtn=box.querySelector('#digest-fetch'),ai=box.querySelector('#digest-ai'),scan=box.querySelector('#digest-scan'),
    limit=box.querySelector('#digest-limit'),stop=box.querySelector('#digest-stop'),status=box.querySelector('#digest-progress'),report=box.querySelector('#digest-report');
  let stopping=false;
  stop.onclick=()=>{stopping=true;stop.disabled=true;};
  const post=async(fields)=>{const response=await fetch('/modules/news-digest/run.php',{method:'POST',
    body:new URLSearchParams({csrf:box.querySelector('[data-digest-csrf]').value,...fields})});const r=await response.json();if(!response.ok)throw Error(r.error||'Запрос не выполнен');return r;};
  function note(text){const p=document.createElement('p');p.textContent=text;report.append(p);}
  async function run(mode) {
    stopping=false;stop.hidden=false;stop.disabled=false;fetchBtn.disabled=ai.disabled=scan.disabled=limit.disabled=true;
    report.replaceChildren();let imported=0,reviewed=0,drafted=0,ready=0,events=0,errors=0;
    const seen=new Set();
    async function process(ids) {
      for(const target of ids) {
        if(stopping)break;if(seen.has(target))continue;seen.add(target);
        try{
          let state=(await post({phase:'item-status',target})).status;
          if(state==='event'){events++;continue;}
          if(state==='score'){status.textContent='Оценка выбранных публикаций · '+reviewed;
            if((await post({phase:'score',target})).title!==null)reviewed++;
            state=(await post({phase:'item-status',target})).status;
          }
          if(stopping)break;
          if(state==='draft'){status.textContent='Подготовка выбранных черновиков · '+drafted;
            if((await post({phase:'draft',target})).title!==null)drafted++;
            state=(await post({phase:'item-status',target})).status;
          }
          if(state==='ready')ready++;
        }catch(e){errors++;note('Ошибка материала '+target.slice(0,12)+': '+e.message);}
      }
    }
    async function source(label,fields){
      try{
        status.textContent='Чтение '+label;
        const r=await post(fields);imported+=r.added;
        note(label+': найдено '+r.found+', проверено '+r.selected+', новых '+r.added+', уже в очереди '+r.known+', опубликовано '+r.published+(r.past?', прошедших '+r.past:'')+(r.order==='source'?' (порядок источника; не все даты известны)':''));
        for(const e of r.errors||[]){errors++;note(e.source+': '+e.error);}
        if(mode==='scan'&&!stopping)await process(r.ids||[]);
      }catch(e){errors++;note(label+': '+e.message);}
    }
    try{
      if(mode==='score'){
        while(!stopping){status.textContent='Оценка материалов · '+reviewed;const r=await post({});if(r.title===null)break;reviewed++;}
        while(!stopping){status.textContent='Подготовка черновиков · '+drafted;const r=await post({phase:'draft'});if(r.title===null)break;drafted++;}
      }else{
        const lines=JSON.parse(box.dataset.sources||'[]').filter(Boolean);
        for(const line of lines){
          if(stopping)break;if(/^telegram(?:-group|-editor)?\s/i.test(line.trim()))continue;
          const url=line.trim().replace(/^(auto|rss|json|page|event)\s+/i,'');
          await source(url,{phase:'scan',source:url,limit:mode==='scan'?limit.value:'all'});
        }
        if(mode==='scan'&&!stopping&&lines.some(line=>/^telegram(?:-group|-editor)?\s/i.test(line.trim())))
          await source('Telegram: полученные записи по каналам',{phase:'scan-telegram',limit:limit.value});
      }
    }catch(e){errors++;note(e.message);}
    finally{
      fetchBtn.disabled=ai.disabled=scan.disabled=limit.disabled=false;stop.hidden=true;
      status.textContent=(stopping?'Проверка остановлена. ':'Проверка завершена. ')+'Новых '+imported+', оценено '+reviewed+', создано черновиков '+drafted+', готовых из выбранных '+ready+', анонсов на проверку '+events+', ошибок '+errors+'. ';
      const link=document.createElement('a');link.href='?module=news-digest&filter='+(mode==='fetch'?'pending':'ready');link.textContent='Показать результаты';status.append(link);
      if(events){const a=document.createElement('a');a.href='?module=events';a.textContent='К анонсам';status.append(' · ',a);}
    }
  }
  fetchBtn.onclick=()=>run('fetch');ai.onclick=()=>run('score');scan.onclick=()=>run('scan');
})();
