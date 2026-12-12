<?php
// SPDX-License-Identifier: MIT

// Shadbala candidate kernels. All angle normalization goes through the
// existing exact geometry API. No ephemeris sampling, accounts or rendering.
function cms_astrology_number(string $raw,float $min,float $max): float {
    if(strlen($raw)>40||!preg_match('/^[+-]?(?:0|[1-9][0-9]{0,23})(?:\.[0-9]{1,24})?(?:[eE][+-]?[0-9]{1,3})?$/D',$raw))
        throw new InvalidArgumentException('invalid_snapshot');
    $v=(float)$raw;
    if(!is_finite($v)||$v<$min||$v>$max||($v==0.0&&preg_match('/[1-9]/',preg_split('/[eE]/',$raw,2)[0])))
        throw new InvalidArgumentException('invalid_snapshot');
    return $v;
}
// Geographic ranges and transport belong exclusively to position.
function cms_astrology_geographic_longitude(string $raw): float {
    try {
        $r=cms_core_api_call('block.position.coordinate_exact',[
            'kind'=>'longitude','value'=>$raw,'encoding'=>'binary64'],null,1);
    } catch(InvalidArgumentException $e) {throw new InvalidArgumentException('invalid_snapshot',0,$e);}
    return (float)$r['value'];
}
function cms_astrology_exact(float $v): string {
    if(!is_finite($v)) throw new InvalidArgumentException('invalid_ephemeris');
    return sprintf('%.17H',$v===0.0?0.0:$v);
}
function cms_astrology_decimal6(float $v): string {
    if(!is_finite($v)) throw new InvalidArgumentException('invalid_ephemeris');
    return number_format($v===0.0?0.0:$v,6,'.','');
}
function cms_astrology_geometry(array $values): array {
    // Identical binary64 transports share one geometry read, not one
    // approximate/rounded angle. Keep every caller key and its order.
    $in=[];$indices=[];$seen=[];
    foreach($values as $key=>$v) {
        $degrees=cms_astrology_exact($v);
        if(!isset($seen[$degrees])) {
            $seen[$degrees]=count($in);$in[]=['degrees'=>$degrees];
        }
        $indices[$key]=$seen[$degrees];
    }
    $rows=cms_core_api_read_many('block.geometry.normalize_exact',$in);
    $normalized=[];
    foreach($rows as $r) $normalized[]=['unsigned'=>(float)$r['unsigned'],'signed'=>(float)$r['signed']];
    $out=[];
    foreach($indices as $key=>$i) $out[$key]=$normalized[$i];
    return $out;
}
function cms_astrology_bala_uchcha_delta(string $body,float $longitude): float {
    return $longitude-(cms_astrology_classical_body($body)['point']+180.0);
}
function cms_astrology_bala_dig_delta(string $body,float $longitude,float $asc,float $mc): float {
    $weak=match($body) {
        'sun','mars'=>$mc+180.0,'moon','venus'=>$mc,'mercury','jupiter'=>$asc+180.0,'saturn'=>$asc,
        default=>throw new InvalidArgumentException('invalid_event_target')
    };
    return $longitude-$weak;
}
function cms_astrology_bala_arc_strength(float $signed): float {return abs($signed)/3.0;}
function cms_astrology_bala_naisargika(string $body): float {
    $rank=['sun'=>7,'moon'=>6,'venus'=>5,'jupiter'=>4,'mercury'=>3,'mars'=>2,'saturn'=>1];
    if(!isset($rank[$body])) throw new InvalidArgumentException('invalid_event_target');
    return 60.0*$rank[$body]/7.0;
}
function cms_astrology_bala_position_values(string $body,float $uchcha,float $dig): array {
    return ['uchcha'=>cms_astrology_bala_arc_strength($uchcha),'dig'=>cms_astrology_bala_arc_strength($dig),
        'naisargika'=>cms_astrology_bala_naisargika($body)];
}
function cms_astrology_bala_position(string $body,float $longitude,float $asc,float $mc): array {
    $angles=cms_astrology_geometry(['uchcha'=>cms_astrology_bala_uchcha_delta($body,$longitude),
        'dig'=>cms_astrology_bala_dig_delta($body,$longitude,$asc,$mc)]);
    return array_map('cms_astrology_exact',cms_astrology_bala_position_values($body,$angles['uchcha']['signed'],$angles['dig']['signed']));
}
function cms_astrology_bala_saptavarga(string $body,array $signs,array $natal): array {
    $divisions=[1,2,3,7,9,12,30];
    if(count($signs)!==count($divisions)) throw new InvalidArgumentException('invalid_snapshot');
    $classified=cms_astrology_varga_dignities($body,$signs,$natal)['rows'];$rows=[];$total=0;
    foreach($classified as $i=>$r) {
        $v=match($r['condition']){'moolatrikona'=>45,'own'=>30,'great-friend'=>20,'friend'=>15,
            'neutral'=>10,'enemy'=>4,'great-enemy'=>2};
        $rows[]=['division'=>$divisions[$i],'sign'=>$r['sign'],'ruler'=>$r['ruler'],'condition'=>$r['condition'],'virupas'=>$v];
        $total+=$v;
    }
    return ['virupas'=>$total,'divisions'=>$rows];
}
// Existing Raman-style candidate, with half-open special aspect intervals.
function cms_astrology_sphuta_grade(string $body,float $a): float {
    $v=match(true) {
        $a<30=>0.0,$a<60=>($a-30)/2,$a<90=>$a-45,$a<120=>30+(120-$a)/2,
        $a<150=>150-$a,$a<180=>2*($a-150),$a<300=>(300-$a)/2,default=>0.0
    };
    $special=match($body) {
        'mars'=>(($a>=90&&$a<120)||($a>=210&&$a<240))?15.0:0.0,
        'jupiter'=>(($a>=120&&$a<150)||($a>=240&&$a<270))?30.0:0.0,
        'saturn'=>(($a>=60&&$a<90)||($a>=270&&$a<300))?45.0:0.0,
        'sun','moon','mercury','venus'=>0.0,
        default=>throw new InvalidArgumentException('invalid_event_target')
    };
    return $v+$special;
}
function cms_astrology_sphuta_drishti(string $body,float $difference): float {
    return cms_astrology_sphuta_grade($body,cms_astrology_geometry([$difference])[0]['unsigned']);
}
function cms_astrology_bala_negative(array $p,float $phase): array {
    $negative=['sun','mars','saturn','north-node','south-node'];
    if($phase>=180.0) $negative[]='moon';
    foreach($negative as $b) if($p[$b]['sign']===$p['mercury']['sign']) {
        $negative[]='mercury';break;
    }
    return $negative;
}
function cms_astrology_bala_drig(string $target,array $angles,array $negative): array {
    $total=0.0;$rows=[];
    foreach(array_keys(cms_astrology_classical_definitions()['planets']) as $source) {
        if($source===$target) continue;
        $angle=$angles['aspect-'.$target.'-'.$source]['unsigned'];
        // The grade historically normalized its already normalized input.
        $strength=cms_astrology_sphuta_grade($source,$angle===360.0?0.0:$angle);
        $neg=in_array($source,$negative,true);$term=$strength/4*($neg?-1:1);$total+=$term;
        $rows[]=['body'=>$source,'angle'=>cms_astrology_decimal6($angle),
            'aspect_virupas'=>cms_astrology_decimal6($strength),'negative'=>$neg,'virupas'=>cms_astrology_decimal6($term)];
    }
    return ['virupas'=>cms_astrology_decimal6($total),'terms'=>$rows];
}
function cms_astrology_bala_nathonatha(float $jdUt1,float $longitude,string $body): float {
    $local=$jdUt1+0.5+$longitude/360;$hour=24*($local-floor($local));
    $day=60*(1-abs($hour-12)/12);
    return match($body) {
        'sun','jupiter','venus'=>$day,'moon','mars','saturn'=>60-$day,'mercury'=>60.0,
        default=>throw new InvalidArgumentException('invalid_event_target')
    };
}
function cms_astrology_bala_paksha_value(float $signedPhase,string $body,array $negative): float {
    cms_astrology_classical_body($body);$light=cms_astrology_bala_arc_strength($signedPhase);
    return $body==='moon'||!in_array($body,$negative,true)?$light:60-$light;
}
function cms_astrology_bala_paksha(float $phase,string $body,array $negative): float {
    $valid=[...array_keys(cms_astrology_classical_definitions()['planets']),'north-node','south-node'];
    if(count($negative)>9||count(array_unique($negative))!==count($negative)||array_diff($negative,$valid))
        throw new InvalidArgumentException('invalid_snapshot');
    return cms_astrology_bala_paksha_value(cms_astrology_geometry([$phase])[0]['signed'],$body,$negative);
}
// Mean, true and sighrochcha are separate input data, never inferred from speed.
function cms_astrology_cheshta_kendra(float $mean,float $true,float $sighrochcha): float {
    $arc=cms_astrology_geometry([$true-$mean])[0]['signed'];
    if(abs($arc)===180.0) throw new InvalidArgumentException('invalid_ephemeris');
    $middle=cms_astrology_geometry([$mean+$arc/2])[0]['unsigned'];
    return cms_astrology_bala_arc_strength(cms_astrology_geometry([$sighrochcha-$middle])[0]['signed']);
}
// Saravali (Kalyana Varma, Santhanam translation, vol. 1, verse 39):
// thirds of the actual day/night interval, Jupiter always 60. Explicit
// half-open interval and integer UTC seconds, no guessed solar event.
function cms_astrology_bala_tribhaga(string $period,int $start,int $end,int $birth): array {
    if(!in_array($period,['day','night'],true)||$start< -20000000000||$end>20000000000||
        $end<=$start||$end-$start>172800||$birth<$start||$birth>=$end)
        throw new InvalidArgumentException('invalid_solar_interval');
    $third=intdiv(3*($birth-$start),$end-$start);
    $ruler=($period==='day'?['mercury','sun','saturn']:['moon','venus','mars'])[$third];
    $rows=[];foreach(array_keys(cms_astrology_classical_definitions()['planets']) as $body)
        $rows[]=['body'=>$body,'virupas'=>$body==='jupiter'||$body===$ruler?60:0];
    return ['convention'=>'tribhaga-solar-interval-thirds-v1','period'=>$period,'third'=>$third+1,'ruler'=>$ruler,'rows'=>$rows];
}
// Closed one-second boundary brackets from an upstream solar search.
// Only return a ruler and strengths if every admissible boundary pair
// agrees. Day/night and the astronomical model remain caller-owned.
function cms_astrology_bala_tribhaga_bracketed(string $period,array $start,array $end,int $birth): array {
    if(!in_array($period,['day','night'],true)) throw new InvalidArgumentException('invalid_solar_interval');
    [$s0,$s1,$e0,$e1]=cms_astrology_solar_bracket_bounds($start,$end,$birth);
    $out=['convention'=>'tribhaga-solar-interval-thirds-v1','boundary_policy'=>'closed-boundary-brackets-half-open-period-v1',
        'period'=>$period,'birth_epoch'=>$birth,'start_bracket'=>$start,'end_bracket'=>$end,
        'state'=>'boundary-indeterminate','possible_thirds'=>[],'third'=>null,'ruler'=>null,'rows'=>[]];
    if($birth<$s0||$birth>=$e1) {$out['state']='outside-period';return $out;}
    if($birth<$s1||$birth>=$e0) return $out;
    // At fixed birth epoch the elapsed fraction is non-increasing in
    // both boundaries. The opposite corners bound all real values.
    $low=cms_astrology_bala_tribhaga($period,$s1,$e1,$birth);
    $high=cms_astrology_bala_tribhaga($period,$s0,$e0,$birth);
    $out['possible_thirds']=range($low['third'],$high['third']);
    if($low['third']!==$high['third']) {$out['state']='third-indeterminate';return $out;}
    $out['state']='stable';$out['third']=$low['third'];$out['ruler']=$low['ruler'];$out['rows']=$low['rows'];
    return $out;
}
