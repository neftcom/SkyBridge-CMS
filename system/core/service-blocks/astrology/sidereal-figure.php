<?php
// SPDX-License-Identifier: MIT
// Seven classical bodies and the mean ascending node enter in tropical coordinates.
// Divisional maps use the same ten-decimal longitude convention as stored charts.
function cms_astrology_sidereal_figure(array $in): array {
    $bodies=['sun','moon','mercury','venus','mars','jupiter','saturn','north-node'];
    $input=array_column($in['positions'],'longitude','body');
    if(count($in['positions'])!==count($bodies)||array_diff($bodies,array_keys($input)))
        throw new InvalidArgumentException('astrology_sidereal_bodies');
    $offset=cms_astrology_number($in['ayanamsa'],-180,180);
    $angles=[];
    foreach(['ascendant'=>$in['ascendant'],'midheaven'=>$in['midheaven']]+$input as $key=>$value)
        $angles[$key]=cms_astrology_number($value,0,360)-$offset;
    $normalized=cms_astrology_geometry($angles);
    $moon=$normalized['moon']['unsigned'];$sun=$normalized['sun']['unsigned'];
    $extra=cms_astrology_geometry(['elongation'=>$moon-$sun,'sum'=>$moon+$sun,'south-node'=>$normalized['north-node']['unsigned']+180.0]);
    $normalized['south-node']=$extra['south-node'];
    $initial=cms_astrology_panchang_indices(['elongation'=>cms_astrology_exact($extra['elongation']['unsigned']),
        'nakshatra'=>cms_astrology_exact($moon),'yoga'=>cms_astrology_exact($extra['sum']['unsigned'])]);
    $maps=[];$positions=[];$boundary=false;$ascSign=1;
    foreach(['ascendant',...$bodies,'south-node'] as $name) {
        $raw=$normalized[$name]['unsigned'];
        $longitude=cms_astrology_snapshot_longitude(cms_astrology_exact($raw));
        $signs=[];
        foreach(cms_astrology_varga_ids() as $n) $signs[]=['division'=>$n,'sign'=>cms_astrology_varga_sign($longitude,$n)];
        $map=array_column($signs,'sign','division');
        $sectors=cms_astrology_zodiac_sectors($raw);
        if($map[1]!==$sectors['sign']||$map[9]!==$sectors['navamsa']) $boundary=true;
        $maps[]=['body'=>$name,'signs'=>$signs];
        if($name==='ascendant') {$ascSign=$map[1];$asc=$longitude;continue;}
        $positions[]=['body'=>$name,'sign'=>$map[1],'navamsa'=>$map[9],'house'=>1+(($map[1]-$ascSign+12)%12),'longitude'=>$longitude];
    }
    return ['ascendant'=>$asc,'midheaven'=>cms_astrology_snapshot_longitude(cms_astrology_exact($normalized['midheaven']['unsigned'])),
        'asc_ruler'=>cms_astrology_classical_ruler($ascSign),'positions'=>$positions,'maps'=>$maps,'initial'=>$initial,
        'rounded_boundary_disagreement'=>$boundary];
}
