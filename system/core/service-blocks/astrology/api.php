<?php
// SPDX-License-Identifier: MIT
return [
    'interpretation_guide'=>static fn(array $in):array=>cms_astrology_interpretation_guide($in),
    'zodiac_sectors'=>static fn(array $in):array=>cms_astrology_zodiac_sectors(cms_astrology_number($in['longitude'],0,360)),
    'uniform_cusps'=>static fn(array $in):array=>['cusps'=>cms_astrology_uniform_cusps($in['system'],cms_astrology_number($in['ascendant'],0,360))],
    'sidereal_figure'=>static fn(array $in):array=>cms_astrology_sidereal_figure($in),
    'panchang_targets'=>static fn(array $in):array=>['phases'=>cms_astrology_panchang_phases()],
    'panchang_boundaries'=>static fn(array $in):array=>['events'=>cms_astrology_panchang_boundaries($in)],
    'panchang_indices'=>static fn(array $in):array=>cms_astrology_panchang_indices($in),
    'western_figure'=>static fn(array $in): array=>cms_astrology_western_figure($in),
    'western_natal_indicators'=>static fn(array $in): array=>cms_astrology_western_natal($in),
    'domicile_positions'=>static function(array $in): array {
        if(count($in['longitudes'])>128) throw new InvalidArgumentException('astrology_position_budget');
        $rows=[];
        foreach($in['longitudes'] as $longitude) {
            $sign=cms_astrology_varga_sign($longitude,1);
            $rows[]=['sign'=>$sign,'ruler'=>cms_astrology_classical_ruler($sign)];
        }
        return ['rows'=>$rows];
    },
    'aspect_directions'=>static function(array $in): array {
        $targets=[];
        foreach(array_keys(cms_astrology_aspect_limits($in['profile'])) as $aspect) {
            $targets[]=['aspect'=>$aspect,'degrees'=>$aspect,'branch'=>'direct'];
            if($aspect>0&&$aspect<180) $targets[]=['aspect'=>$aspect,'degrees'=>360-$aspect,'branch'=>'reverse'];
        }
        return ['targets'=>$targets];
    },
    'house_frame'=>static fn(array $in):array=>cms_astrology_house_frame($in),
    'scene_frame'=>static fn(array $in):array=>cms_astrology_scene_frame($in),
    'scene_houses'=>static fn(array $in):array=>cms_astrology_scene_houses($in),
    'vimshottari'=>static fn(array $in):array=>cms_astrology_vimshottari($in['birth_epoch'],$in['moon_longitude']),
    'yogini'=>static fn(array $in):array=>cms_astrology_yogini($in['birth_epoch'],$in['moon_longitude'],$in['moon_nakshatra']),
    'divisions'=>static fn(array $in):array=>['divisions'=>cms_astrology_varga_ids()],
    'longitude_units'=>static fn(array $in):array=>['units'=>cms_astrology_longitude_units($in['longitude'])],
    'varga_sign'=>static fn(array $in):array=>['sign'=>cms_astrology_varga_sign($in['longitude'],$in['division'])],
    'varga_table'=>static function(array $in):array {
        if(count($in['longitudes'])>128) throw new InvalidArgumentException('varga_budget');
        $ids=cms_astrology_varga_ids();$rows=[];
        foreach($in['longitudes'] as $longitude) {
            $signs=[];foreach($ids as $n) $signs[]=['division'=>$n,'sign'=>cms_astrology_varga_sign($longitude,$n)];
            $rows[]=['longitude'=>$longitude,'signs'=>$signs];
        }
        return ['divisions'=>$ids,'rows'=>$rows];
    },
    'classical_rules'=>static fn(array $in):array=>cms_astrology_classical_rules(),
    'compound_relation'=>static fn(array $in):array=>cms_astrology_compound_relation($in['a'],$in['b'],$in['sign_a'],$in['sign_b']),
    'varga_dignities'=>static fn(array $in):array=>cms_astrology_varga_dignities($in['body'],$in['signs'],$in['natal']),
    'mutual_domicile'=>static fn(array $in):array=>cms_astrology_mutual_domicile($in['positions']),
    'bala_position'=>static fn(array $in):array=>cms_astrology_bala_position($in['body'],
        cms_astrology_number($in['longitude'],-1000000,1000000),
        cms_astrology_number($in['ascendant'],-1000000,1000000),
        cms_astrology_number($in['midheaven'],-1000000,1000000)),
    'bala_saptavarga'=>static fn(array $in):array=>cms_astrology_bala_saptavarga($in['body'],$in['signs'],$in['natal']),
    'sphuta_drishti'=>static fn(array $in):array=>['virupas'=>cms_astrology_exact(cms_astrology_sphuta_drishti(
        $in['body'],cms_astrology_number($in['difference'],-1000000,1000000)))],
    'bala_nathonatha'=>static fn(array $in):array=>['virupas'=>cms_astrology_exact(cms_astrology_bala_nathonatha(
        cms_astrology_number($in['jd_ut1'],2000000,2700000),cms_astrology_geographic_longitude($in['geographic_longitude']),$in['body']))],
    'bala_paksha'=>static fn(array $in):array=>['virupas'=>cms_astrology_exact(cms_astrology_bala_paksha(
        cms_astrology_number($in['phase'],-1000000,1000000),$in['body'],$in['negative']))],
    'cheshta_kendra'=>static fn(array $in):array=>['virupas'=>cms_astrology_exact(cms_astrology_cheshta_kendra(
        cms_astrology_number($in['mean'],-1000000,1000000),cms_astrology_number($in['true_longitude'],-1000000,1000000),
        cms_astrology_number($in['sighrochcha'],-1000000,1000000)))],
    'bala_ayana'=>static fn(array $in):array=>['virupas'=>cms_astrology_exact(cms_astrology_bala_ayana(
        $in['body'],cms_astrology_number($in['tropical_longitude'],0.0,360.0)))],
    'bala_kala_lords'=>static fn(array $in):array=>cms_astrology_bala_kala_lords($in),
    'shadbala_evidence'=>static fn(array $in):array=>cms_astrology_shadbala_evidence($in),
    'bala_calendar'=>static fn(array $in):array=>cms_astrology_bala_calendar($in),
    'bala_yuddha'=>static fn(array $in):array=>cms_astrology_bala_yuddha($in),
    'shadbala_kala'=>static fn(array $in):array=>cms_astrology_shadbala_kala($in),
    'neecha_bhanga'=>static fn(array $in):array=>cms_astrology_neecha_bhanga($in),
    'bala_tribhaga'=>static fn(array $in):array=>cms_astrology_bala_tribhaga($in['period'],$in['start_epoch'],$in['end_epoch'],$in['birth_epoch']),
    'shadbala_partial'=>static fn(array $in):array=>cms_astrology_shadbala_partial($in),
    'shadbala_solar'=>static fn(array $in):array=>cms_astrology_shadbala_solar($in),
    'bala_tribhaga_bracketed'=>static fn(array $in):array=>cms_astrology_bala_tribhaga_bracketed(
        $in['period'],$in['start_bracket'],$in['end_bracket'],$in['birth_epoch']),
    'ashtakavarga_raw'=>static fn(array $in):array=>cms_astrology_ashtakavarga_raw($in['positions'],$in['asc_sign']),
    'ashtakavarga_reduce_row'=>static fn(array $in):array=>cms_astrology_ashtakavarga_reduce_row($in['points'],$in['positions']),
    'ashtakavarga_reductions'=>static fn(array $in):array=>cms_astrology_ashtakavarga_reductions($in['positions'],$in['asc_sign']),
    'yoga_qualification'=>static fn(array $in):array=>cms_astrology_yoga_qualification($in),
    'yoga_conditions'=>static fn(array $in):array=>cms_astrology_yoga_conditions($in['positions'],$in['asc_sign']),
    'graha_drishti'=>static fn(array $in):array=>cms_astrology_graha_drishti($in['positions'],$in['asc_sign']),
    'ashtakuta'=>static fn(array $in):array=>cms_astrology_ashtakuta($in['reference'],$in['other']),
    'longitude_aspect_pairs'=>static fn(array $in):array=>cms_astrology_longitude_aspect_pairs($in['profile'],$in['pairs'])
];
