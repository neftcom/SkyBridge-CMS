document.addEventListener('click',async event=>{
    const button=event.target.closest('button[data-copy-url]');if(!button)return;
    const row=button.closest('[data-copy-address]'),input=row?.querySelector('input'),status=row?.querySelector('[role=status]');
    if(!input||!status)return;
    try {
        if(!navigator.clipboard?.writeText)throw new Error('Clipboard unavailable');
        await navigator.clipboard.writeText(input.value);status.textContent=button.dataset.success;
    } catch {
        input.focus();input.select();input.setSelectionRange(0,input.value.length);status.textContent=button.dataset.failure;
    }
});