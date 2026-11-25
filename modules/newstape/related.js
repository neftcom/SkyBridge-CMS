(() => {
  const box=document.getElementById('news-related');
  if (!box) return;
  const q=s=>box.querySelector(s), state=q('[name=related_json]'), search=q('[data-search]');
  const list=q('[data-selected]'), results=q('[data-results]'), status=q('[role=status]');
  let items=JSON.parse(state.value), offset=0, timer, request=0;
  const button=(label,fn)=>{const b=document.createElement('button');b.type='button';b.textContent=label;b.onclick=fn;return b;};
  function render() {
    list.replaceChildren();
    items.forEach((v,i)=>{
      const li=document.createElement('li');li.append(v.title,' ');
      for (const [label,delta] of [['↑',-1],['↓',1]]) {
        const to=i+delta, b=button(label,()=>{[items[i],items[to]]=[items[to],items[i]];render();});
        b.setAttribute('aria-label',delta<0?'Переместить выше':'Переместить ниже');b.disabled=to<0||to>=items.length;li.append(b);
      }
      li.append(button('Убрать',()=>{items.splice(i,1);render();}));list.append(li);
    });
    state.value=JSON.stringify(items);state.disabled=false;
  }
  function add(v) {
    if (items.some(x=>v.ref?x.ref===v.ref:x.url===v.url)) {status.textContent='Эта ссылка уже добавлена.';return;}
    items.push(v);render();status.textContent='Ссылка добавлена.';
  }
  async function find(append=false) {
    const seq=++request;
    if (!append) {offset=0;results.replaceChildren();}
    try {
      const params=new URLSearchParams({q:search.value,offset,self:box.dataset.self,scope:q('[data-scope]').value});
      const response=await fetch('/modules/newstape/search.php?'+params);
      if(!response.ok) throw Error();
      const data=await response.json(); if (seq!==request) return;
      results.querySelector('[data-more]')?.remove();
      for(const v of data.items) {
        const row=document.createElement('div');row.append(button(v.title,()=>add(v.ref?{ref:v.ref,title:v.title}:{url:v.url,title:v.title})),' '+v.date);results.append(row);
      }
      offset+=data.items.length;
      if (data.more) {const more=button('Показать еще',()=>find(true));more.dataset.more='';results.append(more);}
      status.textContent=offset?'':'Подходящих новостей нет.';
    } catch {if(seq===request)status.textContent='Не удалось загрузить список новостей.';}
  }
  q('[data-scope]').onchange=()=>find();
  search.onfocus=()=>{if(!results.childElementCount)find();};
  search.oninput=()=>{++request;clearTimeout(timer);timer=setTimeout(()=>find(),180);};
  search.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();clearTimeout(timer);find();}};
  q('[data-add]').onclick=()=>{
    const raw=q('[data-url]').value.trim();let url;
    try {url=new URL(raw);if(!['https:','http:'].includes(url.protocol)||url.username||url.password)throw Error();}
    catch {status.textContent='Введите полный адрес HTTP или HTTPS.';return;}
    add({url:url.href,title:q('[data-title]').value.trim()||url.hostname});
    q('[data-title]').value=q('[data-url]').value='';
  };
  box.closest('form').addEventListener('sps-restore-related',event=>{items=event.detail;render();});
  render();
})();
