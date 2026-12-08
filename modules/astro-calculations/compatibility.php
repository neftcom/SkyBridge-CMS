<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/traditional.php';

// Only authorized snapshot adaptation and old result shape remain here.
function mod_astro_calculations__ashtakuta(array $reference,array $other): array {
    $moon=static function(array $chart): array {
        $r=$chart['positions'][1]??null;
        if(!is_array($r)||($r['body']??null)!=='moon') throw new VedaAstroUnavailable('invalid_snapshot');
        return ['longitude'=>$r['longitude'],'sign'=>$r['sign'],'nakshatra'=>$r['nakshatra'],'pada'=>$r['pada']];
    };
    $r=mod_astro_calculations__traditional_call('ashtakuta',[
        'reference'=>$moon($reference),'other'=>$moon($other)]);
    $out=['state'=>$r['state'],'convention'=>$r['convention']];
    if($r['state']==='boundary-uncertain') return $out;
    if($r['state']!=='candidate'||count($r['moons'])!==2||count($r['directions'])!==2)
        throw new VedaAstroUnavailable('invalid_snapshot');
    return $out+['qualification'=>$r['qualification'],'reference_moon'=>$r['moons'][0],'other_moon'=>$r['moons'][1],
        'reference_as_a'=>$r['directions'][0],'other_as_a'=>$r['directions'][1]];
}
