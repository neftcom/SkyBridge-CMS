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
