(()=>{
const fmText = (()=>{const values=JSON.parse(globalThis.document?.documentElement?.dataset?.fmLocale||'{}');return key=>values[key]??key;})();
(() => {
  if (!globalThis.crypto?.subtle || !globalThis.fetch) return;
  async function signature(file, block, signal) {
    const manifest = new Uint8Array(32 * Math.ceil(file.size / block));
    for (let start = 0, i = 0; start < file.size; start += block, i += 32) {
      if (signal.aborted) throw new DOMException(fmText('pause'),'AbortError');
      const bytes = await file.slice(start, start + block).arrayBuffer();
      manifest.set(new Uint8Array(await crypto.subtle.digest('SHA-256', bytes)), i);
    }
    const sum = new Uint8Array(await crypto.subtle.digest('SHA-256', manifest));
    return Array.from(sum, n => n.toString(16).padStart(2,'0')).join('');
  }
  document.addEventListener('submit', async event => {
    if (event.defaultPrevented || !(event.target instanceof Element)) return;
    const form = event.target.closest('form[data-resume-folder]');
    const block = Number(form?.dataset.block);
    if (!form || !Number.isSafeInteger(block) || block<=0) return;
    event.preventDefault();
    if (form.dataset.busy) return;
    const input = form.querySelector('[type=file]');
    const submit = form.querySelector('[type=submit],button:not([type])');
    if (!input || !submit || input.disabled || submit.disabled) return;
    const files = Array.from(input.files);
    if (!files.length) return;
    form.dataset.busy = '1';
    input.disabled = submit.disabled = true;
    const controller = new AbortController();
    const pause = document.createElement('button'); pause.type = 'button'; pause.textContent = fmText('pause');
    pause.onclick = () => controller.abort();
    form.append(pause);
    let status = form.querySelector('output');
    if (!status) { status = document.createElement('output'); status.setAttribute('role','status'); form.append(status); }
    const limit = Number(form.dataset.limit);
    try {
      for (const file of files) {
        if (!file.size || (limit && file.size > limit)) throw Error(fmText('size_check')+' ' + file.name);
        status.textContent = fmText('checking_file')+' ' + file.name;
        const key = await signature(file, block, controller.signal);
        async function send(action, start) {
          const body = new FormData();
          for (const [k,v] of Object.entries({resume:action, name:file.name, folder:form.dataset.resumeFolder,
            size:file.size, signature:key, csrf:form.elements.csrf.value})) body.append(k,v);
          if (action === 'append') {
            body.append('offset',start); body.append('chunk',file.slice(start,start+block),'block');
          }
          const response = await fetch('/vid/upload.php',{method:'POST',body,credentials:'same-origin',signal:controller.signal});
          if (response.status === 403) throw Error(fmText('login_again'));
          const result = await response.json();
          if (!response.ok) throw Error(result.error || fmText('save_failed'));
          if (!Number.isInteger(result.offset) || result.offset < 0 || result.offset > file.size || typeof result.done!=='boolean'
              || (result.done!== (result.offset===file.size)) || (!result.done && result.offset%block!==0))
            throw Error(fmText('bad_response'));
          return result;
        }
        let result = await send('status');
        while (!result.done) {
          status.textContent = file.name + ' · ' + Math.floor(100 * result.offset / file.size) + '%';
          const previous=result.offset;
          result = await send('append', previous);
          if(!result.done && result.offset<=previous)throw Error(fmText('chunk_unconfirmed'));
        }
      }
      location.reload();
    } catch (error) {
      status.textContent = (controller.signal.aborted ? fmText('paused') : error instanceof TypeError ? fmText('connection_lost') : error.message) + ' '+fmText('resume_help');
    } finally { pause.remove(); input.disabled = submit.disabled = false; delete form.dataset.busy; }
  });
})();

})();
