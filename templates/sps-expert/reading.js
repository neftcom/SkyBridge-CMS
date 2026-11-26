// Shared progressive enhancement. Ordinary links and complete server HTML
// remain usable without JavaScript.
export function readingLink(value, base) {
    if (typeof value !== 'string' || !value.trim()) return '';
    try {
        const url = new URL(value, base);
        return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password ? url.href : '';
    } catch { return ''; }
}
export function requisitesText(name, pairs) {
    const clean = value => String(value ?? '').replace(/\s+/g, ' ').trim();
    return [clean(name), ...pairs.map(([label,value]) => [clean(label), clean(value)])
        .filter(([label,value]) => label && value).map(([label,value]) => `${label}: ${value}`)].filter(Boolean).join('\n');
}
export function headingId(position, occupied) {
    let id = `sps-reading-${position + 1}`;
    while (occupied.has(id)) id += '-section';
    occupied.add(id);
    return id;
}
function element(tag, text, className) {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (className) node.className = className;
    return node;
}
function button(label, action, title = label) {
    const node = element('button', label, 'sps-reading-button');
    node.type = 'button'; node.setAttribute('aria-label', title); node.addEventListener('click', action);
    return node;
}
function currentLink() {
    const canonical = document.querySelector('link[rel="canonical"]')?.getAttribute('href');
    const url = readingLink(canonical || location.href, location.href);
    if (!url) return '';
    const result = new URL(url); result.hash = '';
    try {
        if (location.hash && document.getElementById(decodeURIComponent(location.hash.slice(1)))) result.hash = location.hash;
    } catch { /* malformed fragment is not a useful link */ }
    return result.href;
}
function init() {
    const main = document.querySelector('main.sps-inner, main.sps-home-main');
    if (!main) return;
    const status = element('span', '', 'sps-copy-status');
    status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite');
    const manual = element('textarea', undefined, 'sps-copy-fallback');
    manual.readOnly = true; manual.rows = 3; manual.hidden = true; manual.setAttribute('aria-label', 'Текст для ручного копирования');
    const feedback = element('div', undefined, 'sps-copy-feedback'); feedback.append(status,manual); feedback.hidden = true;
    let copyRevision=0;
    async function copy(value, control) {
        if (!value) return;
        const revision=++copyRevision;
        feedback.hidden = false; manual.hidden = true; status.textContent = '';
        // Keep fallback next to the initiating control, including on long pages.
        (control.closest('.sps-reading-actions, .sps-link-actions') || control.parentElement).after(feedback);
        try {
            if (!navigator.clipboard?.writeText) throw Error('Clipboard unavailable');
            await navigator.clipboard.writeText(value);
            if (revision===copyRevision) status.textContent = 'Скопировано';
        } catch {
            if (revision!==copyRevision) return;
            manual.value = value; manual.hidden = false; manual.focus(); manual.select();
            status.textContent = 'Выделенный текст можно скопировать вручную.';
        }
    }
    function addRequisitesCopy(root, bar) {
        const fields = root.querySelector('[data-requisite-fields]') || root;
        const pairs = Array.from(fields.querySelectorAll('dl dt')).map(dt => [dt.textContent, dt.nextElementSibling?.tagName === 'DD' ? dt.nextElementSibling.textContent : '']);
        const text = requisitesText(fields.querySelector('[data-requisite-name]')?.textContent,pairs);
        if (text) bar.append(button('Копировать реквизиты', e => copy(text,e.currentTarget)));
    }
    const band = main.querySelector('.sps-title-band');
    if (band && !main.querySelector('.sps-search-form')) {
        const bar = element('div', undefined, 'sps-reading-actions'); bar.setAttribute('role','group'); bar.setAttribute('aria-label','Действия с материалом');
        if (currentLink()) bar.append(button('Копировать ссылку', e => copy(currentLink(),e.currentTarget)));
        if (main.hasAttribute('data-copy-requisites')) addRequisitesCopy(main,bar);
        bar.append(button('Печать / PDF', () => window.print())); (main.querySelector('.sps-title-detail') || band).after(bar);
    }
    // Inline requisites retain copying without introducing a second page.
    for (const root of main.querySelectorAll('[data-copy-requisites]')) {
        const fields = root.querySelector('[data-requisite-fields]');
        if (!fields) continue;
        const bar = element('div', undefined, 'sps-reading-actions');
        bar.setAttribute('role','group');bar.setAttribute('aria-label','Действия с реквизитами');
        addRequisitesCopy(root,bar);
        if (bar.childElementCount) fields.after(bar);
    }
    // Keep the original link (including native PDF and expert scan behavior).
    const selector = '.sps-doc-open, .sps-file-link, a[data-scan], .sps-review-copy a[href], a[data-copy-document]';
    for (const link of main.querySelectorAll(selector)) {
        if (link.closest('.sps-link-actions')) continue;
        const url = readingLink(link.getAttribute('href'), location.href);
        if (!url) continue;
        const label = link.getAttribute('aria-label') || link.textContent.trim() || 'документ';
        const group = element('span', undefined, 'sps-link-actions');
        link.before(group); group.append(link,button('Копировать',e => copy(url,e.currentTarget),`Копировать ссылку: ${label}`));
    }
    // One expandable table of contents for long structured publications.
    const story = main.querySelector('.sps-story-text');
    let contents = null;
    if (story) {
        const headings = Array.from(story.querySelectorAll('h2,h3')).filter(h => h.textContent.trim());
        if (headings.length >= 3) {
            const occupied = new Set(Array.from(document.querySelectorAll('[id]'),node=>node.id));
            contents = element('details',undefined,'sps-contents'); contents.append(element('summary','Содержание'));
            const list = element('ul');
            headings.forEach((heading,i)=>{
                if (!heading.id) heading.id = headingId(i,occupied);
                const row=element('li',undefined,heading.tagName==='H3'?'sps-contents-sub':undefined);
                const link=element('a',heading.textContent.trim());link.href='#'+encodeURIComponent(heading.id);
                row.append(link);list.append(row);
            });
            contents.append(list);story.before(contents);
        }
        initReading(story);
    }
    function openAnchor() {
        let target;try { target=document.getElementById(decodeURIComponent(location.hash.slice(1))); } catch { return; }
        if (!target || !main.contains(target)) return;
        // A fragment may address the DETAILS itself, not just its contents.
        let node=target;
        while(node && node!==main) {if(node.tagName==='DETAILS')node.open=true;node=node.parentElement;}
        if (location.hash) target.scrollIntoView({block:'start'});
    }
    window.addEventListener('hashchange',openAnchor);
    if (location.hash) openAnchor();
    const top = element('a','Наверх ↑','sps-back-top');top.href='#sps-masthead';top.hidden=true;main.append(top);
    const checkHeight=()=>{top.hidden=document.documentElement.scrollHeight<=window.innerHeight*1.5;};
    window.addEventListener('resize',checkHeight);window.addEventListener('load',checkHeight,{once:true});
    if (typeof ResizeObserver==='function') new ResizeObserver(checkHeight).observe(main);
    checkHeight();
    // Print the selected material, not the contact form or map. Restore the
    // reader's exact expanded/collapsed state after printing.
    let printState=null;
    window.addEventListener('beforeprint',()=>{
        if(printState!==null)return;
        printState=Array.from(main.querySelectorAll('details')).filter(d=>!d.closest('.sps-map,.sps-contents')).map(d=>[d,d.open]);
        for(const [details] of printState)details.open=true;
    });
    window.addEventListener('afterprint',()=>{
        if(printState===null)return;
        for(const [details,open] of printState)details.open=open;
        printState=null;checkHeight();
    });
}
function initReading(text) {
    if (!text.textContent.trim()) return;
    const wrapper=element('div',undefined,'sps-reading');
    const lead=element('p',undefined,'sps-reading-lead');
    const fullLength=text.textContent.replace(/\s+/g,' ').trim().length;
    const plain=(text.dataset.teaser||text.innerText).replace(/\s+/g,' ').trim();
    lead.textContent=plain.length>260?plain.slice(0,259).replace(/\s+\S*$/,'')+'…':plain;
    const details=element('details'),summary=element('summary','Читать полностью');details.append(summary);wrapper.append(lead,details);
    let userChoice=false,scheduled=false;
    function fit() {
        scheduled=false;
        const selection=window.getSelection();
        if(userChoice||details.open||location.hash||text.contains(document.activeElement)
            ||(selection&&!selection.isCollapsed&&(text.contains(selection.anchorNode)||text.contains(selection.focusNode)))
            ||window.matchMedia('print').matches)return;
        if(wrapper.isConnected)wrapper.replaceWith(text);
        if(fullLength<=650||document.documentElement.scrollHeight<=window.innerHeight)return;
        text.replaceWith(wrapper);details.append(text);
    }
    function schedule(){if(!scheduled){scheduled=true;requestAnimationFrame(fit);}}
    summary.addEventListener('click',()=>{userChoice=true;});
    details.addEventListener('toggle',()=>{lead.hidden=details.open;summary.textContent=details.open?'Свернуть текст':'Читать полностью';});
    window.addEventListener('resize',schedule);window.addEventListener('load',fit,{once:true});
    if(document.fonts)document.fonts.ready.then(fit);else fit();
}
if(typeof document!=='undefined')init();
