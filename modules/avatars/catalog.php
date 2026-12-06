<?php
// SPDX-License-Identifier: MIT
// Original, static monochrome artwork. No profile text, external resources,
// fonts, user markup or remotely supplied SVG enters the glyph catalog.
require_once __DIR__.'/planets.php';
function cms_avatars_glyphs(): array {
    return [
        'male'=>'<path fill="currentColor" stroke="none" d="M16 5c-5 0-7 3-7 7l1 3 2-4c3 2 6 1 8-1l2 5 1-3c0-4-2-7-7-7zM5 26c0-5 5-9 11-9s11 4 11 9v1H5z"/><path d="M11 12v2a5 5 0 0 0 10 0v-2"/>',
        'female'=>'<path fill="currentColor" stroke="none" d="M16 5c-5 0-8 4-8 9 0 3-1 5-3 7 3 1 6 0 8-1-2-1-3-3-3-6v-2c4 0 7-2 8-4 0 3 2 4 4 4v2c0 3-1 5-3 6 2 1 5 2 8 1-2-2-3-4-3-7 0-5-3-9-8-9zM5 27c1-5 5-8 8-8l3 4 3-4c3 0 7 3 8 8z"/><path d="M11 13v1a5 5 0 0 0 10 0v-1"/>',
        '1900'=>'<circle cx="16" cy="18" r="9"/><path d="M16 13v5l4 2M14 6h4v3h-4z"/>',
        '1910'=>'<rect x="8" y="6" width="16" height="18" rx="3"/><path d="M8 16h16M12 9h8v4h-8zM10 24l-3 3m15-3 3 3"/><circle cx="12" cy="20" r="1"/><circle cx="20" cy="20" r="1"/>',
        '1920'=>'<path d="M5 12l18-6v14L5 14zM13 16v8m-7 2h20m-7-15v5"/><circle cx="8" cy="13" r="2"/>',
        '1930'=>'<rect x="12" y="5" width="8" height="15" rx="4"/><path d="M9 15v2a7 7 0 0 0 14 0v-2M16 24v4m-5 0h10M13 10h6m-6 4h6"/>',
        '1940'=>'<path d="M7 10c6-5 12-5 18 0v4h-6v-3h-6v3H7zM9 17h14l3 9H6z"/><circle cx="16" cy="21" r="3"/>',
        '1950'=>'<rect x="5" y="10" width="22" height="15" rx="3"/><rect x="8" y="13" width="13" height="9" rx="2"/><path d="m11 5 5 5 5-5m3 9h1m-1 5h1"/>',
        '1960'=>'<rect x="5" y="11" width="22" height="15" rx="3"/><path d="m9 11 13-6M9 16h8m-8 4h8m-8 3h8"/><circle cx="22" cy="18" r="3"/>',
        '1970'=>'<circle cx="15" cy="15" r="10"/><circle cx="15" cy="9" r="2.5"/><circle cx="21" cy="15" r="2.5"/><circle cx="15" cy="21" r="2.5"/><circle cx="9" cy="15" r="2.5"/><path d="M21 25h6"/>',
        '1980'=>'<rect x="5" y="9" width="22" height="15" rx="2"/><rect x="8" y="12" width="16" height="6" rx="2"/><circle cx="11" cy="15" r="1.5"/><circle cx="21" cy="15" r="1.5"/><path d="M10 24l2-4h8l2 4"/>',
        '1990'=>'<rect x="7" y="5" width="18" height="15" rx="2"/><path d="M16 20v3"/><rect x="5" y="23" width="22" height="4" rx="1"/><path d="M9 25h7m7 0h1"/>',
        '2000'=>'<rect x="7" y="7" width="18" height="15" rx="2"/><path d="M7 22l-3 4h24l-3-4M13 24h6"/>',
        '2010'=>'<rect x="10" y="4" width="12" height="24" rx="3"/><path d="M14 7h4m-3 18h2"/>',
        '2020'=>'<path d="M9 24a6 6 0 1 1 1-12 8 8 0 0 1 15 3 4.5 4.5 0 0 1-1 9z"/>',
        'earlier'=>'<circle cx="16" cy="16" r="10"/><path d="M16 9v7l5 3"/>',
        'silent'=>'<path d="M16 10c-4-4-8-4-12-3v17c5-1 9 0 12 3 3-3 7-4 12-3V7c-4-1-8-1-12 3zm0 0v17"/>',
        'boomers'=>'<rect x="4" y="12" width="10" height="10" rx="4"/><rect x="18" y="12" width="10" height="10" rx="4"/><path d="M14 15h4M3 11l2 2m24-2-2 2"/>',
        'gen-x'=>'<rect x="5" y="11" width="22" height="16" rx="3"/><path d="M11 11V8a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v3M5 17h22m-13-1h4v4h-4z"/>',
        'millennials'=>'<path d="M6 17v-2a10 10 0 0 1 20 0v2"/><rect x="5" y="16" width="5" height="11" rx="2"/><rect x="22" y="16" width="5" height="11" rx="2"/>',
        'gen-z'=>'<path d="M10 10h12c4 0 6 5 6 10 0 5-4 6-7 2l-2-2h-6l-2 2c-3 4-7 3-7-2 0-5 2-10 6-10zM9 14v6m-3-3h6"/><circle cx="22" cy="14" r="1"/><circle cx="25" cy="17" r="1"/><circle cx="19" cy="17" r="1"/><circle cx="22" cy="20" r="1"/>',
        'alpha'=>'<path d="m3 13 13-6 13 6-13 6zM9 16v7c4 4 10 4 14 0v-7m5-2v10"/>',
        'aries'=>'<path d="M16 26V15C16 1 3 5 7 14m9 1C16 1 29 5 25 14"/>',
        'taurus'=>'<circle cx="16" cy="19" r="7"/><path d="M9 6c0 8 14 8 14 0"/>',
        'gemini'=>'<path d="M7 6c5 4 13 4 18 0M7 26c5-4 13-4 18 0M11 8v16M21 8v16"/>',
        'cancer'=>'<circle cx="10" cy="12" r="4"/><circle cx="22" cy="20" r="4"/><path d="M6 11c5-8 15-8 21-4m-1 14c-5 8-15 8-21 4"/>',
        'leo'=>'<circle cx="9" cy="21" r="4"/><path d="M9 17c-4-15 18-15 13-1-4 10 0 13 5 7"/>',
        'virgo'=>'<path d="M5 8c5-2 5 5 5 8v9M10 10c5-5 7-1 7 4v11m0-15c6-5 8 0 7 6l-2 6c-2 5-4 6-7 5m9-13c7-3 5 9-5 10"/>',
        'libra'=>'<path d="M5 22h7a6 6 0 1 1 8 0h7M5 27h22"/>',
        'scorpio'=>'<path d="M4 8c5-2 5 5 5 8v9M9 10c5-5 7-1 7 4v11m0-15c5-5 7-1 7 4v6c0 7 4 6 6 1m-5 0h5v5"/>',
        'sagittarius'=>'<path d="M6 26 26 6m-9 0h9v9M10 14l8 8"/>',
        'capricorn'=>'<path d="M5 8c5-2 5 4 5 8v9M10 10c6-7 9-2 8 6s5 12 9 6c5-8-8-12-8-2 0 6-5 8-9 7"/>',
        'aquarius'=>'<path d="m4 12 4-4 4 4 4-4 4 4 4-4 4 4M4 22l4-4 4 4 4-4 4 4 4-4 4 4"/>',
        'pisces'=>'<path d="M8 5c8 7 8 15 0 22M24 5c-8 7-8 15 0 22M6 16h20"/>'
    ]+array_column(cms_avatars_planets(),'glyph','key');
}
function cms_avatars_svg(string $key): ?string {
    $glyph=cms_avatars_glyphs()[$key]??null;
    if ($glyph===null&&preg_match('/^decade-([0-9]{1,4})$/D',$key,$m)) {
        $year=(int)$m[1];
        if ($year%10!==0||$year>(int)gmdate('Y')) return null;
        $glyph='<text x="16" y="18" font-size="8" text-anchor="middle" fill="currentColor" stroke="none" font-family="sans-serif">'.$year.'</text>';
    }
    if ($glyph===null) return null;
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="16" fill="#f0f1f2"/><g fill="none" color="#666b73" stroke="#666b73" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round">'.$glyph.'</g></svg>';
}
