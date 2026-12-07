<?php
// SPDX-License-Identifier: MIT
// The seven traditional rulers of civil weekdays, not an ephemeris.
// One ordered catalogue supplies the deterministic selector and preview keys.
function cms_avatars_planets(): array {
    return [
        1=>['key'=>'planet_moon'],
        2=>['key'=>'planet_mars'],
        3=>['key'=>'planet_mercury'],
        4=>['key'=>'planet_jupiter'],
        5=>['key'=>'planet_venus'],
        6=>['key'=>'planet_saturn'],
        7=>['key'=>'planet_sun']
    ];
}
function cms_avatars_planet_key(string $date): ?string {
    // The calling account model already validates the civil birthday.
    // UTC here only fixes parsing; no timezone conversion of the date occurs.
    $day=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC'));
    if ($day===false||$day->format('Y-m-d')!==$date) return null;
    return cms_avatars_planets()[(int)$day->format('N')]['key']??null;
}
