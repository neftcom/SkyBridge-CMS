<?php
// SPDX-License-Identifier: MIT
function cms_astrology_panchang_indices(array $s): array {
    foreach(['elongation','nakshatra','yoga'] as $kind) {
        $degrees=cms_astrology_number($s[$kind],0,360);
        $s[$kind]=$degrees===360.0?0.0:$degrees;
    }
    $half=min(60,(int)floor($s['elongation']/6.0)+1);
    return ['tithi'=>intdiv($half-1,2)+1,'karana_half'=>$half,
        'nakshatra'=>min(27,(int)floor($s['nakshatra']*27.0/360.0)+1),
        'yoga'=>min(27,(int)floor($s['yoga']*27.0/360.0)+1)];
}

// The caller supplies one bounded crossing search. The angular definitions,
// coincident tithi and karana boundaries and sort order belong to Astrology.
function cms_astrology_panchang_boundaries(callable $scanPhase): array {
    // Tithi and half-tithi share one scan (30/60 thresholds). Each second
    // half-tithi boundary is also a tithi boundary.
    $all=[];
    foreach(['elongation'=>60,'nakshatra'=>27,'yoga'=>27] as $kind=>$n) {
        $targets=[];for($i=0;$i<$n;++$i) $targets['b'.($i+1)]=$i*360.0/$n;
        $scan=$scanPhase($kind,$targets);
        foreach($scan['events'] as $r) {
            $index=(int)substr($r['target'],1);
            // Positive lunar motions for these quantities are expected;
            // reject an unexpected reverse transition rather than label it.
            if ($r['direction']!=='increasing') throw new UnexpectedValueException('event_unwrap');
            $entry=['kind'=>$kind==='elongation'?'karana-half':$kind,'index'=>$index,'from_utc'=>$r['from_utc'],'to_utc'=>$r['to_utc']];
            $all[]=$entry;
            if ($kind==='elongation'&&$index%2===1) $all[]=array_replace($entry,['kind'=>'tithi','index'=>intdiv($index-1,2)+1]);
        }
    }
    usort($all,static fn($a,$b)=>[$a['from_utc'],$a['kind']]<=>[$b['from_utc'],$b['kind']]);
    return $all;
}
