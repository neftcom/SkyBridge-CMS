<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/model.php';
// Versioned typed calls; the exact arithmetic lives in the optional block.
function mod_astro_calculations__varga_ids(): array {
    return mod_astro_calculations__traditional_call('divisions',[])['divisions'];
}
function mod_astro_calculations__longitude_units(string $angle): int {
    return mod_astro_calculations__traditional_call('longitude_units',['longitude'=>$angle])['units'];
}
function mod_astro_calculations__varga_sign(string $longitude,int $division): int {
    return mod_astro_calculations__traditional_call('varga_sign',['longitude'=>$longitude,'division'=>$division])['sign'];
}
// Compact table; do not generate 32 SVGs on every page render.
function mod_astro_calculations__vargas(array $chart): ?array {
    if ($chart['profile']['zodiac']!=='sidereal') return null;
    $rows=[];$boundary=false;
    $objects=[['body'=>'ascendant','longitude'=>$chart['ascendant'],
        'sign'=>mod_astro_calculations__sign((float)$chart['ascendant']),
        'navamsa'=>mod_astro_calculations__mansions((float)$chart['ascendant'])['navamsa']],...$chart['positions']];
    $table=mod_astro_calculations__traditional_call('varga_table',['longitudes'=>array_column($objects,'longitude')]);
    $ids=$table['divisions'];
    foreach($objects as $i=>$r) {
        $signs=[];
        foreach($table['rows'][$i]['signs'] as $cell) {
            $n=$cell['division'];$sign=$cell['sign'];
            // Preserve the D1/D9 classifications of the original snapshot.
            // A rounded position may straddle a boundary. Flag, don't rewrite.
            if ($n===1||$n===9) {
                $saved=$n===1?$r['sign']:$r['navamsa'];
                if ($sign!==$saved) $boundary=true;
                $sign=$saved;
            }
            $signs[]=['division'=>$n,'sign'=>$sign];
        }
        $rows[]=['body'=>$r['body'],'signs'=>$signs];
    }
    return ['convention'=>'parashari-sign-maps-v1','divisions'=>$ids,'rows'=>$rows,
        'rounded_boundary_disagreement'=>$boundary];
}
// Read and index language-neutral rules once per calculation; no global cache.
function mod_astro_calculations__classical_rules(): array {
    $rules=mod_astro_calculations__traditional_call('classical_rules',[]);
    $signs=[];$planets=[];
    foreach($rules['signs'] as $row) {
        $row['distances']=array_column($row['distances'],null,'target');$signs[$row['sign']]=$row;
    }
    foreach($rules['planets'] as $row) {
        $row['relations']=array_column($row['relations'],'relation','body');
        $row['conditions']=array_column($row['conditions'],null,'sign');$planets[$row['body']]=$row;
    }
    return ['signs'=>$signs,'planets'=>$planets];
}
function mod_astro_calculations__sign_ruler(int $sign,?array $rules=null): string {
    $rules??=mod_astro_calculations__classical_rules();
    return $rules['signs'][$sign]['ruler']??throw new VedaAstroUnavailable('invalid_snapshot');
}
function mod_astro_calculations__sign_distance(int $from,int $to,?array $rules=null): int {
    $rules??=mod_astro_calculations__classical_rules();
    return $rules['signs'][$from]['distances'][$to]['distance']??throw new VedaAstroUnavailable('invalid_snapshot');
}
function mod_astro_calculations__natural_relation(string $a,string $b,?array $rules=null): int {
    $rules??=mod_astro_calculations__classical_rules();
    return $rules['planets'][$a]['relations'][$b]??throw new VedaAstroUnavailable('invalid_snapshot');
}
function mod_astro_calculations__temporary_relation(int $a,int $b,?array $rules=null): int {
    $rules??=mod_astro_calculations__classical_rules();
    return $rules['signs'][$a]['distances'][$b]['temporary']??throw new VedaAstroUnavailable('invalid_snapshot');
}
function mod_astro_calculations__exaltation_point(string $body,?array $rules=null): float {
    $rules??=mod_astro_calculations__classical_rules();
    return (float)($rules['planets'][$body]['exaltation_point']??throw new VedaAstroInput('invalid_event_target'));
}
function mod_astro_calculations__sign_conditions(string $body,int $sign,bool $western,?array $rules=null): ?array {
    $rules??=mod_astro_calculations__classical_rules();
    if(!isset($rules['planets'][$body])) return null;
    $r=$rules['planets'][$body]['conditions'][$sign]??throw new VedaAstroUnavailable('invalid_snapshot');
    return ['domicile'=>$r['domicile'],'exaltation'=>$r['exaltation'],'fall'=>$r['fall'],
        'detriment'=>$western?$r['detriment']:null];
}
function mod_astro_calculations__traditional_facts(array $chart,?array $rules=null): array {
    $rules??=mod_astro_calculations__classical_rules();
    $western=$chart['profile']['zodiac']==='tropical';$rows=[];$houses=[];$receptions=[];
    $positions=array_column($chart['positions'],null,'body');
    foreach($chart['positions'] as $r) {
        $body=$r['body'];$sign=$r['sign'];$dispositor=mod_astro_calculations__sign_ruler($sign,$rules);
        $rows[]=['body'=>$body,'sign'=>$sign,'dispositor'=>$dispositor,
            'conditions'=>mod_astro_calculations__sign_conditions($body,$sign,$western,$rules)];
    }
    $cuspDomiciles=mod_astro_calculations__traditional_call('domicile_positions',[
        'longitudes'=>array_column($chart['cusps'],'longitude')
    ])['rows'];
    foreach($chart['cusps'] as $i=>$r) {
        $sign=$cuspDomiciles[$i]['sign'];
        $lord=$cuspDomiciles[$i]['ruler'];$p=$positions[$lord];
        $houses[]=['house'=>$r['house'],'cusp_sign'=>$sign,'ruler'=>$lord,'ruler_house'=>$p['house'],'ruler_sign'=>$p['sign']];
    }
    // Western reciprocal sign rulership only; not a judgment about reception
    // through terms, triplicity, aspect or perfection. No numeric strength.
    if ($western) {
        $classical=[];
        foreach($chart['positions'] as $r) if(isset($rules['planets'][$r['body']]))
            $classical[]=['body'=>$r['body'],'sign'=>$r['sign']];
        $pairs=mod_astro_calculations__traditional_call('mutual_domicile',['positions'=>$classical])['pairs'];
        foreach($pairs as $pair) $receptions[]=$pair+['kind'=>'mutual-domicile'];
    }
    $horary=null;
    if (in_array($chart['profile']['id'],['prashna','western-horary'],true)) {
        $asc=(float)$chart['ascendant'];$sun=(float)$positions['sun']['longitude'];$moon=(float)$positions['moon']['longitude'];
        $proximity=[];
        foreach(['mercury','venus','mars','jupiter','saturn'] as $body)
            $proximity[]=['body'=>$body,'separation'=>mod_astro_calculations__decimal(abs(mod_astro_calculations__signed_angle((float)$positions[$body]['longitude']-$sun)),6)];
        $horary=['asc_sign'=>mod_astro_calculations__sign($asc),'asc_degree'=>mod_astro_calculations__decimal(fmod($asc,30.0)),
            'asc_ruler'=>mod_astro_calculations__sign_ruler(mod_astro_calculations__sign($asc),$rules),
            'moon_sign'=>$positions['moon']['sign'],'moon_house'=>$positions['moon']['house'],
            'moon_sun_elongation'=>mod_astro_calculations__angle_text($moon-$sun),'solar_proximity'=>$proximity];
    }
    return ['version'=>1,'convention'=>$western?'western-classical-sign-conditions-v1':'jyotisha-classical-sign-conditions-v1',
        'vargas'=>mod_astro_calculations__vargas($chart),'positions'=>$rows,'house_rulers'=>$houses,
        'mutual_domicile'=>$receptions,'horary'=>$horary];
}

// Shared minimal D1 adapter; profile policy remains with each application method.
function mod_astro_calculations__whole_sign_input(array $chart,?array $rules=null): array {
    $rules??=mod_astro_calculations__classical_rules();$positions=[];
    foreach($chart['positions'] as $r) if(isset($rules['planets'][$r['body']]))
        $positions[]=['body'=>$r['body'],'sign'=>$r['sign']];
    return ['positions'=>$positions,'asc_sign'=>mod_astro_calculations__varga_sign($chart['ascendant'],1)];
}
