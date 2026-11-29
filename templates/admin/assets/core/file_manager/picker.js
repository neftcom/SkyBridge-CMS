(()=>{
const fmText = (()=>{const values=JSON.parse(globalThis.document?.documentElement?.dataset?.fmLocale||'{}');return key=>values[key]??key;})();
(() => {
  const body = document.body;
  const entries = document.getElementById('entries');
  document.getElementById('filter').addEventListener('input', event => {
    const query = event.target.value.trim().toLocaleLowerCase();
    for (const row of entries.children) row.hidden = !row.dataset.name.toLocaleLowerCase().includes(query);
    document.getElementById('empty').hidden = !!entries.querySelector('li:not([hidden])');
  });
  entries.addEventListener('click', async event => {
    const button = event.target.closest('button[data-file]');
    if (!button) return;
    const path = button.dataset.file;
    if (body.dataset.target === 'browse') {
      try {
        await navigator.clipboard.writeText(path);
        document.getElementById('notice').textContent = fmText('copied');
      } catch {
        const field = document.getElementById('manual');
        field.value = path; field.hidden = false; field.select();
        document.getElementById('notice').textContent = fmText('copy_manual');
      }
    } else if (body.dataset.target === 'field') {
      const field = parent.document.getElementById(body.dataset.field);
      if (field) {
        field.value = path;
        field.dispatchEvent(new Event('input', {bubbles:true}));
        field.dispatchEvent(new Event('change', {bubbles:true}));
        parent.closewindow?.('window');
      }
    } else {
      parent.postMessage({type:'sps-media', path, name:button.dataset.name}, location.origin);
    }
  });
})();

})();
