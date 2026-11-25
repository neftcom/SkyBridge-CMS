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
function previewHtml(kind,title,body) {
  const template=element('template');template.innerHTML=body;
  const clean=element('div');
  const tags=new Set('p div span h1 h2 h3 h4 h5 h6 ul ol li b strong i em sub sup br blockquote pre code table caption tbody thead tfoot tr th td figure figcaption img a hr'.split(' '));
  function copy(node,parent) {
    if (node.nodeType===Node.TEXT_NODE) {parent.append(node.textContent);return;}
    if (node.nodeType!==Node.ELEMENT_NODE || /^(script|style|template|iframe|object|embed|link|meta|form)$/i.test(node.localName)) return;
    let target=parent;
    if (node.namespaceURI==='http://www.w3.org/1998/Math/MathML') {
      if (!/^(math|mrow|mi|mn|mo|mtext|mspace|ms|msub|msup|msubsup|mfrac|msqrt|mroot|mtable|mtr|mtd|mover|munder|munderover|mfenced|menclose|semantics)$/.test(node.localName)) return;
      target=document.createElementNS(node.namespaceURI,node.localName);parent.append(target);
    } else if (tags.has(node.localName)) {
      target=element(node.localName);parent.append(target);
      for (const name of ['colspan','rowspan','start']) if (/^\d+$/.test(node.getAttribute(name)||'')) target.setAttribute(name,node.getAttribute(name));
      if (node.localName==='img') {
        const path=node.getAttribute('src') || '';
        if (path.startsWith('/files/') && !path.includes('\\')) target.setAttribute('src','/vid/media-preview.php?path='+encodeURIComponent(path));
        target.alt=node.getAttribute('alt') || '';
      }
    }
    for (const child of node.childNodes) copy(child,target);
  }
  const heading=element('h2',title);
  clean.className='sps-inner sps-prose';
  clean.append(heading);
  for (const child of template.content.childNodes) copy(child,clean);
  const css='<link rel="stylesheet" href="/templates/sps-expert/compact.css">';
  return '<!doctype html><html lang="ru"><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'self\' \'unsafe-inline\'; img-src \'self\'; font-src \'self\'; base-uri \'none\'; form-action \'none\'">'+css+'<style>body{font:16px/1.5 sans-serif;margin:1rem}img{max-width:100%}table{border-collapse:collapse}td,th{padding:.25em;border:1px solid #ccc}</style>'+clean.outerHTML+'</html>';
}

for (const panel of document.querySelectorAll('.article-tools')) {
  const kind=panel.dataset.kind,form=panel.closest('form'),field=name=>form.elements.namedItem(name);
  const body=field(kind==='page'?'editor':'content'), title=field(types[kind]), layout=field('article_layout');
  const targets=kind==='page'
    ? {title,phrase:field('new_cfg_keywords'),seo_title:field('new_cfg_title'),description:field('new_cfg_description')}
    : {title,phrase:field('article_phrase'),seo_title:field('article_title'),description:field('article_description'),summary:field('article_summary')};
  const status=panel.querySelector('[role=status]'),suggest=panel.querySelector('[data-suggest]'),view=panel.querySelector('[data-view]');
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
    const source=body.value, initialTitle=title.value;
    status.textContent=scoring?'Модель готовит предложение…':'Открывается предпросмотр…';
    suggest.disabled=view.disabled=true;
    try {
      const proposal=scoring?await request({action:'suggest',source,title:initialTitle}):null;
      if (body.value!==source || title.value!==initialTitle) throw Error('Материал изменился. Обновите предложение.');
      const dialog=element('dialog');dialog.style.cssText='width:min(900px,92vw);max-height:86vh;overflow:auto;padding:1rem';
      const frame=element('iframe');frame.title='Предпросмотр статьи';frame.setAttribute('sandbox','');frame.style.cssText='width:100%;height:36vh;border:1px solid #bbb';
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
        dialog.close();status.textContent='Предложения внесены в форму. Для публикации сохраните материал.';
      });
      async function refresh() {
        const ticket=++counter;apply.disabled=true;
        try {
          const plan=currentPlan();
          const html=plan?(await request({action:'preview',source,layout:plan})).html:source;
          if (ticket!==counter || !dialog.open) return;
          frame.srcdoc=previewHtml(kind,valueOf('title'),html);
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
    finally {suggest.disabled=view.disabled=false;}
  }
  suggest.addEventListener('click',()=>open(true));view.addEventListener('click',()=>open(false));
}
