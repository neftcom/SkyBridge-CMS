// Start on the latest message without moving keyboard focus or overriding a
// direct message-search link. All forms remain ordinary server-checked POSTs.
for(const layout of document.querySelectorAll('.cms-chat-layout[data-chat-latest="1"]')) {
    if(location.hash.startsWith('#chat-')) continue;
    const history=layout.querySelector('.cms-chat-history');
    if(history) history.scrollTop=history.scrollHeight;
}
