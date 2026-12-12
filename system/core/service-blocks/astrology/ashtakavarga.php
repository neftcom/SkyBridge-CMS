<?php
// SPDX-License-Identifier: MIT

// Brihat Jataka IX.1-7, N. Chidambaram Aiyar translation.
// Inclusive sign distances; arithmetic points, no prediction or reduction.
function cms_astrology_ashtakavarga_rules(): array {
    static $out=null;
    if($out!==null) return $out;
    $contributors=[...array_keys(cms_astrology_classical_definitions()['planets']),'ascendant'];
    $table=[
        'sun'=>[[1,2,4,7,8,9,10,11],[3,6,10,11],[1,2,4,7,8,9,10,11],[3,5,6,9,10,11,12],[5,6,9,11],[6,7,12],[1,2,4,7,8,9,10,11],[3,4,6,10,11,12]],
        'moon'=>[[3,6,7,8,10,11],[1,3,6,7,10,11],[2,3,5,6,9,10,11],[1,3,4,5,7,8,10,11],[1,4,7,8,10,11,12],[3,4,5,7,9,10,11],[3,5,6,11],[3,6,10,11]],
        'mars'=>[[3,5,6,10,11],[3,6,11],[1,2,4,7,8,10,11],[3,5,6,11],[6,10,11,12],[6,8,11,12],[1,4,7,8,9,10,11],[1,3,6,10,11]],
        'mercury'=>[[5,6,9,11,12],[2,4,6,8,10,11],[1,2,4,7,8,9,10,11],[1,3,5,6,9,10,11,12],[6,8,11,12],[1,2,3,4,5,8,9,11],[1,2,4,7,8,9,10,11],[1,2,4,6,8,10,11]],
        'jupiter'=>[[1,2,3,4,7,8,9,10,11],[2,5,7,9,11],[1,2,4,7,8,10,11],[1,2,4,5,6,9,10,11],[1,2,3,4,7,8,10,11],[2,5,6,9,10,11],[3,5,6,12],[1,2,4,5,6,7,9,10,11]],
        'venus'=>[[8,11,12],[1,2,3,4,5,8,9,11,12],[3,5,6,9,11,12],[3,5,6,9,11],[5,8,9,10,11],[1,2,3,4,5,8,9,10,11],[3,4,5,8,9,10,11],[1,2,3,4,5,8,9,11]],
        'saturn'=>[[1,2,4,7,8,10,11],[3,6,11],[3,5,6,10,11,12],[6,8,9,10,11,12],[5,6,11,12],[6,11,12],[3,5,6,11],[1,3,4,6,10,11]],
    ];
    $out=[];
    foreach($table as $body=>$row) $out[$body]=array_combine($contributors,$row);
    return $out;
}
function cms_astrology_ashtakavarga_raw(array $positions,int $ascSign): array {
    $signs=cms_astrology_classical_positions($positions,true);
    $signs['ascendant']=cms_astrology_classical_sign($ascSign);
    $expected=['sun'=>48,'moon'=>49,'mars'=>39,'mercury'=>54,'jupiter'=>56,'venus'=>52,'saturn'=>39];
    $rows=[];$sarva=array_fill(0,12,0);
    foreach(cms_astrology_ashtakavarga_rules() as $body=>$rules) {
        $points=array_fill(0,12,0);$contributors=[];
        foreach($rules as $source=>$places) {
            $sign=$signs[$source]??null;
            if(!is_int($sign)||$sign<1||$sign>12) throw new InvalidArgumentException('invalid_snapshot');
            $marked=array_fill(0,12,0);
            foreach($places as $distance) {
                $idx=($sign+$distance-2)%12;
                if($marked[$idx]!==0) throw new LogicException('Duplicate ashtakavarga rule');
                $marked[$idx]=1;++$points[$idx];++$sarva[$idx];
            }
            $contributors[]=['body'=>$source,'points'=>$marked];
        }
        if(array_sum($points)!==$expected[$body]) throw new LogicException('Invalid ashtakavarga total');
        $rows[]=['body'=>$body,'points'=>$points,'total'=>$expected[$body],'contributors'=>$contributors];
    }
    if(array_sum($sarva)!==337) throw new LogicException('Invalid sarvashtakavarga total');
    return ['version'=>1,'convention'=>'brihat-jataka-ix-aiyar-raw-v1','state'=>'candidate',
        'signs'=>range(1,12),'rows'=>$rows,'sarva'=>$sarva,'total'=>337,
        'asc_sign'=>$signs['ascendant'],'reduced'=>false];
}

// A separate, explicitly versioned reduction convention. Raw Prastara,
// Bhinna and Sarva data never change. The worksheet variant preserves an
// equal occupied/empty pair and uses seven classical bodies for occupancy.
function cms_astrology_ashtakavarga_validate_row(array $points): void {
    if(!array_is_list($points)||count($points)!==12) throw new InvalidArgumentException('invalid_snapshot');
    foreach($points as $v) if(!is_int($v)||$v<0||$v>8) throw new InvalidArgumentException('invalid_snapshot');
}
function cms_astrology_ashtakavarga_trikona(array $points): array {
    cms_astrology_ashtakavarga_validate_row($points);
    for($i=0;$i<4;++$i) {
        $minimum=min($points[$i],$points[$i+4],$points[$i+8]);
        foreach([$i,$i+4,$i+8] as $idx) $points[$idx]-=$minimum;
    }
    return $points;
}
function cms_astrology_ashtakavarga_pair(int $a,int $b,bool $occupiedA,bool $occupiedB): array {
    if($a<0||$a>8||$b<0||$b>8) throw new InvalidArgumentException('invalid_snapshot');
    if($a===0||$b===0||($occupiedA&&$occupiedB)) return [$a,$b];
    if(!$occupiedA&&!$occupiedB) return $a===$b?[0,0]:[min($a,$b),min($a,$b)];
    if($a===$b) return [$a,$b];
    if($occupiedA) return [$a,$b<$a?0:$a];
    return [$a<$b?0:$b,$b];
}
function cms_astrology_ashtakavarga_ekadhipatya(array $points,array $signs): array {
    cms_astrology_ashtakavarga_validate_row($points);
    $occupied=array_fill_keys(array_values($signs),true);
    static $byLord=null;
    // Derive pairs from the authoritative classical ruler table.
    if($byLord===null) {
        $pairs=[];
        foreach(range(1,12) as $s) $pairs[cms_astrology_classical_ruler($s)][]=$s;
        $byLord=$pairs;
    }
    foreach($byLord as $pair) if(count($pair)===2) {
        [$a,$b]=$pair;
        [$points[$a-1],$points[$b-1]]=cms_astrology_ashtakavarga_pair(
            $points[$a-1],$points[$b-1],isset($occupied[$a]),isset($occupied[$b]));
    }
    return $points;
}
function cms_astrology_ashtakavarga_pinda(array $points,array $signs): array {
    cms_astrology_ashtakavarga_validate_row($points);
    $rashiWeights=[7,10,8,4,10,6,7,8,9,5,11,12];
    $grahaWeights=['sun'=>5,'moon'=>5,'mars'=>8,'mercury'=>5,'jupiter'=>10,'venus'=>7,'saturn'=>5];
    $rashi=[];$graha=[];
    foreach($rashiWeights as $i=>$w) $rashi[]=['sign'=>$i+1,'points'=>$points[$i],'weight'=>$w,'product'=>$points[$i]*$w];
    foreach($grahaWeights as $body=>$w) {
        $sign=$signs[$body];$v=$points[$sign-1];
        $graha[]=['body'=>$body,'sign'=>$sign,'points'=>$v,'weight'=>$w,'product'=>$v*$w];
    }
    $r=array_sum(array_column($rashi,'product'));$g=array_sum(array_column($graha,'product'));
    return ['rashi'=>$r,'graha'=>$g,'shodhya'=>$r+$g,'rashi_terms'=>$rashi,'graha_terms'=>$graha];
}
function cms_astrology_ashtakavarga_reduce_one(array $points,array $signs): array {
    $tri=cms_astrology_ashtakavarga_trikona($points);
    $eka=cms_astrology_ashtakavarga_ekadhipatya($tri,$signs);
    return ['raw'=>$points,'trikona'=>$tri,'ekadhipatya'=>$eka,
        'raw_total'=>array_sum($points),'trikona_total'=>array_sum($tri),'reduced_total'=>array_sum($eka),
        'pinda'=>cms_astrology_ashtakavarga_pinda($eka,$signs)];
}
function cms_astrology_ashtakavarga_reduce_row(array $points,array $positions): array {
    $signs=cms_astrology_classical_positions($positions,true);
    return ['convention'=>'ashtakavarga-rao-worksheet-equal-preserved-v1',
        'row'=>cms_astrology_ashtakavarga_reduce_one($points,$signs)];
}
function cms_astrology_ashtakavarga_reductions(array $positions,int $ascSign): array {
    $raw=cms_astrology_ashtakavarga_raw($positions,$ascSign);
    $signs=cms_astrology_classical_positions($positions,true);$rows=[];
    foreach($raw['rows'] as $r) $rows[]=['body'=>$r['body']]+cms_astrology_ashtakavarga_reduce_one($r['points'],$signs);
    return ['version'=>1,'convention'=>'ashtakavarga-rao-worksheet-equal-preserved-v1',
        'raw_convention'=>$raw['convention'],'state'=>'candidate','signs'=>$raw['signs'],'asc_sign'=>$ascSign,
        'occupied_signs'=>array_values(array_filter(range(1,12),static fn($s)=>in_array($s,$signs,true))),
        'rows'=>$rows];
}
