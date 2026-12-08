<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/traditional.php';

function mod_astro_calculations__yoga_conditions(array $chart,?array $rules=null): ?array {
    if($chart['profile']['id']!=='jyotish-natal'||$chart['profile']['zodiac']!=='sidereal') return null;
    $r=mod_astro_calculations__traditional_call('yoga_conditions',
        mod_astro_calculations__whole_sign_input($chart,$rules));
    // Preserve the existing application result: only the exchange row has pairs.
    $last=count($r['rows'])-1;
    if(($r['rows'][$last]['id']??null)!=='parivartana-base') throw new VedaAstroUnavailable('invalid_snapshot');
    $r['rows'][$last]['pairs']=$r['exchange_pairs'];unset($r['exchange_pairs']);
    return $r;
}
