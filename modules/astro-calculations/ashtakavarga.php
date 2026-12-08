<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/traditional.php';

// Profile and validated chart adaptation only; all arithmetic belongs to astrology.
function mod_astro_calculations__ashtakavarga(array $chart,?array $rules=null): ?array {
    if($chart['profile']['id']!=='jyotish-natal'||$chart['profile']['zodiac']!=='sidereal') return null;
    return mod_astro_calculations__traditional_call('ashtakavarga_raw',
        mod_astro_calculations__whole_sign_input($chart,$rules));
}
