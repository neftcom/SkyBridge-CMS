<?php
// SPDX-License-Identifier: MIT

// One classical rule source; no node or outer-planet dignity.
function cms_astrology_classical_definitions(): array {
    return [
        'rulers'=>['mars','venus','mercury','moon','sun','mercury','venus','mars','jupiter','saturn','saturn','jupiter'],
        'planets'=>[
            'sun'=>['point'=>10,'moola'=>5,'friends'=>['moon','mars','jupiter'],'enemies'=>['venus','saturn']],
            'moon'=>['point'=>33,'moola'=>2,'friends'=>['sun','mercury'],'enemies'=>[]],
            'mars'=>['point'=>298,'moola'=>1,'friends'=>['sun','moon','jupiter'],'enemies'=>['mercury']],
            'mercury'=>['point'=>165,'moola'=>6,'friends'=>['sun','venus'],'enemies'=>['moon']],
            'jupiter'=>['point'=>95,'moola'=>9,'friends'=>['sun','moon','mars'],'enemies'=>['mercury','venus']],
            'venus'=>['point'=>357,'moola'=>7,'friends'=>['mercury','saturn'],'enemies'=>['sun','moon']],
            'saturn'=>['point'=>200,'moola'=>11,'friends'=>['mercury','venus'],'enemies'=>['sun','moon','mars']]
        ]
    ];
}
function cms_astrology_classical_sign(int $sign): int {
    if($sign<1||$sign>12) throw new InvalidArgumentException('invalid_snapshot');
    return $sign;
}
function cms_astrology_classical_body(string $body): array {
    return cms_astrology_classical_definitions()['planets'][$body]??throw new InvalidArgumentException('invalid_snapshot');
}
function cms_astrology_classical_ruler(int $sign): string {
    return cms_astrology_classical_definitions()['rulers'][cms_astrology_classical_sign($sign)-1];
}
function cms_astrology_classical_distance(int $from,int $to): int {
    return (cms_astrology_classical_sign($to)-cms_astrology_classical_sign($from)+12)%12+1;
}
function cms_astrology_classical_sign_at_distance(int $from,int $distance): int {
    return (cms_astrology_classical_sign($from)+cms_astrology_classical_sign($distance)-2)%12+1;
}
function cms_astrology_classical_natural(string $a,string $b): int {
    $def=cms_astrology_classical_body($a);cms_astrology_classical_body($b);
    if($a===$b) return 1;
    return in_array($b,$def['friends'],true)?1:(in_array($b,$def['enemies'],true)?-1:0);
}
function cms_astrology_classical_temporary(int $a,int $b): int {
    return in_array(cms_astrology_classical_distance($a,$b),[2,3,4,10,11,12],true)?1:-1;
}
function cms_astrology_classical_conditions(string $body,int $sign): array {
    $def=cms_astrology_classical_body($body);$ruler=cms_astrology_classical_ruler($sign);
    $opposite=cms_astrology_classical_sign_at_distance($sign,7);$exalt=intdiv($def['point'],30)+1;
    return ['sign'=>$sign,'domicile'=>$ruler===$body,'exaltation'=>$exalt===$sign,
        'fall'=>$exalt===$opposite,'detriment'=>cms_astrology_classical_ruler($opposite)===$body,
        'moolatrikona'=>$def['moola']===$sign];
}
// Bounded immutable data projection, reusable within one calculation.
function cms_astrology_classical_rules(): array {
    $def=cms_astrology_classical_definitions();$signs=[];$planets=[];
    foreach(range(1,12) as $sign) {
        $distances=[];
        foreach(range(1,12) as $target) $distances[]=['target'=>$target,
            'distance'=>cms_astrology_classical_distance($sign,$target),
            'temporary'=>cms_astrology_classical_temporary($sign,$target)];
        $signs[]=['sign'=>$sign,'ruler'=>cms_astrology_classical_ruler($sign),'distances'=>$distances];
    }
    foreach($def['planets'] as $body=>$rule) {
        $relations=[];$conditions=[];
        foreach(array_keys($def['planets']) as $target)
            $relations[]=['body'=>$target,'relation'=>cms_astrology_classical_natural($body,$target)];
        foreach(range(1,12) as $sign) $conditions[]=cms_astrology_classical_conditions($body,$sign);
        $planets[]=['body'=>$body,'exaltation_point'=>$rule['point'],'fall_point'=>($rule['point']+180)%360,
            'moolatrikona_sign'=>$rule['moola'],'relations'=>$relations,'conditions'=>$conditions];
    }
    return ['convention'=>'classical-sign-moola-d1-v1','signs'=>$signs,'planets'=>$planets];
}
// Natural relations are directional; temporary relations use natal signs.
function cms_astrology_compound_relation(string $a,string $b,int $signA,int $signB): array {
    if($a===$b) throw new InvalidArgumentException('invalid_snapshot');
    $natural=cms_astrology_classical_natural($a,$b);$temporary=cms_astrology_classical_temporary($signA,$signB);
    $combined=$natural+$temporary;
    $condition=match($combined){2=>'great-friend',1=>'friend',0=>'neutral',-1=>'enemy',-2=>'great-enemy'};
    return ['natural'=>$natural,'temporary'=>$temporary,'combined'=>$combined,'condition'=>$condition];
}
function cms_astrology_classical_positions(array $positions,bool $complete): array {
    if(!array_is_list($positions)||count($positions)>7) throw new InvalidArgumentException('invalid_snapshot');
    $out=[];
    foreach($positions as $row) {
        $body=$row['body'];cms_astrology_classical_body($body);
        if(isset($out[$body])) throw new InvalidArgumentException('invalid_snapshot');
        $out[$body]=cms_astrology_classical_sign($row['sign']);
    }
    if($complete&&count($out)!==7) throw new InvalidArgumentException('invalid_snapshot');
    return $out;
}
// General sign-level classification; the consuming method sets its scores.
function cms_astrology_varga_dignities(string $body,array $signs,array $natal): array {
    $def=cms_astrology_classical_body($body);$positions=cms_astrology_classical_positions($natal,true);
    if(!array_is_list($signs)||!$signs||count($signs)>16) throw new InvalidArgumentException('invalid_snapshot');
    $rows=[];$relations=[];
    foreach($signs as $sign) {
        $ruler=cms_astrology_classical_ruler($sign);
        // This convention uses only moolatrikona and domicile, not the
        // unused exaltation, fall and detriment fields of the full table.
        if($def['moola']===(int)$sign) $condition='moolatrikona';
        elseif($body===$ruler) $condition='own';
        else $condition=$relations[$ruler]??=cms_astrology_compound_relation($body,$ruler,$positions[$body],$positions[$ruler])['condition'];
        $rows[]=['sign'=>$sign,'ruler'=>$ruler,'condition'=>$condition];
    }
    return ['rows'=>$rows];
}
// Reciprocal sign rulership only; preserve caller order and unique pairs.
function cms_astrology_mutual_domicile(array $positions): array {
    $signs=cms_astrology_classical_positions($positions,false);$bodies=array_keys($signs);$pairs=[];
    foreach($bodies as $i=>$a) for($j=$i+1;$j<count($bodies);++$j) {
        $b=$bodies[$j];
        if(cms_astrology_classical_ruler($signs[$a])===$b&&cms_astrology_classical_ruler($signs[$b])===$a)
            $pairs[]=['a'=>$a,'b'=>$b];
    }
    return ['pairs'=>$pairs];
}
