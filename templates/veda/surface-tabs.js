(() => {
    'use strict';
    for (const root of document.querySelectorAll('[data-cms-surface-tabs]')) {
        const nav = root.querySelector(':scope > [role="tablist"]');
        if (!nav) continue;
        const buttons = Array.from(nav.querySelectorAll(':scope > [role="tab"]'));
        const panels = Array.from(root.querySelectorAll(':scope > [data-cms-surface-panel]'));
        if (!buttons.length || panels.length !== buttons.length ||
            buttons.some((button, i) => button.getAttribute('aria-controls') !== panels[i].id)) continue;
        function select(index, focus = false) {
            for (let i = 0; i < buttons.length; i++) {
                const active = i === index;
                buttons[i].setAttribute('aria-selected', String(active));
                buttons[i].tabIndex = active ? 0 : -1;
                panels[i].hidden = !active;
                panels[i].setAttribute('role', 'tabpanel');
                panels[i].setAttribute('aria-labelledby', buttons[i].id);
                panels[i].tabIndex = 0;
            }
            if (focus) buttons[index].focus();
        }
        buttons.forEach((button, index) => {
            button.addEventListener('click', () => select(index));
            button.addEventListener('keydown', (event) => {
                let next;
                switch (event.key) {
                    case 'ArrowRight': next = (index + 1) % buttons.length; break;
                    case 'ArrowLeft': next = (index + buttons.length - 1) % buttons.length; break;
                    case 'Home': next = 0; break;
                    case 'End': next = buttons.length - 1; break;
                    default: return;
                }
                event.preventDefault();
                select(next, true);
            });
        });
        select(0);
        nav.hidden = false;
    }
})();
