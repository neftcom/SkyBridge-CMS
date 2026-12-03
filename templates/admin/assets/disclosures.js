// Progressive enhancement: the original native details and forms remain
// in their original positions. Only explicitly marked groups become lists.
let sequence=0;
const groups=[];
function prepare(root) {
    const panes=[...root.children].filter(e=>e.tagName==='DETAILS'&&!e.hidden);
    if(panes.length<2)return;
    const summaries=panes.map(p=>p.querySelector(':scope > summary'));
    if(summaries.some(s=>!s||!s.textContent.trim()||s.matches('.cms-icon-action')||
        s.querySelector('a,button,input,select,textarea,[tabindex],[contenteditable]')))return;
    const nav=document.createElement('div');nav.className='admin-disclosure-list';
    nav.setAttribute('role','group');
    if(root.getAttribute('aria-label'))nav.setAttribute('aria-label',root.getAttribute('aria-label'));
    let selected=panes.findIndex(p=>p.open);
    const buttons=panes.map((pane,i)=>{
        if(!pane.id){do {pane.id='admin-disclosure-'+(++sequence);}while(document.getElementById(pane.id)!==pane);}
        const b=document.createElement('button');b.type='button';b.textContent=summaries[i].textContent.trim();
        b.setAttribute('aria-controls',pane.id);
        b.addEventListener('click',()=>show(selected===i?-1:i));
        nav.append(b);return b;
    });
    function show(i) {
        selected=i;
        panes.forEach((p,j)=>{
            p.open=j===i;buttons[j].setAttribute('aria-expanded',String(j===i));
        });
    }
    root.prepend(nav);
    root.classList.add('admin-disclosure-enhanced');
    panes.forEach((p,i)=>{
        p.classList.add('admin-disclosure-pane');summaries[i].hidden=true;
        p.setAttribute('aria-label',buttons[i].textContent);
        p.addEventListener('toggle',()=>{
            if(p.open&&selected!==i)show(i);
            else if(!p.open&&selected===i)show(-1);
        });
    });
    show(selected);
    groups.push({root,panes,show});
}
for(const root of document.querySelectorAll('.panel-main [data-admin-disclosures]'))prepare(root);
// Reveal the first invalid native control, including forms associated by the
// form attribute, without disabling controls or changing submission payloads.
let revealing=false;
document.addEventListener('invalid',e=>{
    if(revealing)return;
    const target=e.target;
    if(!target.closest('.panel-main'))return;
    revealing=true;
    for(const g of groups){
        const i=g.panes.findIndex(p=>p.contains(target));
        if(i!==-1)g.show(i);
    }
    for(let p=target.parentElement;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true;
    setTimeout(()=>{revealing=false;},0);
},true);
