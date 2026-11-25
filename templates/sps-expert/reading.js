// Keep short articles fully visible. The server always supplies the complete article.
(() => {
    const text = document.querySelector('.sps-story-text');
    if (!text || !text.textContent.trim()) return;
    const wrapper = document.createElement('div');
    wrapper.className = 'sps-reading';
    const lead = document.createElement('p');
    lead.className = 'sps-reading-lead';
    const fullLength = text.textContent.replace(/\s+/g, ' ').trim().length;
    const plain = (text.dataset.teaser || text.innerText).replace(/\s+/g, ' ').trim();
    lead.textContent = plain.length > 260 ? plain.slice(0, 259).replace(/\s+\S*$/, '') + '…' : plain;
    const details = document.createElement('details');
    const summary = document.createElement('summary');
    summary.textContent = 'Читать полностью';
    details.append(summary);
    wrapper.append(lead, details);
    let userChoice = false;
    let scheduled = false;
    function fit() {
        scheduled = false;
        if (userChoice || window.matchMedia('print').matches) return;
        if (wrapper.isConnected) wrapper.replaceWith(text);
        if (fullLength <= 650 || location.hash || document.documentElement.scrollHeight <= window.innerHeight) return;
        text.replaceWith(wrapper);
        details.append(text);
    }
    function schedule() {
        if (!scheduled) { scheduled = true; requestAnimationFrame(fit); }
    }
    summary.addEventListener('click', () => { userChoice = true; });
    details.addEventListener('toggle', () => {
        lead.hidden = details.open;
        summary.textContent = details.open ? 'Свернуть текст' : 'Читать полностью';
    });
    window.addEventListener('resize', schedule);
    window.addEventListener('load', fit, {once:true});
    window.addEventListener('hashchange', () => {
        if (location.hash && wrapper.isConnected) details.open = true;
    });
    let beforePrint = false;
    window.addEventListener('beforeprint', () => {
        beforePrint = details.open;
        if (wrapper.isConnected) details.open = true;
    });
    window.addEventListener('afterprint', () => { details.open = beforePrint; });
    if (document.fonts) document.fonts.ready.then(fit);
    else fit();
})();
