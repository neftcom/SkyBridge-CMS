<?php
// SPDX-License-Identifier: MIT
// Phaladipika 7.26 and 7.29, same whole-sign predicates for each
// debilitated planet. Report both rulers and four independent clauses;
// do not modify Uchcha Bala or claim a guaranteed Raja yoga result.
function cms_astrology_neecha_bhanga(array $in): array {
    $p=cms_astrology_classical_positions($in['positions'],true);$asc=cms_astrology_classical_sign($in['asc_sign']);
    $moon=$p['moon'];$rows=[];
    $angular=static fn(int $a,int $b):bool=>in_array(cms_astrology_classical_distance($a,$b),[1,4,7,10],true);
    foreach(cms_astrology_classical_definitions()['planets'] as $body=>$def) {
        if(!cms_astrology_classical_conditions($body,$p[$body])['fall']) continue;
        $d=cms_astrology_classical_ruler($p[$body]);$u=cms_astrology_classical_ruler(intdiv($def['point'],30)+1);
        $clauses=['debilitation_lord_from_asc'=>$angular($asc,$p[$d]),
            'debilitation_lord_from_moon'=>$angular($moon,$p[$d]),
            'exaltation_lord_from_asc'=>$angular($asc,$p[$u]),
            'exaltation_lord_from_moon'=>$angular($moon,$p[$u])];
        $rows[]=['body'=>$body,'debilitation_sign'=>$p[$body],'debilitation_lord'=>$d,'exaltation_lord'=>$u,
            'clauses'=>$clauses,'matched'=>in_array(true,$clauses,true)];
    }
    return ['convention'=>'phaladipika-7-26-29-whole-sign-candidate-v1','rows'=>$rows];
}
