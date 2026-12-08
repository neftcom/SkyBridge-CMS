<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/events.php';
// A fixed context around the selected instant, not an arbitrary global
// range: at least two neighboring lunations on each side under the
// supported candidate astronomy. No duplicated ephemeris or house calls.
function mod_astro_calculations__month_window(array $input,VedaAstroAngularProvider $provider): array {
    $anchor=mod_astro_calculations__event_time($input['anchor_utc']??null);
    if ((int)substr($input['anchor_utc'],0,4)<1601||(int)substr($input['anchor_utc'],0,4)>2399)
        throw new VedaAstroInput('invalid_event_time');
    $profile=mod_astro_calculations__profile(['profile'=>'jyotish-natal','ayanamsa'=>$input['ayanamsa']??null]);
    $start=$anchor-70*86400;$end=$anchor+70*86400;
    $cache=[];
    $point=static function(int $utc)use(&$cache,$provider,$profile): array {
        if (!isset($cache[$utc])) {
            if(count($cache)>=4096) throw new VedaAstroUnavailable('event_budget');
            $p=mod_astro_calculations__angular_point($provider,$utc,$profile,['sun','moon']);
            $cache[$utc]=['sun'=>$p['sun']['longitude'],'phase'=>mod_astro_calculations__angle($p['moon']['longitude']-$p['sun']['longitude'])];
        }
        return $cache[$utc];
    };
    $targets=[];for($i=0;$i<12;++$i) $targets['s'.($i+1)]=$i*30.0;
    $phases=[];$ingresses=[];
    for($left=$start;$left<$end;$left=$right) {
        $right=min($left+28*86400,$end);
        $p=mod_astro_calculations__angular_crossings(static fn(int $t):float=>$point($t)['phase'],$left,$right,['new-moon'=>0.0,'full-moon'=>180.0]);
        $s=mod_astro_calculations__angular_crossings(static fn(int $t):float=>$point($t)['sun'],$left,$right,$targets);
        foreach($p['events'] as $r) {
            if($r['direction']!=='increasing') throw new VedaAstroUnavailable('event_unwrap');
            $a=mod_astro_calculations__event_time($r['from_utc']);$b=mod_astro_calculations__event_time($r['to_utc']);
            $phases[]=['kind'=>$r['target'],'from_utc'=>$r['from_utc'],'to_utc'=>$r['to_utc'],
                'solar_sign_from'=>mod_astro_calculations__sign($point($a)['sun']),
                'solar_sign_to'=>mod_astro_calculations__sign($point($b)['sun'])];
        }
        foreach($s['events'] as $r) {
            if($r['direction']!=='increasing') throw new VedaAstroUnavailable('event_unwrap');
            $ingresses[]=['sign'=>(int)substr($r['target'],1),'from_utc'=>$r['from_utc'],'to_utc'=>$r['to_utc']];
        }
    }
    return ['schema'=>1,'algorithm'=>'sampled-lunisolar-month-window-v1','coverage'=>'sampled-crossings-only',
        'anchor_utc'=>$input['anchor_utc'],'start_utc'=>mod_astro_calculations__event_stamp($start),'end_utc'=>mod_astro_calculations__event_stamp($end),
        'ayanamsa'=>$profile['ayanamsa'],'engine'=>mod_astro_calculations__angular_identity($provider),'step_seconds'=>10800,
        'phases'=>$phases,'solar_ingresses'=>$ingresses,'samples'=>count($cache)];
}
