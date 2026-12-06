for (const tools of document.querySelectorAll('[data-content-field-tools]')) {
    const form=tools.closest('form'), input=tools.closest('[data-content-order-editor]').querySelector('[data-content-order]');
    const type=form.querySelector('[name="config[type]"]'), select=tools.querySelector('[data-content-field-choice]');
    const catalog=JSON.parse(tools.dataset.options);
    function refresh() {
        while(select.options.length>2) select.remove(2);
        for(const [key,label] of Object.entries(catalog[type.value]||{})) select.add(new Option(label+' ('+key+')',key));
    }
    type.addEventListener('change',refresh);refresh();
    tools.querySelector('[data-content-field-add]').addEventListener('click',()=>{
        const key=select.value;
        if(key==='*'||key==='-') input.value=key;
        else {
            const keys=input.value.trim().split(/[\s,]+/).filter(x=>x&&x!=='*'&&x!=='-');
            if(!keys.includes(key)) keys.push(key);
            input.value=keys.join('\n');
        }
        input.dispatchEvent(new Event('input',{bubbles:true}));
    });
}

// The button edits one form only, never submits or calls a write endpoint.
for (const tools of document.querySelectorAll('[data-typical-settings]')) {
    const form=tools.closest('form'), select=tools.querySelector('[data-typical-profile]');
    const button=tools.querySelector('[data-typical-apply]'), status=tools.querySelector('[data-typical-status]');
    function plan() {
        const raw=select.selectedOptions[0]?.dataset.values;
        if(!raw||!form) return null;
        const entries=Object.entries(JSON.parse(raw));
        const updates=[];
        for(const [name,value] of entries) {
            const matches=[...form.elements].filter(e=>e.name===name&&e.type!=='hidden'&&!e.disabled&&!e.readOnly);
            if(matches.length!==1) return null;
            const control=matches[0], text=String(value);
            if(control.type==='checkbox') {
                if(text!=='0'&&text!=='1') return null;
                updates.push(()=>{control.checked=text==='1';});
            } else {
                if(!['select-one','text','textarea','number'].includes(control.type)||
                    (control.type==='select-one'&&![...control.options].some(o=>o.value===text&&!o.disabled))) return null;
                updates.push(()=>{control.value=text;});
            }
        }
        return updates;
    }
    function refresh() {button.disabled=!plan();status.textContent='';}
    select.addEventListener('change',refresh);refresh();
    button.addEventListener('click',()=>{
        const updates=plan();if(!updates) return;
        for(const update of updates) update();
        status.textContent=status.dataset.applied;
    });
}

// A single ordered feed-source editor shared by discovery, structure and block forms.
for (const editor of document.querySelectorAll('[data-feed-sources]')) {
    const input=editor.querySelector('[data-feed-source-order]');
    const select=editor.querySelector('[data-feed-source-choice]');
    const tools=editor.querySelector('[data-feed-source-tools]');
    const buttons=[...tools.querySelectorAll('[data-feed-source-action]')];
    function read() {
        const ids=input.value.trim().split(/[\s,]+/).filter(Boolean);
        return ids.every(id=>/^[1-9][0-9]*$/.test(id))?[...new Set(ids)]:null;
    }
    function refresh() {
        const ids=read(), key=select.value, i=ids?.indexOf(key)??-1;
        for(const button of buttons) {
            const action=button.dataset.feedSourceAction;
            button.disabled=!ids||!key||(action==='add'?i>=0:action==='up'?i<1:action==='down'?i<0||i===ids.length-1:i<0);
        }
    }
    for(const button of buttons) button.addEventListener('click',()=>{
        const ids=read(), key=select.value, action=button.dataset.feedSourceAction;
        if(!ids||!key) return;
        const i=ids.indexOf(key);
        if(action==='add'&&i<0) ids.push(key);
        else if(action==='remove'&&i>=0) ids.splice(i,1);
        else if(action==='up'&&i>0) [ids[i-1],ids[i]]=[ids[i],ids[i-1]];
        else if(action==='down'&&i>=0&&i<ids.length-1) [ids[i],ids[i+1]]=[ids[i+1],ids[i]];
        else return;
        input.value=ids.join('\n');input.dispatchEvent(new Event('input',{bubbles:true}));
    });
    input.addEventListener('input',refresh);select.addEventListener('change',refresh);
    tools.hidden=false;refresh();
}
