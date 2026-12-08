<?php
// SPDX-License-Identifier: MIT

// Existing orb conventions are astrology policy, not geometry.
// Only a reviewed named convention selects an orb table.
function cms_astrology_aspect_limits(string $profile): array {
    return match($profile) {
        'major'=>[0=>8.0,60=>4.0,90=>6.0,120=>6.0,180=>8.0],
        'minor'=>[30=>2.0,45=>2.0,72=>2.0,135=>2.0,144=>2.0,150=>3.0],
        'angles'=>[0=>5.0,60=>3.0,90=>4.0,120=>4.0,180=>5.0],
        default=>throw new InvalidArgumentException('invalid_aspect_profile')
    };
}
// At most 100 independent pairs (ten by ten), one bounded geometry
// dispatch per operation. Choose the nearest signed aspect branch, so
// the error needs no second circular normalization.
function cms_astrology_longitude_aspect_pairs(string $profile,array $pairs): array {
    $limits=cms_astrology_aspect_limits($profile);
    if(!array_is_list($pairs)||count($pairs)>100) throw new InvalidArgumentException('invalid_snapshot');
    if(!$pairs) return ['rows'=>[]];
    $deltas=[];$speeds=[];
    foreach($pairs as $i=>$p) {
        $a=cms_astrology_number($p['left'],0.0,360.0);
        $b=cms_astrology_number($p['right'],0.0,360.0);
        if($a>=360.0||$b>=360.0) throw new InvalidArgumentException('invalid_snapshot');
        $deltas[$i]=$b-$a;
        $speeds[$i]=$p['relative_speed']===null?null:cms_astrology_number($p['relative_speed'],-202.0,202.0);
    }
    $normalized=cms_astrology_geometry($deltas);$rows=[];
    foreach($normalized as $i=>$r) foreach($limits as $aspect=>$limit) {
        $difference=$r['signed'];
        $target=$difference<0?-(float)$aspect:(float)$aspect;
        $error=$difference-$target;$speed=$speeds[$i];
        if(abs($error)>$limit) continue;
        $phase=$speed===null?'static':(abs($error)<=1e-8?'exact':
            (abs($speed)<=1e-10?'stationary':($error*$speed<0?'applying':'separating')));
        $rows[]=['index'=>$i,'aspect'=>$aspect,'separation'=>cms_astrology_decimal6(abs($r['signed'])),
            'orb'=>cms_astrology_decimal6(abs($error)),'limit'=>number_format($limit,2,'.',''),'phase'=>$phase];
        break;
    }
    return ['rows'=>$rows];
}
