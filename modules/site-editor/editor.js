(() => {
  for (const source of document.querySelectorAll('textarea.editor, textarea#editor, textarea[name=content], textarea[name=prev_content]')) {
    if (source.dataset.spsEditor) continue;
    source.dataset.spsEditor = '1';
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = 'Визуальное редактирование';
    const frame = document.createElement('iframe');
    frame.title = 'Содержимое страницы';
    frame.setAttribute('sandbox', 'allow-same-origin');
    frame.style.cssText = 'width:100%;min-height:300px;border:1px solid #aaa;background:white';
    frame.hidden = true;
    source.after(button, frame);
    let changed = false;
    function sync() {
      if (!frame.hidden && changed && frame.contentDocument.body) source.value = frame.contentDocument.body.innerHTML;
    }
    button.onclick = () => {
      if (frame.hidden) {
        changed = false;
        frame.onload = () => {
          const body = frame.contentDocument.body;
          body.contentEditable = 'true';
          body.addEventListener('input', () => { changed = true; sync(); });
          body.focus();
        };
        frame.srcdoc = '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src &#39;none&#39;; img-src &#39;self&#39; data:; style-src &#39;unsafe-inline&#39;; form-action &#39;none&#39;"><body>' + source.value;
        source.hidden = true;
        frame.hidden = false;
        button.textContent = 'Редактировать HTML';
      } else {
        sync();
        frame.hidden = true;
        source.hidden = false;
        button.textContent = 'Визуальное редактирование';
      }
    };
    source.form?.addEventListener('submit', sync);
  }
})();
