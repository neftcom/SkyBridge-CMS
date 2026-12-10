<?php
// SPDX-License-Identifier: MIT
// Continuation of the exact native contract; run its entrypoint.
if(!function_exists('astro_contract_check')) exit(2);
// Fixed classical data and dynamic classification through the typed API.
$rules=astro_contract_traditional('classical_rules',[],null,1);
$signRows=array_column($rules['signs'],null,'sign');$planetRows=array_column($rules['planets'],null,'body');
$names=['sun','moon','mars','mercury','jupiter','venus','saturn'];
$expectedRulers=['mars','venus','mercury','moon','sun','mercury','venus','mars','jupiter','saturn','saturn','jupiter'];
$points=[10,33,298,165,95,357,200];$moolas=[5,2,1,6,9,7,11];
$matrix=[[1,1,1,0,1,-1,-1],[1,1,0,1,0,0,0],[1,1,1,-1,1,0,0],[1,-1,0,1,0,1,0],
    [1,1,1,-1,1,-1,0],[-1,-1,0,1,0,1,1],[-1,-1,-1,1,0,1,1]];
astro_contract_check($rules['convention']==='classical-sign-moola-d1-v1'&&array_keys($planetRows)===$names&&
    array_column($rules['signs'],'ruler')===$expectedRulers,'Classical rule inventory');
foreach($signRows as $from=>$row) {
    astro_contract_check(array_column($row['distances'],'target')===range(1,12),'Complete sign distance row');
    foreach($row['distances'] as $r) {
        $distance=($r['target']-$from+12)%12+1;
        astro_contract_check($r['distance']===$distance&&$r['temporary']===(in_array($distance,[2,3,4,10,11,12],true)?1:-1),'All sign distances and temporary relations');
    }
}
foreach($names as $i=>$body) {
    $row=$planetRows[$body];
    astro_contract_check($row['exaltation_point']===$points[$i]&&$row['fall_point']===($points[$i]+180)%360&&
        $row['moolatrikona_sign']===$moolas[$i]&&array_column($row['relations'],'body')===$names&&
        array_column($row['relations'],'relation')===$matrix[$i],'Directed relations and points');
    astro_contract_check(array_column($row['conditions'],'sign')===range(1,12),'All dignity signs');
    foreach($row['conditions'] as $r) {
        $s=$r['sign'];$opposite=($s+5)%12+1;$exalt=intdiv($points[$i],30)+1;
        astro_contract_check($r['domicile']===($expectedRulers[$s-1]===$body)&&$r['exaltation']===($s===$exalt)&&
            $r['fall']===($opposite===$exalt)&&$r['detriment']===($expectedRulers[$opposite-1]===$body)&&
            $r['moolatrikona']===($s===$moolas[$i]),'All classical sign conditions');
    }
}
$classes=[-2=>'great-enemy',-1=>'enemy',0=>'neutral',1=>'friend',2=>'great-friend'];
$op='compound_relation';$cases=[];$expected=[];
foreach($names as $i=>$a) foreach($names as $j=>$b) if($a!==$b) foreach(range(1,12) as $sign) {
    $n=$matrix[$i][$j];$t=in_array($sign,[2,3,4,10,11,12],true)?1:-1;
    $cases[]=['a'=>$a,'b'=>$b,'sign_a'=>1,'sign_b'=>$sign];
    $expected[]=['natural'=>$n,'temporary'=>$t,'combined'=>$n+$t,'condition'=>$classes[$n+$t]];
}
foreach(array_chunk($cases,72) as $i=>$chunk)
    astro_contract_check(astro_contract_batch($op,$chunk)===array_slice($expected,$i*72,count($chunk)),'Compound relation batch parity');
$natal=[];foreach($names as $i=>$body) $natal[]=['body'=>$body,'sign'=>$i+1];
foreach($names as $i=>$body) {
    $rows=astro_contract_traditional('varga_dignities',['body'=>$body,'signs'=>range(1,12),'natal'=>$natal],null,1)['rows'];
    astro_contract_check(count($rows)===12,'Complete varga dignity row');
    foreach($rows as $j=>$r) {
        $sign=$j+1;$lord=$expectedRulers[$j];$k=array_search($lord,$names,true);
        $distance=($k-$i+12)%12+1;$t=in_array($distance,[2,3,4,10,11,12],true)?1:-1;
        $condition=$sign===$moolas[$i]?'moolatrikona':($body===$lord?'own':$classes[$matrix[$i][$k]+$t]);
        astro_contract_check($r===['sign'=>$sign,'ruler'=>$lord,'condition'=>$condition],'Varga dignity class preserves legacy convention');
    }
}
$mutual=[['body'=>'venus','sign'=>1],['body'=>'mars','sign'=>2],['body'=>'moon','sign'=>5],['body'=>'sun','sign'=>4]];
astro_contract_check(astro_contract_traditional('mutual_domicile',['positions'=>$mutual],null,1)===['pairs'=>[
    ['a'=>'venus','b'=>'mars'],['a'=>'moon','b'=>'sun']]],'Mutual domicile pair order and uniqueness');
$reject(fn()=>astro_contract_traditional('mutual_domicile',['positions'=>[$mutual[0],$mutual[0]]]));
$reject(fn()=>astro_contract_traditional('mutual_domicile',['positions'=>[['body'=>'north-node','sign'=>1]]]));
$reject(fn()=>astro_contract_traditional('mutual_domicile',['positions'=>[['body'=>'mars','sign'=>13]]]));
foreach([['body'=>'north-node'],['signs'=>[]],['signs'=>[13]],['signs'=>array_fill(0,17,1)],['natal'=>array_slice($natal,0,6)],['natal'=>array_fill(0,7,$natal[0])]] as $bad)
    $reject(fn()=>astro_contract_traditional('varga_dignities',array_replace(['body'=>'sun','signs'=>[1],'natal'=>$natal],$bad)));
$reject(fn()=>astro_contract_traditional($op,['a'=>'sun','b'=>'sun','sign_a'=>1,'sign_b'=>1]));
$reject(fn()=>astro_contract_traditional($op,['a'=>'sun','b'=>'moon','sign_a'=>0,'sign_b'=>1]));
$reject(fn()=>astro_contract_traditional($op,['a'=>'sun','b'=>'moon','sign_a'=>1,'sign_b'=>13]));
$reject(fn()=>astro_contract_traditional('classical_rules',['locale'=>'ru']));
$reject(fn()=>astro_contract_traditional('classical_rules',[],null,2));
astro_contract_check(isset($contract['operations'][$op])&&isset(cms_core_api_definitions()['block.astrology.'.$op]),'Compound relation belongs to the shared block');
echo "ASTRO_CLASSICAL_RULES=PASS SIGN_PAIRS=144 NATURAL_PAIRS=49 COMPOUND_CASES=".count($cases)." DIGNITIES=84\n";

// Check the new typed boundary without loading any external ephemeris bytes.
$kootaAsset='system/core/service-blocks/astrology/ashtakuta-v1.json';
astro_contract_check(in_array($kootaAsset,cms_core_service_block_files('astrology'),true)&&
    in_array($kootaAsset,$d['health_files'],true)&&is_file($root.'/'.$kootaAsset)&&
    !is_dir($root.'/modules/astro-calculations/astrology'),'One block-owned Kuta data asset');
foreach(['ashtakuta','longitude_aspect_pairs'] as $tool)
    astro_contract_check(isset($contract['operations'][$tool])&&isset(cms_core_api_definitions()['block.astrology.'.$tool]),'Compatibility tools belong to the shared block');
$asset='system/core/service-blocks/astronomy/provider-pin.json';
astro_contract_check(in_array($asset,cms_core_service_block_files('astronomy'),true)&&
    in_array($asset,$d['health_files'],true)&&!is_file($root.'/modules/astro-calculations/provider-pin.json'),'One block-owned pin included in health');
foreach([['../provider-pin.json'],['api.php'],['provider-pin.json','provider-pin.json'],[]] as $assets) {
    $bad=cms_core_service_block_catalogue();$bad['blocks']['astronomy']['assets']=$assets;
    $reject(fn()=>cms_core_service_block_validate($bad));
}
$reject(fn()=>cms_core_api_call('block.astronomy.angular_sample',['utc'=>946728000,'ayanamsa'=>'lahiri','bodies'=>['sun','sun']]));
$reject(fn()=>cms_core_api_call('block.astronomy.solar_altitude',['utc'=>946728000,'latitude'=>'91','longitude'=>'0']));
$reject(fn()=>cms_core_api_call('block.astronomy.ephemeris_sample',['utc'=>946728000,'latitude'=>'0','longitude'=>'0','ayanamsa'=>'none','houses'=>'whole-sign','nodes'=>'mean']));
$reject(fn()=>cms_core_api_call('block.astronomy.identity',['root'=>'/tmp/arbitrary']));
// Provider-free observer factory must use the exact position boundary.
foreach([[90.0,-180.0],[-90.0,180.0],[-0.0,0.0],[5e-324,-5e-324],[51.4779123456789,-0.00000000000001]] as [$lat,$lon]) {
    $observer=CmsAstronomyObserver::fromFloats($lat,$lon);
    astro_contract_check(pack('E',$observer->latitude)===pack('E',$lat)&&pack('E',$observer->longitude)===pack('E',$lon),'Validated observer exact bits');
}
$observer=CmsAstronomyObserver::fromText('-0','180.00000000');
astro_contract_check(pack('E',$observer->latitude)===pack('E',-0.0)&&$observer->longitude===180.0,'Text observer keeps accepted coordinate bits');
foreach([[INF,0.0],[NAN,0.0],[90.0000000000001,0.0],[0.0,-180.0000000000001]] as [$lat,$lon]) {
    try {CmsAstronomyObserver::fromFloats($lat,$lon);}
    catch(CmsAstronomyInput $e) {astro_contract_check($e->getMessage()==='invalid_coordinates','Float observer rejection code');continue;}
    throw new LogicException('Invalid observer accepted');
}
foreach([['latitude'=>'1e0'],['longitude'=>'1.123456789'],['latitude'=>'91'],['longitude'=>'-181']] as $change) {
    try {cms_core_api_call('block.astronomy.solar_altitude',array_replace(['utc'=>946728000,'latitude'=>'0','longitude'=>'0'],$change),null,1);}
    catch(CmsAstronomyInput $e) {astro_contract_check($e->getMessage()==='invalid_coordinates','Typed astronomy rejects before provider initialization');continue;}
    throw new LogicException('Expected geographic rejection before provider');
}
try {astro_contract_traditional('bala_nathonatha',['body'=>'sun','jd_ut1'=>'2451545','geographic_longitude'=>'181'],null,1);}
catch(InvalidArgumentException $e) {astro_contract_check($e->getMessage()==='invalid_snapshot','Existing Bala error code');$balaCoordinateRejected=true;}
astro_contract_check($balaCoordinateRejected??false,'Bala invalid coordinate rejected');
foreach([0.0,0.1,-180.00000000001,2451545.0000000005,PHP_FLOAT_MAX,PHP_FLOAT_MIN] as $v)
    astro_contract_check((float)cms_astronomy_decimal($v)===$v,'Lossless numeric transport');
$window='block.astronomy.angular_window';$defs=cms_core_api_definitions();
astro_contract_check(isset($defs[$window])&&!isset($defs[$window]['calculation']),'Typed angular window stays internal');
$astrologyPin=$contract['dependencies']['geometry'];
astro_contract_check($astrologyPin===['api'=>1,'min_version'=>'0.1.2','operations'=>['normalize_exact'=>1,'circular_partition'=>1]],'Declared exact geometry dependency');
cms_core_block_api_assert_caller('block.geometry.normalize_exact',$root.'/system/core/service-blocks/astrology/bala-kernel.php',1);
foreach(['bala_position','bala_saptavarga','sphuta_drishti','bala_nathonatha','bala_paksha','cheshta_kendra','bala_tribhaga','shadbala_partial','ashtakavarga_raw','ashtakavarga_reduce_row','ashtakavarga_reductions','yoga_conditions','graha_drishti'] as $tool)
    astro_contract_check(isset($contract['operations'][$tool])&&isset(cms_core_api_definitions()['block.astrology.'.$tool]),'Traditional tools belong to the shared block');
$geometryPin=cms_core_service_blocks()['astronomy']['dependencies']['geometry'];
astro_contract_check($geometryPin===['api'=>1,'min_version'=>'0.1.10','operations'=>['normalize_exact'=>1,'plane_sphere'=>1,'affine_transform'=>1,'spherical_to_cartesian'=>1,'cartesian_to_spherical'=>1,'vector_metrics'=>1,'plane_plane'=>1,'line_sphere'=>1,'matrix_product'=>1,'sphere_tangent_cones'=>1,'sampled_extrema'=>1,'disc_overlap'=>1]],'Explicit lossless dependency');
cms_core_block_api_assert_caller('block.geometry.normalize_exact',$root.'/system/core/service-blocks/astronomy/api.php',1);
$reject(fn()=>cms_core_block_api_assert_caller('block.geometry.normalize',$root.'/system/core/service-blocks/astronomy/api.php',1));
$reject(fn()=>cms_core_block_api_assert_caller($window,$root.'/modules/astro-calculations/model.php',1));
$start=1767225600;
$in=['start_utc'=>$start,'end_utc'=>$start+120,'step_seconds'=>60,'ayanamsa'=>'none','phase'=>'longitude',
    'bodies'=>['moon'],'reference_degrees'=>'','targets'=>[['id'=>'zero','degrees'=>'0']]];
foreach([['end_utc'=>$start],['end_utc'=>$start+31*86400+1],['step_seconds'=>59],['step_seconds'=>21601],
    ['ayanamsa'=>'fake'],['bodies'=>[]],['bodies'=>['moon','sun']],['phase'=>'formula'],['reference_degrees'=>'0'],
    ['targets'=>[]],['targets'=>[['id'=>'dup','degrees'=>'1'],['id'=>'dup','degrees'=>'2']]],
    ['targets'=>[['id'=>'bad','degrees'=>'360']]],['targets'=>[['id'=>'bad','degrees'=>'NaN']]],
    ['targets'=>[['id'=>'../bad','degrees'=>'0']]],['provider'=>'arbitrary'],['phase'=>'difference','bodies'=>['moon','moon']]] as $bad) {
    // A provider/runtime error must not masquerade as input validation.
    try {cms_core_api_call($window,array_replace($in,$bad),null,1);}
    catch(InvalidArgumentException $e) {continue;}
    throw new LogicException('Invalid angular input accepted');
}
$sample=static function(int $utc,string $aya,array $bodies)use($start):array {
    $t=($utc-$start)/100.0;$positions=[];
    foreach($bodies as $body) $positions[$body]=['longitude'=>$body==='moon'?359.0+$t:10.0+0.2*$t,'speed'=>1.0];
    return ['ayanamsa'=>$aya==='none'?0.0:0.1234567890123,'ayanamsa_delta'=>0.0,'positions'=>$positions];
};
cms_core_service_block_load('geometry');
$scan=cms_astronomy_angular_window_scan(cms_astronomy_angular_window_input($in),$sample,'cms_geometry_angle','cms_geometry_signed_angle');
astro_contract_check(count($scan['events'])===1&&$scan['events'][0]['from_utc']==='2026-01-01T00:01:40Z','Synthetic zero crossing');
astro_contract_check(!class_exists('Astronomy\\Time',false),'No vendor code required for contract validation');
