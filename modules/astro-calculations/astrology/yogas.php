<?php
// SPDX-License-Identifier: MIT

// Detect only explicitly defined, inspectable structural conditions.
// This is not a classical rule corpus, strength qualification or prediction.
function cms_astrology_yoga_conditions(array $positions,int $asc): array {
    $signs=cms_astrology_classical_positions($positions,true);cms_astrology_classical_sign($asc);
    $moon=$signs['moon'];$sun=$signs['sun'];
    $five=['mars'=>'ruchaka','mercury'=>'bhadra','jupiter'=>'hamsa','venus'=>'malavya','saturn'=>'shasha'];
    $rows=[];
    $add=static function(string $id,bool $match,array $bodies,string $basis)use(&$rows):void {
        $rows[]=['id'=>$id,'matched'=>$match,'bodies'=>$bodies,'basis'=>$basis,'qualification'=>'structural-only'];
    };
    foreach($five as $body=>$id) {
        $sign=$signs[$body];$c=cms_astrology_classical_conditions($body,$sign);
        $match=in_array(cms_astrology_classical_distance($asc,$sign),[1,4,7,10],true)&&($c['domicile']||$c['exaltation']);
        $add($id,$match,$match?[$body]:[],'asc-kendra-own-or-exalted');
    }
    $match=in_array(cms_astrology_classical_distance($moon,$signs['jupiter']),[1,4,7,10],true);
    $add('gajakesari-base',$match,$match?['moon','jupiter']:[],'jupiter-kendra-from-moon');
    // Five classical nonluminary planets only: no nodes or outer planets.
    $relative=static function(int $base,int $distance)use($five,$signs):array {
        $out=[];foreach(array_keys($five) as $body)
            if(cms_astrology_classical_distance($base,$signs[$body])===$distance) $out[]=$body;
        return $out;
    };
    $second=$relative($moon,2);$twelfth=$relative($moon,12);
    $add('sunapha',(bool)$second,$second,'second-from-moon');
    $add('anapha',(bool)$twelfth,$twelfth,'twelfth-from-moon');
    $add('durudhara',(bool)$second&&(bool)$twelfth,($second&&$twelfth)?[...$second,...$twelfth]:[],'both-sides-of-moon');
    $add('kemadruma-base',!$second&&!$twelfth,[],'no-classical-nonluminaries-adjacent-to-moon');
    $second=$relative($sun,2);$twelfth=$relative($sun,12);
    $add('vesi',(bool)$second,$second,'second-from-sun');
    $add('vasi',(bool)$twelfth,$twelfth,'twelfth-from-sun');
    $add('ubhayachari',(bool)$second&&(bool)$twelfth,($second&&$twelfth)?[...$second,...$twelfth]:[],'both-sides-of-sun');
    // More explicit base conditions, not complete yogas.
    $match=$sun===$signs['mercury'];
    $add('budha-aditya-base',$match,$match?['sun','mercury']:[],'sun-mercury-same-sign');
    $match=$moon===$signs['mars'];
    $add('chandra-mangala-base',$match,$match?['moon','mars']:[],'moon-mars-same-sign');
    $lord9=cms_astrology_classical_ruler(cms_astrology_classical_sign_at_distance($asc,9));
    $lord10=cms_astrology_classical_ruler(cms_astrology_classical_sign_at_distance($asc,10));
    $match=$lord9!==$lord10&&$signs[$lord9]===$signs[$lord10];
    $add('dharma-karma-base',$match,$match?[$lord9,$lord10]:[],'distinct-ninth-and-tenth-lords-same-sign');
    $classical=[];
    foreach(array_keys(cms_astrology_classical_definitions()['planets']) as $body)
        $classical[]=['body'=>$body,'sign'=>$signs[$body]];
    $pairs=cms_astrology_mutual_domicile($classical)['pairs'];
    $exchange=array_map(static fn(array $pair):array=>[$pair['a'],$pair['b']],$pairs);
    $add('parivartana-base',(bool)$exchange,$exchange?array_values(array_unique(array_merge(...$exchange))):[],'mutual-domicile-exchange');
    // Uniform typed rows; exchange evidence is a separate typed field.
    return ['version'=>2,'convention'=>'classical-whole-sign-yoga-predicates-v2','rows'=>$rows,'exchange_pairs'=>$exchange];
}

// Directional whole-sign Graha Drishti, full aspects only. No nodes, no
// comparison to western or longitude-weighted Sphuta Drishti.
function cms_astrology_graha_drishti(array $positions,int $asc): array {
    $p=cms_astrology_classical_positions($positions,true);cms_astrology_classical_sign($asc);
    $bodies=array_keys(cms_astrology_classical_definitions()['planets']);$rows=[];
    foreach($bodies as $body) {
        $distances=match($body){'mars'=>[4,7,8],'jupiter'=>[5,7,9],'saturn'=>[3,7,10],default=>[7]};
        foreach($distances as $d) {
            $sign=cms_astrology_classical_sign_at_distance($p[$body],$d);
            $targets=array_values(array_filter($bodies,static fn($target)=>$p[$target]===$sign));
            $rows[]=['body'=>$body,'distance'=>$d,'sign'=>$sign,
                'whole_sign_house'=>cms_astrology_classical_distance($asc,$sign),'targets'=>$targets];
        }
    }
    return ['version'=>1,'convention'=>'graha-drishti-full-whole-sign-v1','rows'=>$rows];
}
