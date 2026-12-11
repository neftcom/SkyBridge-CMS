<?php
// SPDX-License-Identifier: MIT
// Snapshot longitudes use the ten-decimal archive convention, including the wrap at 360.
function cms_astrology_western_longitude(string $raw): string {
    $value=round(cms_astrology_number($raw,0,360),10);
    return number_format($value>=360.0?0.0:$value,10,'.','');
}
function cms_astrology_western_bodies(array $positions): void {
    $known=['sun','moon','mercury','venus','mars','jupiter','saturn','uranus','neptune','pluto'];
    $ids=array_column($positions,'body');
    if(!$ids||count($ids)>10||array_diff($ids,$known)||count(array_unique($ids))!==count($ids))
        throw new InvalidArgumentException('astrology_western_bodies');
}
function cms_astrology_western_pairs(array $positions): array {
    $pairs=[];
    foreach($positions as $i=>$a) foreach(array_slice($positions,$i+1) as $b) {
        $pairs[]=['a'=>$a['body'],'b'=>$b['body'],'left'=>$a['longitude'],'right'=>$b['longitude'],
            'relative_speed'=>sprintf('%.17H',(float)$b['speed']-(float)$a['speed'])];
    }
    return $pairs;
}
function cms_astrology_western_edges(string $profile,array $pairs): array {
    $out=[];
    foreach(cms_astrology_longitude_aspect_pairs($profile,$pairs)['rows'] as $row) {
        $p=$pairs[$row['index']];unset($row['index']);
        $out[]=['a'=>$p['a'],'b'=>$p['b']]+$row;
    }
    return $out;
}
function cms_astrology_western_figure(array $in): array {
    cms_astrology_western_bodies($in['positions']);
    $chart=['ascendant'=>cms_astrology_western_longitude($in['ascendant']),
        'midheaven'=>cms_astrology_western_longitude($in['midheaven']),'cusps'=>[]];
    if(count($in['cusps'])!==12) throw new InvalidArgumentException('astrology_house_order');
    foreach($in['cusps'] as $cusp) $chart['cusps'][]=['house'=>$cusp['house'],'longitude'=>cms_astrology_western_longitude($cusp['longitude'])];
    $frame=cms_astrology_house_frame($chart);
    $positions=[];
    foreach($in['positions'] as $p) {
        cms_astrology_number($p['speed'],-101,101);
        $p['longitude']=cms_astrology_western_longitude($p['longitude']);
        $p['sign']=cms_astrology_varga_sign($p['longitude'],1);
        $positions[]=$p;
    }
    $houses=cms_astrology_house_partition(array_column($chart['cusps'],'longitude'),array_column($positions,'longitude'))['sectors'];
    foreach($positions as $i=>&$p) $p['house']=$houses[$i];
    unset($p);
    return ['chart'=>$chart+['positions'=>$positions],'frame'=>$frame,
        'aspects'=>cms_astrology_western_edges('major',cms_astrology_western_pairs($positions))];
}
