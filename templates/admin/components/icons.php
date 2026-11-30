<?php
// SPDX-License-Identifier: MIT
// Deployment-owned monochrome outline icon set. All paths are fixed; labels
// belong to the native interactive element, never to the decorative SVG.
function cms_admin_icon(string $name): string {
    $paths=[
        'home'=>'<path d="m3 11 9-8 9 8M6 10v11h12V10M10 21v-7h4v7"/>',
        'pages'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M4 8h16M9 8v13"/>',
        'public'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
        'users'=>'<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 4v2"/>',
        'files'=>'<path d="M3 7V5a2 2 0 0 1 2-2h5l3 3h6a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/>',
        'ai'=>'<path d="M12 3 14.5 9.5 21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5L12 3ZM19 3v4m-2-2h4"/>',
        'extension'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M17.5 14v7M14 17.5h7"/>',
        'web'=>'<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c5 5 5 13 0 18M12 3c-5 5-5 13 0 18"/>',
        'setting'=>'<path d="m10 3-.8 2.8-2 .9L4.6 5.3 2.8 8.4l2 2.1v2.9l-2 2.2 1.8 3.1 2.6-1.4 2 .9L10 21h4l.8-2.8 2-.9 2.6 1.4 1.8-3.1-2-2.2v-2.9l2-2.1-1.8-3.1-2.6 1.4-2-.9L14 3Z"/><circle cx="12" cy="12" r="3"/>',
        'plus'=>'<path d="M12 5v14M5 12h14"/>',
        'check'=>'<path d="m5 12 4 4L19 6"/>',
        'save'=>'<path d="M5 3h12l4 4v14H3V3h2Z M7 3v6h9V3 M7 21v-8h10v8"/>',
        'eye'=>'<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'=>'<path d="m3 3 18 18M10 5.2c.7-.1 1.3-.2 2-.2 6 0 10 7 10 7a21 21 0 0 1-3.1 3.8M6.2 6.2A23 23 0 0 0 2 12s4 7 10 7c1.3 0 2.5-.3 3.6-.8M9 9a4 4 0 0 0 6 6"/>',
        'trash'=>'<path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/>',
        'back'=>'<path d="m12 5-7 7 7 7M5 12h14"/>',
        'external'=>'<path d="M14 4h6v6M20 4l-9 9M10 4H4v16h16v-6"/>',
        'logout'=>'<path d="M10 4H4v16h6M10 12h11m-4-4 4 4-4 4"/>'
    ];
    if (!isset($paths[$name])) throw new InvalidArgumentException('Unknown administration icon.');
    return '<svg class="cms-icon" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$paths[$name].'</svg>';
}
function cms_admin_icon_control(string $icon,string $label): string {
    $h=htmlspecialchars($label,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    return ' class="cms-icon-action" data-icon="'.htmlspecialchars($icon,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'" title="'.$h.'" aria-label="'.$h.'"';
}
