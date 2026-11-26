(() => {
  const form = document.querySelector('.sps-contact-form');
  const button = form?.querySelector('button[type="submit"]'), output = form?.querySelector('output');
  const comment = form?.elements.namedItem('your_comment');
  if (!form || !button || !output || !comment) return;
  let messages;
  try { messages = JSON.parse(output.dataset.messages); } catch { return; }
  if (!messages || typeof messages.M !== 'string') return;
  form.addEventListener('submit', async event => {
    if (event.defaultPrevented) return;
    event.preventDefault();
    if (button.disabled) return;
    const sentComment = comment.value;
    const body = new FormData(form);
    button.disabled = true; form.setAttribute('aria-busy','true'); output.textContent = 'Отправляем…';
    try {
      const response = await fetch(form.action, {method:'POST',headers:{Accept:'application/json'},body});
      const result = await response.json();
      const code = result?.ok;
      output.textContent = typeof code === 'string' && Object.hasOwn(messages,code) ? messages[code] : messages.M;
      // Do not discard a new message typed while the preceding one is sent.
      if ((code === 'A' || code === 'S') && comment.value === sentComment) comment.value = '';
    } catch { output.textContent = 'Не удалось подтвердить прием обращения.'; }
    finally { button.disabled = false; form.removeAttribute('aria-busy'); }
  });
})();
