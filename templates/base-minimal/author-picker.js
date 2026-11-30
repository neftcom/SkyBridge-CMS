(() => {
    for (const picker of document.querySelectorAll('[data-author-picker]')) {
        const form=picker.closest('form');
        const field=picker.dataset.authorPicker;
        const input=form?.elements.namedItem(`values[${field}]`);
        if (!input || !form) continue;
        const query=picker.querySelector('[data-author-query]'), results=picker.querySelector('[data-author-results]');
        const search=picker.querySelector('[data-author-search]'), choose=picker.querySelector('[data-author-choose]');
        const next=picker.querySelector('[data-author-next]'), status=picker.querySelector('[data-author-status]');
        let cursor=null, term='', generation=0, controller=null, loaded=false;
        picker.hidden=false;
        const reset=()=>{results.replaceChildren();choose.disabled=true;next.disabled=true;cursor=null;};
        async function load(append=false) {
            const previous=append?cursor:'';
            if (append&&!previous) return;
            if (!append) term=query.value;
            controller?.abort();controller=new AbortController();const ticket=++generation;
            reset();status.textContent='';search.disabled=true;
            const body=new URLSearchParams({author_lookup:'1',field,query:term,after:previous});
            // Never send the author's draft text, files, or other field values.
            for (const name of ['act','block_id','block_revision','csrf','ui_language','type_revision','entry_id']) {
                const control=form.elements.namedItem(name);if(control)body.set(name,control.value);
            }
            try {
                const response=await fetch('/block-action.php',{method:'POST',credentials:'same-origin',body,signal:controller.signal,cache:'no-store'});
                if (!response.ok) throw Error('lookup');
                const data=await response.json();
                if (ticket!==generation) return;
                if (!Array.isArray(data.items)||!(data.next===null||typeof data.next==='string')) throw Error('lookup');
                for (const row of data.items) {
                    if (typeof row.value!=='string'||typeof row.label!=='string') throw Error('lookup');
                    const option=document.createElement('option');option.value=row.value;option.textContent=row.label;results.append(option);
                }
                cursor=data.next;next.disabled=!cursor;
                if (results.options.length) {results.selectedIndex=0;choose.disabled=false;}
                else status.textContent=picker.dataset.empty;
                loaded=true;
            } catch(error) {
                if(ticket===generation) {reset();status.textContent=picker.dataset.error;loaded=false;}
            } finally {if(ticket===generation)search.disabled=false;}
        }
        picker.addEventListener('toggle',()=>{if(picker.open&&!loaded&&!search.disabled)load();});
        search.addEventListener('click',()=>load());
        query.addEventListener('input',()=>{++generation;controller?.abort();reset();loaded=false;search.disabled=false;status.textContent='';});
        query.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();load();}});
        next.addEventListener('click',()=>load(true));
        results.addEventListener('change',()=>{choose.disabled=results.selectedIndex<0;});
        choose.addEventListener('click',()=>{
            const option=results.selectedOptions[0];if(!option)return;
            if (picker.dataset.multiple==='1') {
                const values=input.value.split(/\r?\n/).map(x=>x.trim()).filter(Boolean);
                if(!values.includes(option.value))values.push(option.value);
                input.value=values.join('\n');
            } else input.value=option.value;
            input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new Event('change',{bubbles:true}));
            input.focus();
        });
    }
})();
