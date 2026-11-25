(() => {
  const viewer = document.getElementById('expert-preview');
  if (!viewer) return;
  document.addEventListener('click', event => {
    const link = event.target.closest('a[data-scan]');
    if (!link || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    const pdf = new URL(link.href).pathname.toLowerCase().endsWith('.pdf');
    const scan = document.createElement(pdf ? 'object' : 'img');
    if (pdf) { scan.type = 'application/pdf'; scan.data = link.href; scan.setAttribute('aria-label',link.dataset.scan); }
    else { scan.src = link.href; scan.alt = link.dataset.scan; }
    const open = document.createElement('a');
    open.href = link.href; open.target = '_blank'; open.rel = 'noopener'; open.textContent = 'Открыть отдельно';
    const close = document.createElement('button');
    close.type = 'button'; close.textContent = 'Закрыть просмотр';
    close.onclick = () => {viewer.hidden = true; viewer.replaceChildren(); link.focus();};
    viewer.replaceChildren(open, close, scan); viewer.hidden = false; close.focus();
  });
})();
