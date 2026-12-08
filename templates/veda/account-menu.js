// Native details works without JavaScript; enhance light dismissal and focus.
for(const menu of document.querySelectorAll('details[data-account-menu]')) {
    document.addEventListener('pointerdown',event=>{if(menu.open&&!menu.contains(event.target)) menu.open=false;});
    menu.addEventListener('keydown',event=>{
        if(event.key==='Escape'&&menu.open){event.preventDefault();menu.open=false;menu.querySelector('summary')?.focus();}
    });
}
if(location.hash==='#account-register'||location.hash==='#account-reset') {
    const disclosure=document.querySelector(location.hash);
    if(disclosure instanceof HTMLDetailsElement) disclosure.open=true;
}
window.addEventListener('hashchange',()=>{
    if(location.hash!=='#account-register'&&location.hash!=='#account-reset') return;
    const disclosure=document.querySelector(location.hash);
    if(disclosure instanceof HTMLDetailsElement) disclosure.open=true;
});
