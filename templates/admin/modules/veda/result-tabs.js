// SPDX-License-Identifier: MIT
// Presentation only: keep the original DOM, model, timeline and renderer
// instances. Showing a panel never submits a request or recomputes data.
export function attachResultTabs(root,signal,resizeChart=()=>{}){
    const area=root.querySelector('[data-veda-result-tabs]');
    if(!area)return null;
    const bar=area.querySelector('[data-result-tablist]');
    const tabs=[...bar.querySelectorAll('[data-result-tab]')];
    const panels=new Map([...area.querySelectorAll('[data-result-panel]')].map(p=>[p.dataset.resultPanel,p]));
    if(!tabs.length||panels.size!==tabs.length||new Set(tabs.map(t=>t.dataset.resultTab)).size!==tabs.length||
        tabs.some(t=>!panels.has(t.dataset.resultTab)))throw Error('Invalid result tabs');
    let active=null;
    const set=(key,focus=false)=>{
        if(signal.aborted||!panels.has(key))return false;
        active=key;root.dataset.activeResultTab=key;
        for(const t of tabs){
            const selected=t.dataset.resultTab===key;
            t.setAttribute('aria-selected',String(selected));t.tabIndex=selected?0:-1;
            panels.get(t.dataset.resultTab).hidden=!selected;
            if(selected&&focus)t.focus();
        }
        if(key==='chart')resizeChart();
        return true;
    };
    for(const t of tabs){
        t.addEventListener('click',()=>set(t.dataset.resultTab),{signal});
        t.addEventListener('keydown',e=>{
            const i=tabs.indexOf(t),last=tabs.length-1;
            const next=e.key==='Home'?0:e.key==='End'?last:e.key==='ArrowRight'?(i+1)%tabs.length:e.key==='ArrowLeft'?(i+last)%tabs.length:-1;
            if(next<0)return;e.preventDefault();set(tabs[next].dataset.resultTab,true);
        },{signal});
    }
    const previous=root.dataset.activeResultTab;
    bar.hidden=false;set(panels.has(previous)?previous:tabs[0].dataset.resultTab);
    signal.addEventListener('abort',()=>{bar.hidden=true;for(const p of panels.values())p.hidden=false;},{once:true});
    return {set,active:()=>active};
}
