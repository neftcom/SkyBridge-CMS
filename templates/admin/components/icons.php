<?php
// SPDX-License-Identifier: MIT
// Deployment-owned monochrome outline icon set. All paths are fixed; labels
// belong to the native interactive element, never to the decorative SVG.
function cms_admin_icon_catalog(): array {
    return [
        'menu'=>'<path d="M3 5h18v14H3zM10 5v14M5.5 9h2M5.5 12h2"/>',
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
        'minus'=>'<path d="M5 12h14"/>',
        'target'=>'<circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/>',
        'pin'=>'<path d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1 1 14 0Z"/><circle cx="12" cy="10" r="2"/>',
        'plane-horizontal'=>'<ellipse cx="12" cy="12" rx="10" ry="4"/><path d="M12 4v16"/>',
        'plane-meridian'=>'<circle cx="12" cy="12" r="9"/><path d="M12 2v20M7 12h10"/>',
        'plane-vertical'=>'<ellipse cx="12" cy="12" rx="4" ry="10"/><path d="M2 12h20"/>',
        'plane-oblique'=>'<path d="m2 16 7-11 13 3-7 11Z M5 18 19 6"/>',
        'gradient'=>'<path d="m3 17 6-7 4 2 7-8m-6 0h6v6M3 21h18"/>',
        'sun'=>'<circle cx="12" cy="12" r="4"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2"/>',
        'profile'=>'<path d="M3 3v17h18M4 16l5-7 4 4 3-7 5 9"/>',
        'layers'=>'<path d="m12 3 10 5-10 5L2 8l10-5ZM2 12l10 5 10-5M2 16l10 5 10-5"/>',
        'map'=>'<path d="m3 5 6-2 6 2 6-2v16l-6 2-6-2-6 2V5ZM9 3v16m6-14v16"/>',
        'play'=>'<path d="m8 4 12 8-12 8V4Z"/>',
        'pause'=>'<path d="M8 5v14M16 5v14"/>',
        'step-back'=>'<path d="M5 5v14m14-14L8 12l11 7V5Z"/>',
        'step-forward'=>'<path d="M19 5v14M5 5l11 7-11 7V5Z"/>',
        'check'=>'<path d="m5 12 4 4L19 6"/>',
        'save'=>'<path d="M5 3h12l4 4v14H3V3h2Z M7 3v6h9V3 M7 21v-8h10v8"/>',
        'eye'=>'<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'=>'<path d="m3 3 18 18M10 5.2c.7-.1 1.3-.2 2-.2 6 0 10 7 10 7a21 21 0 0 1-3.1 3.8M6.2 6.2A23 23 0 0 0 2 12s4 7 10 7c1.3 0 2.5-.3 3.6-.8M9 9a4 4 0 0 0 6 6"/>',
        'trash'=>'<path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/>',
        'back'=>'<path d="m12 5-7 7 7 7M5 12h14"/>',
        'external'=>'<path d="M14 4h6v6M20 4l-9 9M10 4H4v16h16v-6"/>',
        'logout'=>'<path d="M10 4H4v16h6M10 12h11m-4-4 4 4-4 4"/>',
        'power'=>'<path d="M12 2v10M6.4 5.6a8 8 0 1 0 11.2 0"/>',
        'edit'=>'<path d="M12 20H5V5h8M16 4l4 4M10 14l-1 4 4-1 8-8-4-4z"/>',
        'copy'=>'<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5H4v12h4"/>',
        'up'=>'<path d="M12 19V5m-6 6 6-6 6 6"/>',
        'down'=>'<path d="M12 5v14m-6-6 6 6 6-6"/>',
        'right'=>'<path d="M5 12h14m-6-6 6 6-6 6"/>',
        'star'=>'<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9Z"/>',
        'close'=>'<path d="m6 6 12 12M18 6 6 18"/>',
        'search'=>'<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>',
        'refresh'=>'<path d="M20 5v5h-5M4 19v-5h5M4 10a8 8 0 0 1 14-4l2 4M20 14a8 8 0 0 1-14 4l-2-4"/>',
        'download'=>'<path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>',
        'upload'=>'<path d="M12 15V3m-5 5 5-5 5 5M4 16v5h16v-5"/>',
        'history'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l4 2"/>',
        'preview'=>'<rect x="3" y="4" width="18" height="13" rx="1"/><path d="M8 21h8M12 17v4"/>',
        'tree'=>'<path d="M5 3v14h5M5 9h5M10 6h10v6H10zM10 14h10v6H10z"/>',
        'lock'=>'<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/>'
    ];
}
function cms_admin_icon_id(string $name): string {
    $name=['delete'=>'trash','left'=>'back'][$name]??$name;
    if (!isset(cms_admin_icon_catalog()[$name])) throw new InvalidArgumentException('Unknown administration icon.');
    return $name;
}
function cms_admin_icon(string $name): string {
    $paths=cms_admin_icon_catalog();$name=cms_admin_icon_id($name);
    return '<svg class="cms-icon" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$paths[$name].'</svg>';
}
function cms_admin_icon_control(string $icon,string $label,string $class='cms-icon-action'): string {
    cms_admin_icon_id($icon);
    if (!in_array($class,['cms-icon-action','sps-icon-action'],true)) throw new InvalidArgumentException('Unknown icon control style.');
    $h=htmlspecialchars($label,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    return ' class="'.$class.'" data-icon="'.htmlspecialchars($icon,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'" title="'.$h.'" aria-label="'.$h.'"';
}
