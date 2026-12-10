// SPDX-License-Identifier: MIT
// Result panels are filtered by the current presentation, not by a new
// calculation. Keep one selected result per view across a renderer refresh.
export function attachResultTabs(root,signal,resizeChart=()=>{}){
    const area=root.querySelector('[data-veda-result-tabs]');
    if(!area)return null;
    const bar=area.querySelector('[data-result-tablist]');
    const tabs=[...bar.querySelectorAll('[data-result-tab]')];
    const panels=new Map([...area.querySelectorAll('[data-result-panel]')].map(p=>[p.dataset.resultPanel,p]));
    if(!tabs.length||panels.size!==tabs.length||new Set(tabs.map(t=>t.dataset.resultTab)).size!==tabs.length||
        tabs.some(t=>!panels.has(t.dataset.resultTab)))throw Error('Invalid result tabs');
    let active=null,context='sphere',available=[];
    const contextKey=k=>typeof k==='string'&&/^[a-z][a-z0-9-]{0,31}$/.test(k);
    const history=Object.create(null);
    try{
        const saved=JSON.parse(root.dataset.resultHistory??'{}');
        for(const [k,v] of Object.entries(saved))if(contextKey(k)&&panels.has(v))history[k]=v;
    }catch{}
    const allowed=(t,key)=>!t.disabled&&(!t.dataset.resultViews||t.dataset.resultViews.split(' ').includes(key));
    const set=(key,focus=false)=>{
        if(signal.aborted||!available.some(t=>t.dataset.resultTab===key))return false;
        active=key;history[context]=key;root.dataset.activeResultTab=key;root.dataset.resultHistory=JSON.stringify(history);
        for(const t of tabs){
            const selected=t.dataset.resultTab===key;
            t.hidden=!available.includes(t);
            t.setAttribute('aria-selected',String(selected));t.tabIndex=selected?0:-1;
            panels.get(t.dataset.resultTab).hidden=!selected;
            if(selected&&focus)t.focus();
        }
        if(key==='chart')resizeChart();
        root.dispatchEvent(new Event('veda:result-tab'));
        return true;
    };
    const setContext=key=>{
        if(signal.aborted||!contextKey(key))return false;
        const next=tabs.filter(t=>allowed(t,key));
        if(!next.length)return false;
        context=key;available=next;
        const wanted=history[key]??(key==='sphere'?root.dataset.activeResultTab:null);
        return set(next.some(t=>t.dataset.resultTab===wanted)?wanted:next[0].dataset.resultTab);
    };
    for(const t of tabs){
        t.addEventListener('click',()=>set(t.dataset.resultTab),{signal});
        t.addEventListener('keydown',e=>{
            const i=available.indexOf(t),last=available.length-1;
            const next=e.key==='Home'?0:e.key==='End'?last:e.key==='ArrowRight'?(i+1)%available.length:e.key==='ArrowLeft'?(i+last)%available.length:-1;
            if(next<0||i<0)return;e.preventDefault();set(available[next].dataset.resultTab,true);
        },{signal});
    }
    bar.hidden=false;setContext(root.dataset.activeView||'sphere')||setContext('sphere');
    signal.addEventListener('abort',()=>{bar.hidden=true;for(const p of panels.values())p.hidden=false;},{once:true});
    return {set,setContext,context:()=>context,active:()=>active};
}
