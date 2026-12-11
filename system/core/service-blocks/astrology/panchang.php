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

function cms_astrology_panchang_phases(): array {
    $phases=[];
    foreach ([
        ['elongation','difference',['moon','sun'],60],
        ['nakshatra','longitude',['moon'],27],
        ['yoga','sum',['sun','moon'],27]
    ] as [$kind,$phase,$bodies,$count]) {
        $targets=[];
        for ($i=0;$i<$count;++$i) {
            $targets[]=['id'=>'b'.($i+1),'degrees'=>sprintf('%.17F',$i*360.0/$count)];
        }
        $phases[]=compact('kind','phase','bodies','targets');
    }
    return $phases;
}

function cms_astrology_panchang_boundaries(array $scans): array {
    $events=[];
    foreach (cms_astrology_panchang_phases() as $phase) {
        $kind=$phase['kind'];
        $targets=array_column($phase['targets'],'degrees','id');
        foreach ($scans[$kind] as $row) {
            if (!isset($targets[$row['target']])) throw new InvalidArgumentException('invalid_event_target');
            if ($row['direction']!=='increasing') throw new UnexpectedValueException('event_unwrap');
            $index=(int)substr($row['target'],1);
            $entry=['kind'=>$kind==='elongation'?'karana-half':$kind,'index'=>$index,
                'from_utc'=>$row['from_utc'],'to_utc'=>$row['to_utc']];
            $events[]=$entry;
            if ($kind==='elongation' && $index%2===1) {
                $events[]=array_replace($entry,['kind'=>'tithi','index'=>intdiv($index-1,2)+1]);
            }
        }
    }
    usort($events,static fn($a,$b)=>[$a['from_utc'],$a['kind']]<=>[$b['from_utc'],$b['kind']]);
    return $events;
}
