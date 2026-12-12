<?php
// SPDX-License-Identifier: MIT
// Complete *existing partial* method, not a fabricated six-part total.
// Input carries only the needed facts of a validated sidereal natal chart.
function cms_astrology_shadbala_partial(array $in): array {
    $ascSign=cms_astrology_varga_sign($in['ascendant'],1);
    cms_astrology_longitude_units($in['midheaven']);
    $asc=(float)$in['ascendant'];$mc=(float)$in['midheaven'];
    $jd=cms_astrology_number($in['jd_ut1'],2000000,2700000);
    $geographic=cms_astrology_geographic_longitude($in['geographic_longitude']);
    $bodies=array_keys(cms_astrology_classical_definitions()['planets']);$allowed=[...$bodies,'north-node','south-node'];
    if(count($in['positions'])!==9) throw new InvalidArgumentException('invalid_snapshot');
    $p=[];$natal=[];$longitudeUnits=[];
    foreach($in['positions'] as $r) {
        $body=$r['body'];
        if(!in_array($body,$allowed,true)||isset($p[$body])) throw new InvalidArgumentException('invalid_snapshot');
        $longitudeUnits[$body]=cms_astrology_longitude_units($r['longitude']);cms_astrology_classical_sign($r['sign']);
        if(in_array($body,$bodies,true)) {
            if(count($r['vargas'])!==7||$r['vargas'][0]!==$r['sign']) throw new InvalidArgumentException('invalid_snapshot');
            foreach($r['vargas'] as $s) cms_astrology_classical_sign($s);
            $natal[]=['body'=>$body,'sign'=>$r['sign']];
        } elseif($r['vargas']!==[]) throw new InvalidArgumentException('invalid_snapshot');
        $p[$body]=$r;
    }
    // Preserve the saved D1/D9 boundary classifications and source order.
    // Normalize all 57 independent angles through one exact dependency batch.
    $deltas=['phase'=>(float)$p['moon']['longitude']-(float)$p['sun']['longitude']];
    foreach($bodies as $body) {
        $lon=(float)$p[$body]['longitude'];
        $deltas['uchcha-'.$body]=cms_astrology_bala_uchcha_delta($body,$lon);
        $deltas['dig-'.$body]=cms_astrology_bala_dig_delta($body,$lon,$asc,$mc);
        foreach($bodies as $source) if($source!==$body)
            $deltas['aspect-'.$body.'-'.$source]=$lon-(float)$p[$source]['longitude'];
    }
    $angles=cms_astrology_geometry($deltas);$phase=$angles['phase']['unsigned'];
    $signedPhase=cms_astrology_geometry([$phase])[0]['signed'];$negative=cms_astrology_bala_negative($p,$phase);$rows=[];
    foreach($p as $body=>$r) {
        if(!in_array($body,$bodies,true)) continue;
        $values=cms_astrology_bala_position_values($body,$angles['uchcha-'.$body]['signed'],$angles['dig-'.$body]['signed']);
        $uchcha=$values['uchcha'];$sapta=cms_astrology_bala_saptavarga($body,$r['vargas'],$natal);
        $parity=in_array($body,['moon','venus'],true)?0:1;
        $oja=($r['sign']%2===$parity?15:0)+($r['vargas'][4]%2===$parity?15:0);
        $house=cms_astrology_classical_distance($ascSign,$r['sign']);
        $kendra=match(($house-1)%3){0=>60,1=>30,2=>15};
        $third=intdiv($longitudeUnits[$body]%300000000000,100000000000);
        $preferred=match($body){'sun','mars','jupiter'=>0,'moon','venus'=>1,default=>2};
        $drekkana=$third===$preferred?15:0;$paksha=cms_astrology_bala_paksha_value($signedPhase,$body,$negative);
        $rows[]=['body'=>$body,'uchcha'=>cms_astrology_decimal6($uchcha),'saptavargaja'=>$sapta,
            'ojayugma'=>$oja,'kendradi'=>$kendra,'drekkana'=>$drekkana,
            'sthana'=>cms_astrology_decimal6($uchcha+$sapta['virupas']+$oja+$kendra+$drekkana),
            'dig'=>cms_astrology_decimal6($values['dig']),'naisargika'=>cms_astrology_decimal6($values['naisargika']),
            'drig'=>cms_astrology_bala_drig($body,$angles,$negative),
            'kala_parts'=>['nathonatha'=>cms_astrology_decimal6(cms_astrology_bala_nathonatha($jd,$geographic,$body)),
                'paksha'=>cms_astrology_decimal6($paksha)],
            'cheshta'=>$body==='moon'?cms_astrology_decimal6($paksha):null,'sign_house'=>$house];
    }
    return ['version'=>2,'convention'=>'partial-shadbala-sign-moola-d1-raman-aspects-v2',
        'units'=>'virupas','complete'=>false,'missing'=>['kala','cheshta'],
        'missing_kala'=>['tribhaga','varsha','masa','dina','hora','ayana','yuddha'],
        'drig_convention'=>'raman-style-quarter-additive-v1','kala_convention'=>'mean-solar-nathonatha-undoubled-paksha-v1',
        'rounded_boundary_disagreement'=>$in['rounded_boundary_disagreement'],'rows'=>$rows];
}

// A caller supplies the solar evidence, not an arbitrary score or a
// convention guessed from the civil clock. Keep all other partial terms.
function cms_astrology_shadbala_solar(array $in): array {
    $base=cms_astrology_shadbala_partial($in);
    $birth=$in['birth_epoch'];$intervals=$in['solar_intervals'];
    if($birth< -20000000000||$birth>20000000000||count($intervals)>1)
        throw new InvalidArgumentException('invalid_solar_interval');
    $evidence=[];$scores=[];$state='solar-interval-unavailable';
    if($intervals) {
        $p=$intervals[0];
        $r=cms_astrology_bala_tribhaga_bracketed($p['period'],$p['start_bracket'],$p['end_bracket'],$birth);
        $evidence[]=$r;$state=$r['state'];
        if($state==='stable') {
            $scores=array_column($r['rows'],'virupas','body');
            $base['missing_kala']=array_values(array_diff($base['missing_kala'],['tribhaga']));
        }
    }
    foreach($base['rows'] as &$row)
        $row['kala_parts']['tribhaga']=$scores[$row['body']]??null;
    unset($row);
    $base['version']=3;
    $base['convention']='partial-shadbala-sign-moola-d1-raman-aspects-solar-v3';
    $base['tribhaga_state']=$state;
    $base['tribhaga_evidence']=$evidence;
    return $base;
}
