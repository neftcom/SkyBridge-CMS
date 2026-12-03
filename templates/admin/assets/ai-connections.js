(() => {
    const form=document.querySelector('[data-ai-connect]');
    if (!form) return;
    const provider=form.elements.provider, choice=form.elements.model_choice, model=form.elements.model;
    const custom=form.querySelector('[data-ai-custom]'), manual=form.querySelector('[data-ai-manual]');
    const button=form.querySelector('[data-ai-models]'), message=form.querySelector('[data-ai-message]');
    let controller=null, revision=0;
    function cancel() {
        revision++;controller?.abort();controller=null;button.disabled=false;message.textContent='';
    }
    function syncModel() {
        const other=choice.value==='other';
        manual.hidden=!other;model.disabled=!other;model.required=other;
    }
    function setModels(ids, selected='other') {
        choice.replaceChildren();
        const sorted=[...new Set(ids)].sort((a,b)=>a.toLowerCase()<b.toLowerCase()?-1:a.toLowerCase()>b.toLowerCase()?1:a<b?-1:a>b?1:0);
        for(const id of sorted) choice.add(new Option(id,id));
        choice.add(new Option('…','other'));
        choice.value=ids.includes(selected)?selected:'other';
        syncModel();
    }
    function presets() {
        cancel();
        const isCustom=provider.value==='compatible';
        custom.hidden=!isCustom;
        for(const input of custom.querySelectorAll('input')) {
            input.disabled=!isCustom;input.required=isCustom;
        }
        model.value='';
        const ids=JSON.parse(provider.selectedOptions[0].dataset.models||'[]');
        setModels(ids,ids[0]||'other');
    }
    provider.addEventListener('change',()=>{form.elements.api_key.value='';presets();});choice.addEventListener('change',syncModel);
    for(const input of [form.elements.api_key,form.elements.api_url,form.elements.provider_label]) input.addEventListener('input',() => {
        cancel();
        const ids=JSON.parse(provider.selectedOptions[0].dataset.models||'[]');
        setModels(ids,choice.value);
    });
    button.addEventListener('click',async () => {
        if (!form.elements.api_key.reportValidity()) return;
        if (provider.value==='compatible'&&(!form.elements.provider_label.reportValidity()||!form.elements.api_url.reportValidity())) return;
        cancel();const token=revision;controller=new AbortController();button.disabled=true;
        const body=new FormData(form);body.set('action','profile-models');
        try {
            const response=await fetch(form.action,{method:'POST',body,credentials:'same-origin',cache:'no-store',
                headers:{Accept:'application/json'},signal:controller.signal});
            if(token!==revision)return;
            if([401,403].includes(response.status)&&!response.headers.get('content-type')?.includes('application/json')) {location.replace('/');return;}
            const data=await response.json();
            if(token!==revision)return;
            if(!response.ok||!Array.isArray(data.models)) {message.textContent=typeof data.error==='string'?data.error:form.dataset.loadFailed;return;}
            setModels(data.models,choice.value==='other'?model.value:choice.value);
            message.textContent=form.dataset.loaded+' '+data.models.length;
        } catch(e) {if(token===revision&&e.name!=='AbortError')message.textContent=form.dataset.loadFailed;}
        finally {if(token===revision){button.disabled=false;controller=null;}}
    });
    document.querySelectorAll('form[data-confirm]').forEach(f=>f.addEventListener('submit',e=>{if(!confirm(f.dataset.confirm))e.preventDefault();}));
    presets();
})();
