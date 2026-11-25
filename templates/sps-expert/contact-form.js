(() => {
  const form = document.querySelector('.sps-contact-form');
  const button = form.querySelector('button'), output = form.querySelector('output');
  const messages = JSON.parse(output.dataset.messages);
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (button.disabled) return;
    button.disabled = true; output.textContent = 'Отправляем…';
    try {
      const response = await fetch(form.action, {method:'POST',headers:{Accept:'application/json'},body:new FormData(form)});
      const result = await response.json();
      output.textContent = messages[result.ok] || messages.M;
      if (result.ok === 'A' || result.ok === 'S') form.elements.your_comment.value = '';
    } catch { output.textContent = 'Не удалось подтвердить прием обращения.'; }
    finally { button.disabled = false; }
  });
})();
