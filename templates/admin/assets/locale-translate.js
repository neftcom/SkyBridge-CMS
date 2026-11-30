// Only the explicitly selected label and source language leave the form.
for (const widget of document.querySelectorAll('[data-label-translations]')) {
    const form=widget.closest('form'), button=widget.querySelector('[data-label-translate]');
    if (!form||button.disabled) continue;
    const selected=widget.dataset.translationSource==='selected', title=form.elements.namedItem('title'), csrf=form.elements.namedItem('csrf');
    const language=widget.querySelector('[data-label-language]'), overwrite=widget.querySelector('[data-label-overwrite]');
    const status=widget.querySelector('[data-label-status]');
    const fields=[...widget.querySelectorAll('input[name^="translations["]')];
    const entries=fields.map(field=>[field.name.slice(13,-1),field]);
    const source=()=>selected?entries.find(([key])=>key===language.value)?.[1]:title;
    if (!source()||!csrf||entries.some(([key])=>!key)) {button.disabled=true;continue;}
    button.addEventListener('click',async()=>{
        const text=source()?.value, lang=language.value, replace=overwrite.checked, before=fields.map(f=>f.value);
        button.disabled=true;status.textContent='';
        try {
            if (!text.trim()) throw Error('Empty source');
            const response=await fetch('/vid/editor-format.php',{method:'POST',credentials:'same-origin',cache:'no-store',
                body:new URLSearchParams({action:selected?'translate-theme-label':'translate-label',csrf:csrf.value,source:text,source_locale:lang})});
            if (!response.ok) throw Error('Translation rejected');
            const {translations}=await response.json();
            if (!translations||Object.keys(translations).length!==entries.length||entries.some(([key])=>typeof translations[key]!=='string'||!translations[key].trim())) throw Error('Invalid translations');
            if (source()?.value!==text||language.value!==lang||overwrite.checked!==replace||fields.some((f,i)=>f.value!==before[i])) throw Error('Form changed');
            entries.forEach(([key,field])=>{if((key===lang&&!selected)||(key!==lang&&(replace||!field.value.trim()))){field.value=translations[key];field.dispatchEvent(new Event('input',{bubbles:true}));}});
            status.textContent=status.dataset.ready;
        } catch {status.textContent=status.dataset.error;} finally {button.disabled=false;}
    });
}
