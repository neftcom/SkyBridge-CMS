(() => {
  const fields = 'textarea.editor, textarea#editor, textarea[name=content], textarea[name=prev_content]';
  for (const source of document.querySelectorAll(fields)) {
    if (source.dataset.spsEditor) continue;
    source.dataset.spsEditor = '1';

    const toolbar = document.createElement('div');
    toolbar.setAttribute('role', 'group');
    toolbar.setAttribute('aria-label', 'Оформление текста');
    const frame = document.createElement('iframe');
    frame.title = 'Содержимое страницы';
    frame.setAttribute('sandbox', 'allow-same-origin');
    frame.style.cssText = 'width:100%;min-height:300px;border:1px solid #aaa;background:white';
    frame.hidden = true;
    const mode = document.createElement('button');
    mode.type = 'button';
    source.before(mode, toolbar);
    source.after(frame);
    let changed = false;
    let savedRange = null;
    function sync() {
      if (!frame.hidden && changed && frame.contentDocument.body)
        source.value = frame.contentDocument.body.innerHTML;
    }
    function toggle() {
      if (!frame.hidden) {
        sync();
        frame.hidden = toolbar.hidden = true;
        source.hidden = false;
        mode.textContent = 'Визуальное редактирование';
        return;
      }
      changed = false;
      savedRange = null;
      frame.onload = () => {
        const doc = frame.contentDocument;
        const body = doc.body;
        body.contentEditable = 'true';
        body.addEventListener('input', () => { changed = true; sync(); });
        doc.addEventListener('selectionchange', () => {
          const sel = doc.getSelection();
          if (sel.rangeCount && body.contains(sel.anchorNode) && body.contains(sel.focusNode))
            savedRange = sel.getRangeAt(0).cloneRange();
        });
      };
      frame.srcdoc = '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src &#39;none&#39;; img-src &#39;self&#39; data:; style-src &#39;unsafe-inline&#39;; form-action &#39;none&#39;"><body>' + source.value;
      source.hidden = true;
      frame.hidden = toolbar.hidden = false;
      mode.textContent = 'Редактировать HTML';
    }
    function address(value, image) {
      if (!value || !value.trim()) return null;
      try {
        const url = new URL(value.trim(), location.origin);
        if (image) return url.origin === location.origin && url.pathname.startsWith('/files/') ? url.pathname + url.search : null;
        if (['https:', 'http:', 'mailto:', 'tel:'].includes(url.protocol)) return url.href;
      } catch {}
      return null;
    }
    function insert(kind) {
      const doc = frame.contentDocument;
      if (!doc.body.isContentEditable) return;
      const range = savedRange || doc.createRange();
      if (!savedRange) { range.selectNodeContents(doc.body); range.collapse(false); }
      const selected = range.toString();
      const node = doc.createElement(kind);
      // Blocks replace the selected top-level paragraphs so headings and lists stay valid HTML.
      if (kind === 'ul' || kind === 'h2') {
        const blocks = [...doc.body.childNodes].filter(child => range.intersectsNode(child));
        const plainBlocks = blocks.length && blocks.every(child => child.nodeType === 1 && /^(P|H[1-6]|DIV)$/.test(child.tagName)
          && !child.querySelector('p,div,table,ul,ol,h1,h2,h3,h4,h5,h6'));
        if (plainBlocks) {
          const fragment = doc.createDocumentFragment();
          if (kind === 'ul') fragment.append(node);
          for (const block of blocks) {
            const item = doc.createElement(kind === 'ul' ? 'li' : 'h2');
            item.append(...block.childNodes);
            if (kind === 'ul') node.append(item); else fragment.append(item);
          }
          const last = fragment.lastChild;
          blocks[0].before(fragment);
          for (const block of blocks) block.remove();
          range.setStartAfter(last);
          range.collapse(true);
          finish(doc, range);
          return;
        }
        if (blocks.some(child => child.nodeType === 1 && child.tagName !== 'BR')) {
          window.alert('Для заголовка или списка выберите обычный абзац.');
          return;
        }
      }
      if (kind === 'a' || kind === 'img') {
        const image = kind === 'img';
        const raw = window.prompt(image ? 'Путь к изображению в /files/' : 'Адрес ссылки');
        if (raw === null) return;
        const url = address(raw, image);
        if (!url) { window.alert('Проверьте адрес.'); return; }
        if (image) {
          const alt = window.prompt('Описание изображения', selected);
          if (alt === null) return;
          node.src = url;
          node.alt = alt;
        } else {
          node.href = url;
          const label = selected || window.prompt('Текст ссылки', raw);
          if (!label) return;
          node.textContent = label;
        }
      } else if (kind === 'ul') {
        const list = selected || window.prompt('Текст первого пункта');
        if (!list) return;
        for (const line of list.split(/\r?\n/).filter(Boolean)) {
          const item = doc.createElement('li');
          item.textContent = line;
          node.append(item);
        }
      } else {
        if (range.collapsed) {
          const label = window.prompt(kind === 'h2' ? 'Текст заголовка' : 'Текст для оформления');
          if (!label) return;
          node.textContent = label;
        } else {
          node.append(range.extractContents());
        }
      }
      range.deleteContents();
      range.insertNode(node);
      range.setStartAfter(node);
      range.collapse(true);
      finish(doc, range);
    }
    function finish(doc, range) {
      doc.body.focus();
      const sel = doc.getSelection();
      sel.removeAllRanges();
      sel.addRange(range);
      savedRange = range.cloneRange();
      changed = true;
      sync();
    }
    for (const [kind, label] of [['h2','Заголовок'],['strong','Полужирный'],['em','Курсив'],['ul','Список'],['a','Ссылка'],['img','Фото']]) {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = label;
      button.addEventListener('mousedown', e => e.preventDefault());
      button.addEventListener('click', () => insert(kind));
      toolbar.append(button);
    }
    mode.textContent = 'Визуальное редактирование';
    toolbar.hidden = true;
    mode.addEventListener('click', toggle);
    source.form?.addEventListener('submit', sync);
    // Keep embedded templates in source mode. Ordinary editorial text opens for typing.
    if (!/<(?:script|style|html)\b|<\?/i.test(source.value)) toggle();
  }
})();
