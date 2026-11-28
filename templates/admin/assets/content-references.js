// Owner reference picker; server validates source field and target type.
for (const box of document.querySelectorAll('[data-content-picker]')) {
    const input=document.getElementById(box.dataset.input);
    const query=box.querySelector('[data-picker-query]');
    const items=box.querySelector('[data-picker-items]');
    const prev=box.querySelector('[data-picker-prev]'), next=box.querySelector('[data-picker-next]');
    const page=box.querySelector('[data-picker-page]');
    let number=1,request=0,loaded=false;
    const multi=box.dataset.multiple==='1';
    async function load(n) {
        const serial=++request;
        prev.disabled=next.disabled=true;
        const params=new URLSearchParams({reference_picker:'1',ctype:box.dataset.type,field:box.dataset.field,entry_id:box.dataset.entry,q:query.value,p:String(n)});
        try {
            const response=await fetch('core.php?'+params,{credentials:'same-origin',cache:'no-store'});
            if (!response.ok) throw new Error('request');
            const result=await response.json();
            if (serial!==request) return;
            number=result.number;loaded=true;items.replaceChildren();
            page.textContent=number+' / '+result.pages+' ('+result.total+')';
            prev.disabled=number<=1;next.disabled=number>=result.pages;
            for (const row of result.items) {
                const b=document.createElement('button');b.type='button';
                b.textContent=row.title+' · '+row.type_key+' · '+row.state;
                const sync=()=>b.setAttribute('aria-pressed',String(input.value.split(/\r?\n/).includes(row.entry_id)));
                b.addEventListener('click',()=>{
                    if (multi) {
                        const ids=input.value.split(/\r?\n/).map(x=>x.trim()).filter(Boolean);
                        const at=ids.indexOf(row.entry_id);
                        if(at>=0)ids.splice(at,1);else ids.push(row.entry_id);
                        input.value=ids.join('\n');
                    } else input.value=row.entry_id;
                    input.dispatchEvent(new Event('input',{bubbles:true}));
                });
                sync();items.append(b,' ');
            }
            items.querySelectorAll('button').forEach((b,i)=>b.dataset.id=result.items[i].entry_id);
        } catch {
            if(serial===request){items.textContent=box.dataset.error;page.textContent='';loaded=false;}
        }
    }
    input.addEventListener('input',()=>{
        const ids=input.value.split(/\r?\n/).map(x=>x.trim());
        for(const b of items.querySelectorAll('button'))b.setAttribute('aria-pressed',String(ids.includes(b.dataset.id)));
    });
    box.addEventListener('toggle',()=>{if(box.open&&!loaded)load(1);});
    box.querySelector('[data-picker-search]').addEventListener('click',()=>load(1));
    query.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();load(1);}});
    prev.addEventListener('click',()=>load(number-1));next.addEventListener('click',()=>load(number+1));
}
