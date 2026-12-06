<?php
// SPDX-License-Identifier: MIT
// The seven traditional rulers of civil weekdays, not an ephemeris.
// One ordered catalogue supplies the deterministic selector, glyphs and previews.
function cms_avatars_planets(): array {
    return [
        1=>['key'=>'planet_moon','glyph'=>'<path d="M20 5.5A11 11 0 1 0 26 22.5A10 10 0 0 1 20 5.5Z"/>'],
        2=>['key'=>'planet_mars','glyph'=>'<circle cx="13" cy="19" r="6.5"/><path d="M17.6 14.4 25 7M19 7h6v6"/>'],
        3=>['key'=>'planet_mercury','glyph'=>'<circle cx="16" cy="14" r="5.5"/><path d="M10.5 4c0 3 2.5 4.5 5.5 4.5S21.5 7 21.5 4M16 19.5v8M12 24h8"/>'],
        4=>['key'=>'planet_jupiter','glyph'=>'<path d="M8 9c6-7 12-1 6 6l-7 6h18M20 6v21"/>'],
        5=>['key'=>'planet_venus','glyph'=>'<circle cx="16" cy="12" r="6.5"/><path d="M16 18.5v9M11.5 24h9"/>'],
        6=>['key'=>'planet_saturn','glyph'=>'<path d="M11 5v22M6 10h10M11 15c3-5 10-5 10 1 0 3-4 6-4 8 0 2 2 3 5 1"/>'],
        7=>['key'=>'planet_sun','glyph'=>'<circle cx="16" cy="16" r="9"/><circle cx="16" cy="16" r="1.7" fill="currentColor" stroke="none"/>']
    ];
}
function cms_avatars_planet_key(string $date): ?string {
    // The calling account model already validates the civil birthday.
    // UTC here only fixes parsing; no timezone conversion of the date occurs.
    $day=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC'));
    if ($day===false||$day->format('Y-m-d')!==$date) return null;
    return cms_avatars_planets()[(int)$day->format('N')]['key']??null;
}
