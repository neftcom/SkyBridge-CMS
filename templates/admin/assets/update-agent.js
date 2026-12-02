(() => {
    const panel = document.querySelector('[data-update-agent]');
    if (!panel) return;
    const message = panel.querySelector('[data-agent-message]');
    const form = document.querySelector('[data-agent-apply]');
    const busy = new Set(['queued','preparing','quiescing','backup','switching','migrating','starting','committed','reverting','restored']);
    let polling = false;
    function lock() {
        document.querySelectorAll('.update-panel button').forEach(button => { button.disabled = true; });
    }
    function render(status) {
        if (typeof status.message !== 'string') return;
        message.textContent = status.message + (status.build > 0 ? ' · ' + status.build : '');
    }
    function unavailable(response) {
        if (![401,403,404].includes(response.status)) return false;
        // The protected endpoint is no longer available to this browser. The
        // server-side transaction continues independently; never replay apply.
        location.replace('/');
        return true;
    }
    async function poll() {
        if (polling) return;
        polling = true;
        try {
            const response = await fetch('/vid/update.php?agent-status=1', {cache:'no-store', credentials:'same-origin', headers:{Accept:'application/json'}});
            if (unavailable(response)) return;
            if (response.ok && response.headers.get('content-type')?.includes('application/json')) {
                const status = await response.json();render(status);
                if (!status.busy && status.phase !== 'offline') { location.reload(); return; }
            }
        } catch (_) { /* FPM is deliberately stopped; the server journal survives. */ }
        polling = false;setTimeout(poll, 2500);
    }
    if (busy.has(panel.dataset.phase)) { lock();poll(); }
    if (form) form.addEventListener('submit', async event => {
        event.preventDefault();
        const body = new FormData(form);body.set('release','apply_agent');body.set('ajax','1');
        form.elements.password.value = '';lock();message.textContent = panel.dataset.wait;
        try {
            const response = await fetch(form.action,{method:'POST',body,credentials:'same-origin',headers:{Accept:'application/json'}});
            if (unavailable(response)) return;
            if (response.headers.get('content-type')?.includes('application/json')) {
                const status = await response.json();
                if (typeof status.error === 'string') { message.textContent = status.error; document.querySelectorAll('.update-panel button').forEach(button => {button.disabled=false;}); return; }
                render(status);
            }
        } catch (_) { /* An accepted request may stop FPM before the reply arrives. */ }
        poll();
    });
})();
