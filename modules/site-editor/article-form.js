import {previewDocument,previewFrame} from './preview-dialog.js';
const types = {newstape:'name_news', jobs:'name_jobs', scientific:'name_development', page:'new_cfg_name'};
const labels = {title:'Название материала', summary:'Анонс', phrase:'Поисковая фраза', seo_title:'Заголовок для поиска', description:'Описание для поиска'};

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
  const body=field(kind==='page'?'editor':'content'), title=field(types[kind]), layout=field('article_layout');
  const targets=kind==='page'
    ? {title,phrase:field('new_cfg_keywords'),seo_title:field('new_cfg_title'),description:field('new_cfg_description')}
    : {title,phrase:field('article_phrase'),seo_title:field('article_title'),description:field('article_description'),summary:field('article_summary')};
  const status=panel.querySelector('[role=status]'),suggest=panel.querySelector('[data-suggest]');
  const reset=button('Убрать оформление',()=>{layout.value='';reset.hidden=true;status.textContent='Оформление снято. Исходный текст сохранен.';});
  panel.insertBefore(reset,status);reset.hidden=!layout.value;
  let approvedSource=body.value;
  form.addEventListener('sps-restore-article',()=>{approvedSource=body.value;reset.hidden=!layout.value;});
  function invalidate() {
    if (layout.value && approvedSource!==body.value) {
      layout.value='';reset.hidden=true;status.textContent='Текст изменился. Для новой версии можно подобрать оформление.';
    }
  }
  body.addEventListener('input',invalidate);
  body.addEventListener('article-input',invalidate);
  async function request(params) {
    const response=await fetch('/modules/site-editor/format.php',{method:'POST',body:new URLSearchParams({csrf:panel.dataset.token,kind,...params})});
    if (response.status===403) throw Error('Сеанс истек. Откройте админку в новой вкладке и войдите снова.');
    const result=await response.json();
    if (!response.ok) throw Error(result.error || 'Не удалось подготовить предложение.');
    return result;
  }
  async function open(scoring) {
    invalidate();
    const source=body.value, initialTitle=title.value,coverField=field('link_prev'),topicField=field('job_topic');
    const initialCover=coverField?.value||'',initialTopic=topicField?.value||'';
    status.textContent=scoring?'Модель готовит предложение…':'Открывается предпросмотр…';
    suggest.disabled=true;
    try {
      const proposal=scoring?await request({action:'suggest',source,title:initialTitle,ai_language:panel.querySelector('[data-ai-language]')?.value||'auto'}):null;
      if (body.value!==source || title.value!==initialTitle) throw Error('Материал изменился. Обновите предложение.');
      const dialog=element('dialog');dialog.style.cssText='width:min(900px,92vw);max-height:86vh;overflow:auto;padding:1rem';
      const frame=previewFrame();frame.style.cssText='width:100%;height:36vh;border:1px solid #bbb';
      const content=element('div'),notice=element('p');notice.setAttribute('role','status');
      const choices=[],operations=[];let imageChoice=null;
      function choice(label,value,parent) {
        const row=element('p'),control=element('input'),caption=element('label');control.type='checkbox';control.checked=true;
        caption.append(control,' '+label+(value?' — '+value:''));row.append(caption);parent.append(row);return control;
      }
      if (proposal) {
        for (const [key,target] of Object.entries(targets)) {
          const value=proposal.fields[key];if (!value || value===target.value) continue;
          choices.push({key,target,value,enabled:choice(labels[key],value,content)});
        }
        const image=proposal.illustration;
        const automatic=!initialCover.trim() || initialCover.trim()==='/modules/'+kind+'/default.jpg';
        if (image && automatic && coverField && (kind!=='jobs'||topicField)) {
          const target=kind==='jobs'?topicField:coverField,value=kind==='jobs'?image.key:image.path;
          if (target.value!==value) {
            const enabled=choice('Иллюстрация',image.label,content);
            // A job topic can be an earlier explicit editorial choice.
            if(kind==='jobs' && initialTopic)enabled.checked=false;
            imageChoice={target,value,path:image.path,enabled};
          }
        }
        for (const op of proposal.ops) {
          const text=op.type==='heading'?'Подзаголовок «'+op.label+'» перед абзацем '+(op.block+1):
            op.type==='list'?'Список из абзацев '+(op.block+1)+'–'+(op.end+1):'Новый абзац внутри блока '+(op.block+1);
          operations.push({op,enabled:choice(text,'',content)});
        }
      }
      const currentPlan=()=>{
        const ops=operations.filter(x=>x.enabled.checked).map(x=>x.op);
        return ops.length?JSON.stringify({hash:proposal.hash,ops}):layout.value;
      };
      const valueOf=key=>choices.find(x=>x.key===key && x.enabled.checked)?.value ?? targets[key]?.value ?? '';
      const teaser=element('p');let counter=0;
      const apply=button('Применить выбранное',()=>{
        if (body.value!==source || title.value!==initialTitle) {dialog.close();status.textContent='Материал изменился. Откройте предложение снова.';return;}
        layout.value=currentPlan();approvedSource=source;reset.hidden=!layout.value;
        for (const x of choices) if (x.enabled.checked) x.target.value=x.value;
        if(imageChoice?.enabled.checked && (coverField?.value||'')===initialCover && (topicField?.value||'')===initialTopic){
          imageChoice.target.value=imageChoice.value;
          imageChoice.target.dispatchEvent(new Event('input',{bubbles:true}));
          imageChoice.target.dispatchEvent(new Event('change',{bubbles:true}));
          form.dispatchEvent(new Event('sps-draft-change'));
        }
        dialog.close();status.textContent='Предложения внесены в форму. Для публикации сохраните материал.';
      });
      async function refresh() {
        const ticket=++counter;apply.disabled=true;
        try {
          const plan=currentPlan();
          const html=plan?(await request({action:'preview',source,layout:plan})).html:source;
          if (ticket!==counter || !dialog.open) return;
          frame.srcdoc=previewDocument({kind,title:valueOf('title'),html,cover:imageChoice?.enabled.checked?imageChoice.path:initialCover});
          teaser.textContent=valueOf('summary')?'В каталоге: '+valueOf('summary'):'';
          notice.textContent='';apply.disabled=false;
        } catch(e) {if(ticket===counter) notice.textContent=e.message;}
      }
      const heading=element('h2',proposal?'Предложения ИИ':'Предпросмотр статьи');
      if (proposal) content.prepend(element('p','Выберите изменения. Оформление применяется поверх исходного текста.'));
      dialog.append(heading,content,teaser,frame,notice);
      if (proposal) dialog.append(apply,' ');
      dialog.append(button(proposal?'Отмена':'Закрыть',()=>dialog.close()));
      dialog.addEventListener('close',()=>dialog.remove(),{once:true});
      content.addEventListener('change',refresh);
      document.body.append(dialog);dialog.showModal();status.textContent='';await refresh();
    } catch(e) {status.textContent=e.message;}
    finally {suggest.disabled=false;}
  }
  suggest.addEventListener('click',()=>open(true));
}
