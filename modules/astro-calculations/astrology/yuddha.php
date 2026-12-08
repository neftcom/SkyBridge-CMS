<?php
// SPDX-License-Identifier: MIT
// B.V. Raman, Graha and Bhava Balas, arts. 76-77. Fixed traditional
// Bimba Parimana arcsecond values, not today's physical disc diameters.
// Strict less-than-one-degree threshold on the exact snapshot longitude.
// No unsupported winner is assigned at a tie, at the zodiac seam or
// in a multiply-connected encounter; no sequential double transfer.
function cms_astrology_bala_yuddha(array $in): array {
    $diam=['mars'=>9.4,'mercury'=>6.6,'jupiter'=>190.4,'venus'=>16.6,'saturn'=>158.0];
    $p=[];
    foreach($in['positions'] as $r) {
        $id=$r['body'];
        if(!isset($diam[$id])||isset($p[$id])) throw new InvalidArgumentException('invalid_snapshot');
        $p[$id]=['u'=>cms_astrology_longitude_units($r['longitude']),
            'strength'=>$r['prewar_virupas']===null?null:cms_astrology_number($r['prewar_virupas'],0.0,10000.0)];
    }
    if(count($p)!==5) throw new InvalidArgumentException('invalid_snapshot');
    $ids=array_keys($diam);$degree=10000000000;$circle=360*$degree;$pairs=[];$counts=array_fill_keys($ids,0);
    for($i=0;$i<5;++$i) for($j=$i+1;$j<5;++$j) {
        $a=$ids[$i];$b=$ids[$j];$d=abs($p[$a]['u']-$p[$b]['u']);$sep=min($d,$circle-$d);
        if($sep>=$degree) continue;
        ++$counts[$a];++$counts[$b];
        $pairs[]=[$a,$b,$d,$sep];
    }
    $points=array_fill_keys($ids,0.0);$evidence=[];
    foreach($pairs as [$a,$b,$d,$sep]) {
        $state='computed';$winner=null;$loser=null;$score=null;
        if($counts[$a]>1||$counts[$b]>1) $state='multiple-encounters';
        elseif($d===0||$d>$circle/2) $state='winner-indeterminate';
        elseif($p[$a]['strength']===null||$p[$b]['strength']===null) $state='missing-strength';
        else {
            [$winner,$loser]=$p[$a]['u']<$p[$b]['u']?[$a,$b]:[$b,$a];
            $score=abs($p[$a]['strength']-$p[$b]['strength'])/abs($diam[$a]-$diam[$b]);
        }
        if($score===null) {$points[$a]=null;$points[$b]=null;}
        else {$points[$winner]=$score;$points[$loser]=-$score;}
        $evidence[]=['a'=>$a,'b'=>$b,'separation_units'=>$sep,'state'=>$state,
            'winner'=>$winner,'loser'=>$loser,'transfer_virupas'=>$score===null?null:cms_astrology_decimal6($score)];
    }
    $rows=[];
    foreach(array_keys(cms_astrology_classical_definitions()['planets']) as $body) {
        $v=array_key_exists($body,$points)?$points[$body]:0.0;
        $rows[]=['body'=>$body,'virupas'=>$v===null?null:cms_astrology_decimal6($v)];
    }
    return ['convention'=>'raman-76-77-bimba-lower-longitude-v1','units'=>'virupas',
        'complete'=>!in_array(null,$points,true),'pairs'=>$evidence,'rows'=>$rows];
}
// Reuse the expanded evidence calculation. Yuddha consumes only the
// existing Sthana, Dig and Kala up through Hora; never feed the result
// back into the pre-war subtotal or add a partial total.
function cms_astrology_shadbala_kala(array $in): array {
    $base=cms_astrology_shadbala_evidence($in);$positions=array_column($in['positions'],null,'body');
    $war=[];$keys=['nathonatha','paksha','tribhaga','varsha','masa','dina','hora'];
    foreach($base['rows'] as $row) {
        $body=$row['body'];if(in_array($body,['sun','moon'],true)) continue;
        $subtotal=(float)$row['sthana']+(float)$row['dig'];
        foreach($keys as $k) {
            if($row['kala_parts'][$k]===null) {$subtotal=null;break;}
            $subtotal+=(float)$row['kala_parts'][$k];
        }
        $war[]=['body'=>$body,'longitude'=>$positions[$body]['longitude'],
            'prewar_virupas'=>$subtotal===null?null:cms_astrology_decimal6($subtotal)];
    }
    $yuddha=cms_astrology_bala_yuddha(['positions'=>$war]);$scores=array_column($yuddha['rows'],'virupas','body');
    foreach($base['rows'] as &$row) {
        $row['kala_parts']['yuddha']=$scores[$row['body']];
        $parts=$row['kala_parts'];
        $row['kala_candidate_total']=in_array(null,$parts,true)?null:cms_astrology_decimal6(array_sum($parts));
    }
    unset($row);
    if($yuddha['complete']) $base['missing_kala']=array_values(array_diff($base['missing_kala'],['yuddha']));
    if(!$base['missing_kala']) $base['missing']=array_values(array_diff($base['missing'],['kala']));
    $base['version']=5;$base['convention']='partial-shadbala-explicit-kala-candidate-v5';
    $base['yuddha_evidence']=$yuddha;
    return $base;
}
