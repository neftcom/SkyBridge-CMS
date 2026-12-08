<?php
// SPDX-License-Identifier: MIT

// Explicit source-specific yoga qualifications. Do not equate a base
// predicate with a complete yoga or mix the competing classical schools.
function cms_astrology_yoga_qualification(array $in): array {
    $signs=cms_astrology_classical_positions($in['positions'],true);$asc=cms_astrology_classical_sign($in['asc_sign']);
    $base=cms_astrology_yoga_conditions($in['positions'],$asc);
    $moon=$signs['moon'];$jupiter=$signs['jupiter'];
    $angular=static fn(int $a,int $b):bool=>in_array(cms_astrology_classical_distance($a,$b),[1,4,7,10],true);
    $kendra=$angular($asc,$jupiter)||$angular($moon,$jupiter);
    $fall=cms_astrology_classical_conditions('jupiter',$jupiter)['fall'];
    $enemy=cms_astrology_classical_natural('jupiter',cms_astrology_classical_ruler($jupiter))===-1;
    $combust=$in['jupiter_combust'];$benefic=$in['jupiter_benefic_contact'];
    $state=!$kendra?'not_matched':(($fall||$enemy||$combust===true||$benefic===false)?'excluded':
        (($combust===null||$benefic===null)?'unknown':'matched'));
    $kemadruma=array_column($base['rows'],null,'id')['kemadruma-base']['matched'];
    $companions=[];foreach(['mars','mercury','jupiter','venus','saturn'] as $body)
        if($signs[$body]===$moon) $companions[]=$body;
    $moonAngular=$angular($asc,$moon);
    return ['convention'=>'source-specific-yoga-qualification-candidate-v1','gajakesari'=>[
        'state'=>$state,'angular_from_asc_or_moon'=>$kendra,'fall'=>$fall,'natural_enemy_sign'=>$enemy,
        'combust'=>$combust,'benefic_contact'=>$benefic],
        'kemadruma'=>['state'=>!$kemadruma?'not_matched':(($moonAngular||$companions)?'excluded':'matched'),
            'base'=>$kemadruma,'moon_angular_from_asc'=>$moonAngular,'classical_nonluminary_companions'=>$companions]];
}
