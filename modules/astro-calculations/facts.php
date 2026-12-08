<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/model.php';
require_once __DIR__.'/traditional.php';
require_once __DIR__.'/strength.php';
require_once __DIR__.'/yogas.php';
require_once __DIR__.'/ashtakavarga.php';
require_once __DIR__.'/western.php';
require_once __DIR__.'/drishti.php';

// A digest detects corruption, not authenticity. Accept only server-computed
// snapshots at the persistence boundary; this validator also guards display.
function mod_astro_calculations__snapshot_verify(array $chart): void {
    $digest=$chart['sha256']??null;
    $body=$chart;unset($body['sha256']);
    if (($body['schema']??null)!==1||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest)||
        !hash_equals($digest,hash('sha256',json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))))
        throw new VedaAstroUnavailable('invalid_snapshot');
    $manifest=json_decode(file_get_contents(__DIR__.'/module.json'),true,32,JSON_THROW_ON_ERROR);
    require_once dirname(__DIR__,2).'/system/core/api.php';
    if (!cms_core_api_type($chart,$manifest['provides_operations']['calculate']['result']))
        throw new VedaAstroUnavailable('invalid_snapshot');
    if (array_column($chart['positions'],'body')!==mod_astro_calculations__bodies()||
        array_column($chart['cusps'],'house')!==range(1,12)||
        !in_array($chart['profile']['zodiac'],['sidereal','tropical'],true))
        throw new VedaAstroUnavailable('invalid_snapshot');
    $angle=static function($v): bool {
        return is_string($v)&&preg_match('/^(?:0|[1-9][0-9]{0,2})\.[0-9]{10}$/D',$v)&&(float)$v<360.0;
    };
    if (!$angle($chart['ascendant'])||!$angle($chart['midheaven'])) throw new VedaAstroUnavailable('invalid_snapshot');
    foreach($chart['cusps'] as $c) if (!$angle($c['longitude'])) throw new VedaAstroUnavailable('invalid_snapshot');
    foreach($chart['positions'] as $r) {
        if (!$angle($r['longitude'])||!preg_match('/^-?(?:0|[1-9][0-9]{0,2})\.[0-9]{10}$/D',$r['speed'])||
            !preg_match('/^-?(?:0|[1-9][0-9]{0,2})\.[0-9]{10}$/D',$r['latitude'])||
            abs((float)$r['latitude'])>90||abs((float)$r['speed'])>101||
            $r['sign']<1||$r['sign']>12||$r['house']<1||$r['house']>12||
            ($chart['profile']['zodiac']==='sidereal'&&($r['navamsa']<1||$r['navamsa']>12)))
            throw new VedaAstroUnavailable('invalid_snapshot');
    }
}

// The block owns the orb profiles and numerical calculation. The application
// keeps only its chart selection, labels and relative-motion input policy.
function mod_astro_calculations__aspect_bodies(array $positions): array {
    return array_values(array_filter($positions,static fn($r)=>!in_array($r['body'],['north-node','south-node'],true)));
}
function mod_astro_calculations__aspect_candidates(array $left,?array $right=null,string $mode='natal'): array {
    $out=[];$targets=$right??$left;
    foreach($left as $i=>$a) foreach($targets as $j=>$b) {
        if($right===null&&$j<=$i) continue;
        $relative=match($mode) {
            'natal'=>(float)$b['speed']-(float)$a['speed'],
            'synastry'=>null,
            'transits'=>(float)$b['speed'],
            default=>throw new VedaAstroInput('comparison_unavailable')
        };
        $out[]=['a'=>$a['body'],'b'=>$b['body'],'left'=>$a['longitude'],'right'=>$b['longitude'],'relative_speed'=>$relative];
    }
    return $out;
}
function mod_astro_calculations__aspect_edges(array $pairs,string $profile='major'): array {
    $in=[];
    foreach($pairs as $p) {
        $in[]=['left'=>sprintf('%.17H',(float)$p['left']),'right'=>sprintf('%.17H',(float)$p['right']),
            'relative_speed'=>$p['relative_speed']===null?null:sprintf('%.17H',$p['relative_speed'])];
    }
    $r=mod_astro_calculations__traditional_call('longitude_aspect_pairs',['profile'=>$profile,'pairs'=>$in]);
    $out=[];
    foreach($r['rows'] as $row) {
        $p=$pairs[$row['index']]??throw new VedaAstroUnavailable('invalid_snapshot');
        unset($row['index']);$out[]=['a'=>$p['a'],'b'=>$p['b']]+$row;
    }
    return $out;
}
function mod_astro_calculations__aspects(array $positions): array {
    return mod_astro_calculations__aspect_edges(mod_astro_calculations__aspect_candidates(
        mod_astro_calculations__aspect_bodies($positions)));
}
function mod_astro_calculations__sign_groups(array $chart,string $division): array {
    if (!in_array($division,['D1','D9'],true)||($division==='D9'&&$chart['profile']['zodiac']!=='sidereal'))
        throw new VedaAstroInput('invalid_division');
    $asc=$division==='D9'?mod_astro_calculations__mansions((float)$chart['ascendant'])['navamsa']:mod_astro_calculations__sign((float)$chart['ascendant']);
    $groups=array_fill(1,12,[]);
    foreach($chart['positions'] as $i=>$r) {
        // Use the classified signs from the same calculation, not house
        // cusps from a different school. D9 is a sign map, not natal houses.
        $sign=$division==='D9'?$r['navamsa']:$r['sign'];
        if (!is_int($sign)||$sign<1||$sign>12) throw new VedaAstroUnavailable('invalid_snapshot');
        $groups[$sign][]=['body'=>$r['body'],'number'=>$i+1,'retrograde'=>$r['retrograde']];
    }
    return ['asc_sign'=>$asc,'groups'=>$groups];
}
// The application keeps chart/profile checks and receives typed period data.
// Time-zone resolution and calendar validation remain in the position service.
function mod_astro_calculations__dasha_input(array $chart): array {
    $moon=$chart['positions'][1]??null;$utc=$chart['input']['utc']??null;
    if (!is_array($moon)||($moon['body']??null)!=='moon'||!is_string($moon['longitude']??null)||!is_string($utc))
        throw new VedaAstroUnavailable('invalid_snapshot');
    try {$epoch=mod_astro_calculations__block_call('block.position.utc',['utc'=>$utc])['timestamp'];}
    catch(VedaAstroInput $e) {throw new VedaAstroUnavailable('invalid_snapshot',0,$e);}
    return ['birth_epoch'=>$epoch,'moon_longitude'=>$moon['longitude']];
}
function mod_astro_calculations__vimshottari(array $chart): ?array {
    if ($chart['profile']['id']!=='jyotish-natal'||$chart['profile']['zodiac']!=='sidereal') return null;
    return mod_astro_calculations__traditional_call('vimshottari',mod_astro_calculations__dasha_input($chart));
}
function mod_astro_calculations__yogini(array $chart): ?array {
    if ($chart['profile']['id']!=='jyotish-natal'||$chart['profile']['zodiac']!=='sidereal') return null;
    $in=mod_astro_calculations__dasha_input($chart);$nak=$chart['positions'][1]['nakshatra']??null;
    if (!is_int($nak)||$nak<1||$nak>27) throw new VedaAstroUnavailable('invalid_snapshot');
    $r=mod_astro_calculations__traditional_call('yogini',$in+['moon_nakshatra'=>$nak]);
    // The block's fixed typed result explicitly withholds every calculated
    // field on a boundary disagreement. Preserve the existing view contract.
    return $r['state']==='boundary-uncertain'?['state'=>$r['state'],'algorithm'=>$r['algorithm']]:$r;
}
function mod_astro_calculations__facts(array $chart): array {
    mod_astro_calculations__snapshot_verify($chart);
    $rules=mod_astro_calculations__classical_rules();
    $traditional=mod_astro_calculations__traditional_facts($chart,$rules);
    $major=mod_astro_calculations__aspects($chart['positions']);
    return ['version'=>1,'snapshot_sha256'=>$chart['sha256'],'aspect_convention'=>'longitude-major-orbs-v1',
        'aspects'=>$major,
        'divisions'=>['D1'=>mod_astro_calculations__sign_groups($chart,'D1'),
            'D9'=>$chart['profile']['zodiac']==='sidereal'?mod_astro_calculations__sign_groups($chart,'D9'):null],
        'vimshottari'=>mod_astro_calculations__vimshottari($chart),
        'traditional'=>$traditional,
        'strength'=>$traditional['vargas']!==null?mod_astro_calculations__strength($chart,$traditional['vargas'],$rules):null,
        'ashtakavarga'=>mod_astro_calculations__ashtakavarga($chart,$rules),
        'western_natal'=>mod_astro_calculations__western_natal($chart,$major),
        'graha_drishti'=>mod_astro_calculations__graha_drishti($chart,$rules),
        'yoga_conditions'=>mod_astro_calculations__yoga_conditions($chart,$rules),'yogini'=>mod_astro_calculations__yogini($chart)];
}
