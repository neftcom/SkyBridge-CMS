(() => {
  const viewer = document.getElementById('expert-preview');
  if (!viewer) return;
  let activeLink = null;
  function closeScan() {
    viewer.hidden = true; viewer.replaceChildren();
    if (activeLink?.isConnected) activeLink.focus();
    activeLink = null;
  }
  viewer.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !event.defaultPrevented) { event.preventDefault(); closeScan(); }
  });
  document.addEventListener('click', event => {
    if (event.defaultPrevented || !(event.target instanceof Element) || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest('a[data-scan][href]');
    if (!link) return;
    const url = new URL(link.href, location.href);
    if (url.origin !== location.origin || !['http:', 'https:'].includes(url.protocol)) return;
    const pdf = /\.pdf$/i.test(url.pathname);
    if (!pdf && !/\.(?:png|jpe?g|webp|gif)$/i.test(url.pathname)) return;
    event.preventDefault(); activeLink = link;
    const scan = document.createElement(pdf ? 'object' : 'img');
    if (pdf) { scan.type = 'application/pdf'; scan.data = url.href; scan.setAttribute('aria-label',link.dataset.scan); }
    else { scan.src = url.href; scan.alt = link.dataset.scan; }
    const open = document.createElement('a');
    open.href = url.href; open.target = '_blank'; open.rel = 'noopener'; open.textContent = 'Открыть отдельно';
    const close = document.createElement('button');
    close.type = 'button'; close.textContent = 'Закрыть просмотр';
    close.onclick = closeScan;
    viewer.replaceChildren(open, close, scan); viewer.hidden = false; close.focus();
  });
})();
