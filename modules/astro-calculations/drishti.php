<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/traditional.php';

function mod_astro_calculations__graha_drishti(array $chart,?array $rules=null): ?array {
    if($chart['profile']['zodiac']!=='sidereal') return null;
    return mod_astro_calculations__traditional_call('graha_drishti',
        mod_astro_calculations__whole_sign_input($chart,$rules));
}
