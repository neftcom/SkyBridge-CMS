<?php
// SPDX-License-Identifier: MIT

// Traditional numerical convention, not a relationship assessment.
// Directional roles A/B are purely calculation inputs, not inferred
// gender, caste, medical or psychological attributes.
function cms_astrology_koota_tables(): array {
    static $data=null;
    if ($data!==null) return $data;
    // Deployment-owned fixed data, never a request path or override.
    $path=__DIR__.'/ashtakuta-v1.json';
    if(realpath($path)!==$path||!is_file($path)||!is_readable($path))
        throw new InvalidArgumentException('invalid_koota_tables');
    $raw=file_get_contents($path,false,null,0,65537);
    if(!is_string($raw)||strlen($raw)>65536) throw new InvalidArgumentException('invalid_koota_tables');
    try {$d=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}
    catch(JsonException $e) {throw new InvalidArgumentException('invalid_koota_tables',0,$e);}
    if (($d['schema']??null)!==1||($d['convention']??null)!=='north-indian-eight-koota-202612-v1'||
        ($d['units']??null)!=='half-points'||($d['matrix_orientation']??null)!=='row-role-B-column-role-A'||
        ($d['qualification']??null)!=='candidate-source-tables-not-classical-edition-qualified')
        throw new InvalidArgumentException('invalid_koota_tables');
    foreach(['vashya'=>[5,4],'yoni'=>[14,8],'gana'=>[3,12]] as $key=>[$n,$max]) {
        $groups=$d[$key.'_groups']??null;$matrix=$d[$key.'_half']??null;
        if (!is_array($groups)||!array_is_list($groups)||count($groups)!==$n||count(array_unique($groups))!==$n||
            !is_array($matrix)||!array_is_list($matrix)||count($matrix)!==$n)
            throw new InvalidArgumentException('invalid_koota_tables');
        foreach($matrix as $i=>$row) {
            if (!is_array($row)||!array_is_list($row)||count($row)!==$n||$row[$i]!==$max)
                throw new InvalidArgumentException('invalid_koota_tables');
            foreach($row as $v) if(!is_int($v)||$v<0||$v>$max) throw new InvalidArgumentException('invalid_koota_tables');
        }
    }
    foreach(['yoni','gana'] as $key) {
        $mapping=$d[$key.'_by_nakshatra']??null;
        if (!is_array($mapping)||!array_is_list($mapping)||count($mapping)!==27||array_diff($mapping,$d[$key.'_groups']))
            throw new InvalidArgumentException('invalid_koota_tables');
    }
    return $data=$d;
}
function cms_astrology_koota_cell(array $table,string $key,string $a,string $b): int {
    $groups=array_flip($table[$key.'_groups']);
    if (!isset($groups[$a],$groups[$b])) throw new InvalidArgumentException('invalid_koota_tables');
    return $table[$key.'_half'][$groups[$b]][$groups[$a]];
}
function cms_astrology_koota_moon(array $moon): array {
    cms_astrology_classical_sign($moon['sign']);
    if($moon['nakshatra']<1||$moon['nakshatra']>27||$moon['pada']<1||$moon['pada']>4)
        throw new InvalidArgumentException('invalid_snapshot');
    $u=cms_astrology_longitude_units($moon['longitude']);
    $sign=intdiv($u,300000000000)+1;
    $nak=intdiv($u*27,3600000000000)+1;
    $pada=intdiv($u*108,3600000000000)%4+1;
    // Do not silently choose another nakshatra or sign when the immutable
    // snapshot's rounded longitude and original classification disagree.
    if ($moon['sign']!==$sign||$moon['nakshatra']!==$nak||$moon['pada']!==$pada)
        throw new InvalidArgumentException('koota_boundary_uncertain');
    $d=$u%300000000000;$table=cms_astrology_koota_tables();
    $vashya=match($sign) {
        1,2=>'chatushpada',3,6,7,11=>'manava',4,12=>'jalachara',5=>'vanachara',8=>'keeta',
        9=>$d<150000000000?'manava':'chatushpada',
        10=>$d<150000000000?'chatushpada':'jalachara'
    };
    return ['sign'=>$sign,'nakshatra'=>$nak,'pada'=>$pada,'varna_rank'=>[3,2,1,4][($sign-1)%4],
        'vashya'=>$vashya,'yoni'=>$table['yoni_by_nakshatra'][$nak-1],
        'gana'=>$table['gana_by_nakshatra'][$nak-1],'nadi'=>['adi','madhya','antya','antya','madhya','adi'][($nak-1)%6],
        'ruler'=>cms_astrology_classical_ruler($sign)];
}
function cms_astrology_koota_tara(int $from,int $to): int {
    return (($to-$from+27)%27)%9+1;
}
function cms_astrology_koota_maitri(string $a,string $b): int {
    $ab=cms_astrology_classical_natural($a,$b);$ba=cms_astrology_classical_natural($b,$a);
    if ($a===$b||($ab===1&&$ba===1)) return 10;
    if ($ab===0&&$ba===0) return 6;
    if ($ab===-1&&$ba===-1) return 0;
    return match($ab+$ba){1=>8,0=>2,-1=>1};
}
function cms_astrology_koota_direction(array $a,array $b,array $table): array {
    $taraA=cms_astrology_koota_tara($a['nakshatra'],$b['nakshatra']);
    $taraB=cms_astrology_koota_tara($b['nakshatra'],$a['nakshatra']);
    $distance=cms_astrology_classical_distance($a['sign'],$b['sign'])-1;
    $scores=[
        'varna'=>$a['varna_rank']>=$b['varna_rank']?2:0,
        'vashya'=>cms_astrology_koota_cell($table,'vashya',$a['vashya'],$b['vashya']),
        'tara'=>(in_array($taraA,[3,5,7],true)?0:3)+(in_array($taraB,[3,5,7],true)?0:3),
        'yoni'=>cms_astrology_koota_cell($table,'yoni',$a['yoni'],$b['yoni']),
        'graha-maitri'=>cms_astrology_koota_maitri($a['ruler'],$b['ruler']),
        'gana'=>cms_astrology_koota_cell($table,'gana',$a['gana'],$b['gana']),
        'bhakoot'=>in_array($distance,[1,4,5,7,8,11],true)?0:14,
        'nadi'=>$a['nadi']===$b['nadi']?0:16
    ];
    $rows=[];$n=0;foreach($scores as $key=>$v) $rows[]=['key'=>$key,'half_points'=>$v,'max_half_points'=>2*(++$n)];
    return ['components'=>$rows,'total_half_points'=>array_sum($scores),'max_half_points'=>72,
        'tara_a_to_b'=>$taraA,'tara_b_to_a'=>$taraB,'sign_distance_a_to_b'=>$distance+1];
}
// The typed result has one shape even when a rounded boundary is uncertain.
// Classifications are calculated from both raw lunar inputs, never supplied
// by a caller as precomputed ranks or arbitrary matrix scores.
function cms_astrology_ashtakuta(array $reference,array $other): array {
    $table=cms_astrology_koota_tables();
    $out=['state'=>'candidate','convention'=>$table['convention'],'qualification'=>$table['qualification'],
        'moons'=>[],'directions'=>[]];
    // Validate both inputs independently. A malformed second input is not
    // hidden by uncertainty in the first one.
    $uncertain=false;$moons=[];
    foreach([$reference,$other] as $input) {
        try {$moons[]=cms_astrology_koota_moon($input);}
        catch(InvalidArgumentException $e) {
            if($e->getMessage()!=='koota_boundary_uncertain') throw $e;
            $uncertain=true;
        }
    }
    if($uncertain) {$out['state']='boundary-uncertain';return $out;}
    [$a,$b]=$moons;$out['moons']=$moons;
    $out['directions']=[cms_astrology_koota_direction($a,$b,$table),cms_astrology_koota_direction($b,$a,$table)];
    return $out;
}
