// Start on the latest message without moving keyboard focus or overriding a
// direct message-search link. All forms remain ordinary server-checked POSTs.
for(const layout of document.querySelectorAll('.cms-chat-layout[data-chat-latest="1"]')) {
    if(location.hash.startsWith('#chat-')) continue;
    const history=layout.querySelector('.cms-chat-history');
    if(history) history.scrollTop=history.scrollHeight;
}

// Keep the composer intact until the server confirms the exact append. A
// network failure is ambiguous: do not auto-resend or replace the nonce.
// No message, consent, session token or request ID enters browser storage.
// Only a confirmed append receipt can release the draft; the return target
// is independently constrained to the current HTTPS site.
function cmsChatReceiptTarget(receipt,base) {
    if(receipt?.accepted===false) return null;
    if(receipt?.accepted!==true||!Number.isSafeInteger(receipt.message_id)||receipt.message_id<1||typeof receipt.return_url!=='string') throw new Error('Invalid receipt');
    const current=new URL(base),target=new URL(receipt.return_url,current);
    if(current.protocol!=='https:'||target.origin!==current.origin||target.username||target.password) throw new Error('Invalid return URL');
    return target;
}
const drafts = new Set();
let leaving = false;
for(const form of document.querySelectorAll('.cms-chat-compose-form')) {
    const input=form.elements.namedItem('question');
    const status=form.querySelector('.cms-chat-send-status');
    if(!input||!status) continue;
    let pending=false;
    const dirty=()=>input.value.trim()!=='';
    const track=()=>{if(dirty()) drafts.add(form);else drafts.delete(form);};
    input.addEventListener('input',track);track();
    const note=(message)=>{status.textContent=message;status.hidden=false;};
    form.addEventListener('submit',async event=>{
        if(!window.fetch||!window.FormData) return;
        event.preventDefault();
        if(pending||!form.reportValidity()) return;
        const body=new FormData(form);body.set('chat_response','json');
        const enabled=[...form.elements].filter(control=>!control.disabled);
        pending=true;form.setAttribute('aria-busy','true');for(const control of enabled) control.disabled=true;
        note(form.dataset.chatSending);
        try {
            const response=await fetch(form.action,{method:'POST',body,credentials:'same-origin',cache:'no-store',redirect:'error',headers:{Accept:'application/json'}});
            if(!response.ok||!response.headers.get('content-type')?.includes('application/json')) throw new Error('Unconfirmed append');
            const receipt=await response.json();
            const target=cmsChatReceiptTarget(receipt,location.href);
            if(target!==null) {
                drafts.delete(form);input.value='';
                // Other chat composers on the same page still retain their
                // unsaved text; the normal beforeunload guard remains active.
                leaving=drafts.size===0;
                if(target.pathname===location.pathname&&target.search===location.search) {
                    if(target.hash!==location.hash) location.hash=target.hash;
                    location.reload();
                } else location.assign(target.href);
                return;
            }
            note(form.dataset.chatUnsaved);
        } catch(error) {note(form.dataset.chatUncertain);}
        finally {pending=false;form.removeAttribute('aria-busy');for(const control of enabled) control.disabled=false;}
    });
}
window.addEventListener('beforeunload',event=>{
    if(!leaving&&drafts.size){event.preventDefault();event.returnValue='';}
});
