<?php
// SPDX-License-Identifier: MIT

// Preserve the ten-decimal snapshot convention, including rounding through zero.
function cms_astrology_scene_angles(array $values, string $ayanamsa): array {
    $offset = cms_astrology_number($ayanamsa, -360, 360);
    $angles = [];
    foreach ($values as $value) {
        $longitude = cms_astrology_number($value, 0, 360);
        $angles[] = $longitude;
        $angles[] = $longitude - $offset;
    }
    $result = ['tropical' => [], 'lahiri' => []];
    foreach (cms_astrology_geometry($angles) as $index => $angle) {
        $rounded = round($angle['unsigned'], 10);
        $result[$index % 2 === 0 ? 'tropical' : 'lahiri'][] =
            number_format($rounded >= 360 ? 0 : $rounded, 10, '.', '');
    }
    return $result;
}

function cms_astrology_scene_members(array $positions): void {
    if (!$positions || count($positions) > 10) throw new InvalidArgumentException('astrology_scene_members');
    $seen = [];
    foreach ($positions as $position) {
        $id = $position['object_id'];
        if (!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $id) || isset($seen[$id]))
            throw new InvalidArgumentException('astrology_scene_object');
        $seen[$id] = true;
    }
}

function cms_astrology_scene_frame(array $input): array {
    $positions = $input['positions'];
    cms_astrology_scene_members($positions);
    $angles = cms_astrology_scene_angles(array_column($positions, 'longitude'), $input['ayanamsa']);
    $rows = $pairs = $members = $aspects = $bodies = [];
    foreach ($positions as $index => $position) {
        $body = $position['body'];
        if (!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $body) || isset($bodies[$body]))
            throw new InvalidArgumentException('astrology_scene_body');
        $bodies[$body] = true;
        $row = ['object_id' => $position['object_id'], 'body' => $body];
        foreach ($angles as $mode => $values) {
            $longitude = $values[$index];
            $row[$mode] = ['longitude' => $longitude, 'sign' => cms_astrology_varga_sign($longitude, 1)];
        }
        foreach ($rows as $previous) {
            $members[] = [$previous['object_id'], $row['object_id']];
            $pairs[] = ['left' => $previous['tropical']['longitude'], 'right' => $row['tropical']['longitude'], 'relative_speed' => null];
        }
        $rows[] = $row;
    }
    foreach (cms_astrology_longitude_aspect_pairs('major', $pairs)['rows'] as $match) {
        [$a, $b] = $members[$match['index']];
        $aspects[] = ['a' => $a, 'b' => $b, 'aspect' => $match['aspect'], 'orb' => $match['orb']];
    }
    return ['epoch' => $input['epoch'], 'positions' => $rows, 'aspects' => $aspects];
}

// These sectors use the original binary64 longitude before the display or
// archived longitude is rounded to ten decimal places.
function cms_astrology_zodiac_sectors(float $longitude): array {
    $angle=$longitude===360.0?0.0:$longitude;
    $mansion=$angle*27.0/360.0;
    $index=(int)floor($mansion);
    return ['sign'=>1+(int)floor($angle/30.0),'nakshatra'=>1+$index,
        'pada'=>min(4,1+(int)floor(($mansion-$index)*4.0)),
        'navamsa'=>1+(int)floor(fmod($angle*9.0,360.0)/30.0)];
}

function cms_astrology_uniform_cusps(string $system,float $ascendant): array {
    $first=match ($system) {
        'whole-sign'=>floor($ascendant/30.0)*30.0,
        'equal'=>$ascendant,
        default=>throw new InvalidArgumentException('astrology_house_system')
    };
    $angles=[];
    for ($i=0;$i<12;++$i) $angles[]=$first+$i*30.0;
    return array_map(static fn(array $row):string=>cms_astrology_exact($row['unsigned']),cms_astrology_geometry($angles));
}

function cms_astrology_house_partition(array $starts, array $longitudes): array {
    return cms_core_api_call('block.geometry.circular_partition', [
        'starts' => $starts, 'angles' => $longitudes, 'minimum_width' => '0.00000001'
    ], null, 1);
}

// The meridian and horizon axes do not necessarily coincide with house cusps.
// Keep chart classification and the choice of display projection independent.
function cms_astrology_house_frame(array $input): array {
    $cusps = $input['cusps'];
    if (array_column($cusps, 'house') !== range(1, 12)) {
        throw new InvalidArgumentException('astrology_house_order');
    }
    $starts = array_column($cusps, 'longitude');
    foreach ([$input['ascendant'], $input['midheaven'], ...$starts] as $longitude) {
        cms_astrology_longitude_units($longitude);
    }

    $widths = cms_astrology_house_partition($starts, [])['widths'];
    $angles = [
        'asc' => (float)$input['ascendant'], 'dsc' => (float)$input['ascendant'] + 180,
        'mc' => (float)$input['midheaven'], 'ic' => (float)$input['midheaven'] + 180
    ];
    foreach ($starts as $index => $longitude) {
        $angles[$index] = (float)$longitude + (float)$widths[$index] / 2;
    }
    $normalized = cms_astrology_geometry($angles);
    $axes = [];
    foreach (['asc', 'dsc', 'mc', 'ic'] as $axis) {
        $axes[$axis] = cms_astrology_exact($normalized[$axis]['unsigned']);
    }
    $kinds = ['angular', 'succedent', 'cadent'];
    $houses = [];
    foreach ($cusps as $index => $cusp) {
        $houses[] = $cusp + [
            'width' => $widths[$index], 'midpoint' => cms_astrology_exact($normalized[$index]['unsigned']),
            'kind' => $kinds[$index % 3]
        ];
    }
    return ['axes' => $axes, 'houses' => $houses];
}

function cms_astrology_scene_houses(array $input): array {
    $system = $input['system'];
    if (!in_array($system, ['equal', 'whole-sign'], true) || array_column($input['cusps'], 'house') !== range(1, 12))
        throw new InvalidArgumentException('astrology_house_system');
    $positions = $input['positions'];
    cms_astrology_scene_members($positions);
    $values = [$input['ascendant'], $input['midheaven'], ...array_column($input['cusps'], 'longitude')];
    $modes = [];
    foreach (cms_astrology_scene_angles($values, $input['ayanamsa']) as $mode => $angles) {
        [$ascendant, $midheaven] = $angles;
        $cusps = array_slice($angles, 2);
        if ($cusps[0] !== $ascendant) throw new InvalidArgumentException('astrology_first_cusp');
        $longitudes = array_column($positions, $mode);
        foreach ($longitudes as $longitude) cms_astrology_longitude_units($longitude);
        $partition = cms_astrology_house_partition($cusps, $longitudes);
        foreach ($partition['widths'] as $width)
            if (abs((float)$width - 30) > 1e-7) throw new InvalidArgumentException('astrology_equal_cusps');
        if ($system === 'whole-sign') {
            $cusps = array_map(static fn(string $angle):string=>number_format((float)$angle,10,'.',''),
                cms_astrology_uniform_cusps($system,(float)$ascendant));
            $partition = cms_astrology_house_partition($cusps, $longitudes);
        }
        $members = [];
        foreach ($positions as $index => $position)
            $members[] = ['object_id' => $position['object_id'], 'house' => $partition['sectors'][$index]];
        $modes[$mode] = compact('ascendant', 'midheaven', 'cusps', 'members');
    }
    return ['format' => 1, 'epoch' => $input['epoch'], 'system' => $system, 'modes' => $modes];
}
