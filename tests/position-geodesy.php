<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
function block_api_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
function block_api_reject(callable $fn): void {
    try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}
    throw new LogicException('Expected API rejection.');
}
$near=static fn($a,$b,float $eps=1e-10):bool=>abs((float)$a-(float)$b)<=$eps;
$vecNear=static function(array $a,array $b,float $eps=1e-10)use($near):bool {
    if(count($a)!==count($b)) return false;
    foreach($a as $i=>$v) if(!$near($v,$b[$i],$eps)) return false;
    return true;
};

// Position 0.1.3; internal typed operations and declared geometry calls.
$p=static fn(string $name,array $in):array=>cms_core_api_call('block.position.'.$name,$in,null,in_array($name,['geodesic_inverse','project','unproject'],true)?2:1);
$ell=['ellipsoid'=>'WGS84'];
$e=$p('ellipsoid',$ell);
block_api_check($near($e['semi_major_m'],6378137)&&$near($e['semi_minor_m'],6356752.314245179,1e-6),'WGS84 ellipsoid');
block_api_check($p('ellipsoid',['ellipsoid'=>'GRS80'])['inverse_flattening']!==$e['inverse_flattening'],'Distinct ellipsoid, not datum alias');
$positionCases=0;
foreach(['WGS84','GRS80'] as $model) foreach([-90,-89,-45,0,45,89,90] as $lat) foreach([-180,-179,-90,0,90,179,180] as $lon) foreach([-10000,0,1000,35786000] as $height) {
    $in=['ellipsoid'=>$model,'latitude'=>(string)$lat,'longitude'=>(string)$lon,'height_m'=>(string)$height];
    $xyz=$p('geodetic_to_ecef',$in);
    $r=$p('ecef_to_geodetic',['ellipsoid'=>$model]+$xyz);
    block_api_check($near($r['latitude'],$lat,1e-9)&&$near($r['height_m'],$height,1e-6),'Geodetic round trip');
    if(abs($lat)===90) block_api_check($r['longitude']===null&&$xyz['vector_m'][0]==='0'&&$xyz['vector_m'][1]==='0','Polar axis');
    else block_api_check($near($r['longitude'],$lon===180?-180:$lon,1e-9),'Canonical geodetic longitude');
    ++$positionCases;
}
$origin=$ell+['latitude_origin'=>'0','longitude_origin'=>'0','height_origin_m'=>'0'];
$local=$p('local_frame',$origin+['direction'=>'enu_to_ecef','vector_m'=>['10','20','30']]);
block_api_check($vecNear($local['vector_m'],[6378167,10,20],1e-7),'ENU orientation');
$r=$p('local_frame',$origin+['direction'=>'ecef_to_enu']+$local);
block_api_check($vecNear($r['vector_m'],[10,20,30],1e-7),'ENU inverse');
$geo=$p('ecef_to_geocentric',['vector_m'=>['0','0','0']]);
block_api_check($geo===['radius_m'=>'0','latitude'=>null,'longitude'=>null],'Undefined geocentric origin angles');
$g0=$p('geocentric_to_ecef',['latitude'=>'0','longitude'=>'90','radius_m'=>'10']);
block_api_check($vecNear($g0['vector_m'],[0,10,0],1e-10),'Geocentric axes');
foreach([['0','0','0','1',111319.49079327357,90],['0','179','0','-179',222638.98158654713,90],
    ['0','0','1','0',110574.38855779878,0]] as [$a,$b,$c,$d,$dist,$az]) {
    $r=$p('geodesic_inverse',$ell+['latitude_a'=>$a,'longitude_a'=>$b,'latitude_b'=>$c,'longitude_b'=>$d]);
    block_api_check($r['state']==='ok'&&$near($r['distance_m'],$dist,0.001)&&$near($r['azimuth_a'],$az,1e-8),'Ellipsoid reference distance');
    $back=$p('geodesic_direct',$ell+['latitude'=>$a,'longitude'=>$b,'azimuth'=>$r['azimuth_a'],'distance_m'=>$r['distance_m']]);
    block_api_check($near($back['latitude'],$c,1e-8)&&$near($back['longitude'],$d,1e-8),'Direct/inverse parity');
}
// GeographicLib 2.1 independent reference distances, forward azimuths.
$angNear=static fn($a,$b,float $eps=1e-6):bool=>min(abs((float)$a-(float)$b),360-abs((float)$a-(float)$b))<=$eps;
$reference=[
    ['0','0','0.0001','179.9999',20003920.400274970,0.009500228497,179.990499771503],
    ['-41.32','174.81','40.96','-5.5',19959679.267353822,161.067669986160,18.825195123247],
    ['89.999','0','-89.998','179.8',20003819.763284944,0.399997415604,179.800002510615],
    ['10','20','-10.000001','-159.999',20003931.255713064,180.096473881684,359.903526118021],
    ['45','12','-44.9999','-167.9999',20003920.344525058,359.986589368277,180.013410608396],
    ['90','12','30','67',6681852.331372340,125,180],
    ['-90','12','30','67',13322079.127253104,55,0],
    ['30','12','90','67',6681852.331372340,0,55],
    ['30','12','-90','67',13322079.127253104,180,125],
];
foreach($reference as [$a,$b,$c,$d,$dist,$az1,$az2]) {
    $r=$p('geodesic_inverse',$ell+['latitude_a'=>$a,'longitude_a'=>$b,'latitude_b'=>$c,'longitude_b'=>$d]);
    block_api_check($r['state']==='ok'&&$near($r['distance_m'],$dist,0.001)&&$angNear($r['azimuth_a'],$az1)&&$angNear($r['azimuth_b'],$az2)&&$r['alternatives']===[],'Independent geodesic fixture');
    $rev=$p('geodesic_inverse',$ell+['latitude_a'=>$c,'longitude_a'=>$d,'latitude_b'=>$a,'longitude_b'=>$b]);
    block_api_check($rev['state']==='ok'&&$near($rev['distance_m'],$dist,0.001),'Inverse distance symmetry');
    if(abs((float)$c)<90) {
        $direct=$p('geodesic_direct',$ell+['latitude'=>$a,'longitude'=>$b,'azimuth'=>$r['azimuth_a'],'distance_m'=>$r['distance_m']]);
        block_api_check($near($direct['latitude'],$c,1e-7)&&$angNear($direct['longitude'],$d,1e-6),'Near-antipodal or polar direct endpoint');
    }
}
foreach([['0','0','0','180',20003931.458625447,'antipodal',2],['90','12','-90','67',20003931.458625447,'antipodal',0],
    ['0','0','0','179.5',19980861.908890963,'ambiguous',2],['30','0','-30','179.8',20000239.437724669,'ambiguous',2],
    ['90','0','90','90',0,'coincident',0]] as [$a,$b,$c,$d,$dist,$state,$count]) {
    $r=$p('geodesic_inverse',$ell+['latitude_a'=>$a,'longitude_a'=>$b,'latitude_b'=>$c,'longitude_b'=>$d]);
    block_api_check($r['state']===$state&&$r['azimuth_a']===null&&$r['azimuth_b']===null&&$near($r['distance_m'],$dist,0.001)&&count($r['alternatives'])===$count,'Geodesic ambiguity and distance');
    foreach($r['alternatives'] as $pair) {
        $direct=$p('geodesic_direct',$ell+['latitude'=>$a,'longitude'=>$b,'azimuth'=>$pair['azimuth_a'],'distance_m'=>$r['distance_m']]);
        block_api_check($near($direct['latitude'],$c,1e-8)&&$angNear($direct['longitude'],$d,1e-7),'Both shortest alternatives reach endpoint');
    }
}
$projectionCases=0;
foreach(['EPSG:3857','EPSG:3395'] as $crs) foreach([-80,-45,0,45,80,84] as $lat) foreach([-180,-179,0,179,180] as $lon) {
    $f=$p('project',['crs'=>$crs,'latitude'=>(string)$lat,'longitude'=>(string)$lon]);
    $b=$p('unproject',['crs'=>$crs]+$f);
    block_api_check($near($b['latitude'],$lat,1e-10)&&$near($b['longitude'],$lon===180?-180:$lon,1e-10),'Projection round trip');
    ++$projectionCases;
}
$r=$p('project',['crs'=>'EPSG:3857','latitude'=>'45','longitude'=>'10']);
block_api_check($near($r['easting_m'],1113194.9079327357,1e-6)&&$near($r['northing_m'],5621521.486192066,1e-6),'Web Mercator fixture');
$r=$p('project',['crs'=>'EPSG:3395','latitude'=>'45','longitude'=>'10']);
block_api_check($near($r['northing_m'],5591295.9185533915,1e-6),'World Mercator fixture');
block_api_reject(fn()=>$p('project',['crs'=>'EPSG:3857','latitude'=>'90','longitude'=>'0']));
block_api_reject(fn()=>$p('project',['crs'=>'EPSG:3395','latitude'=>'85','longitude'=>'0']));
block_api_reject(fn()=>$p('unproject',['crs'=>'EPSG:3857','easting_m'=>'30000000','northing_m'=>'0']));
block_api_reject(fn()=>$p('ecef_to_geodetic',$ell+['vector_m'=>['0','0','0']]));
block_api_reject(fn()=>$p('ellipsoid',['ellipsoid'=>'unknown']));
block_api_reject(fn()=>$p('geodetic_to_ecef',$ell+['latitude'=>'0','longitude'=>'181','height_m'=>'0']));
foreach(['ellipsoid','geodetic_to_ecef','ecef_to_geodetic','ecef_to_geocentric','geocentric_to_ecef','local_frame','geodesic_inverse','geodesic_direct','project','unproject'] as $name)
    block_api_check(!isset(cms_core_api_definitions()['block.position.'.$name]['calculation']),'No unreviewed external registration');

// Independent PROJ 9.5+ reference coordinates (pyproj 3.7.2, always_xy).
$gridReference=[
    ['EPSG:32631','48.8583','2.2945',448251.89829058014,5411943.793808408],
    ['EPSG:32631','0','3',500000.0,0.0],
    ['EPSG:32756','-33.8568','151.2153',334900.56965226424,6252288.752888294],
    ['EPSG:32660','0','179.999',833867.1282687003,0.0],
    ['EPSG:32601','0','-180',166021.44308054057,0.0],
    ['EPSG:32633','78','15',500000.0,8658369.585827475],
    ['EPSG:5041','73','44',3320416.747359853,632668.4312721284],
    ['EPSG:5042','-73','44',3320416.747359853,3367331.5687278714],
    ['EPSG:5041','84','180',2000000.0,2666727.703683978],
    ['EPSG:5042','-80','-180',2000000.0,887048.8630450945],
];
foreach($gridReference as [$crs,$lat,$lon,$x,$y]) {
    $r=$p('project',['crs'=>$crs,'latitude'=>$lat,'longitude'=>$lon]);
    block_api_check($near($r['easting_m'],$x,0.001)&&$near($r['northing_m'],$y,0.001),'Independent projected reference');
    $b=$p('unproject',['crs'=>$crs,'easting_m'=>sprintf('%.17H',$x),'northing_m'=>sprintf('%.17H',$y)]);
    block_api_check($near($b['latitude'],$lat,1e-9)&&$angNear($b['longitude'],$lon,1e-9),'Independent inverse projected reference');
}
$utmCases=0;$upsCases=0;
foreach(range(1,60) as $zone) foreach([true,false] as $north) foreach($north?[0,45,84]:[-80,-45,0] as $lat) foreach([-3,0,3] as $delta) {
    $crs='EPSG:'.(($north?32600:32700)+$zone);$lon=$zone*6-183+$delta;
    $r=$p('project',['crs'=>$crs,'latitude'=>(string)$lat,'longitude'=>(string)$lon]);
    $b=$p('unproject',['crs'=>$crs]+$r);
    block_api_check($near($b['latitude'],$lat,1e-9)&&$angNear($b['longitude'],$lon,1e-9),'All UTM zones and hemispheres');
    ++$utmCases;
}
foreach([true,false] as $north) foreach([60,73,80,84,89,89.9999,90] as $mag) foreach([-180,-135,-90,0,90,135,180] as $lon) {
    $lat=$north?$mag:-$mag;$crs=$north?'EPSG:5041':'EPSG:5042';
    $r=$p('project',['crs'=>$crs,'latitude'=>(string)$lat,'longitude'=>(string)$lon]);
    $b=$p('unproject',['crs'=>$crs]+$r);
    block_api_check($near($b['latitude'],$lat,1e-9)&&($mag===90?$b['longitude']===null:$angNear($b['longitude'],$lon,1e-7)),'UPS polar round trip');
    ++$upsCases;
}
foreach([['60','4','EPSG:32632'],['78','8','EPSG:32631'],['78','9','EPSG:32633'],['78','21','EPSG:32635'],
    ['78','33','EPSG:32637'],['84','41','EPSG:32637'],['85','3','EPSG:5041'],['-81','3','EPSG:5042'],['0','180','EPSG:32601']] as [$lat,$lon,$crs]) {
    $r=$p('standard_grid',['latitude'=>$lat,'longitude'=>$lon]);
    block_api_check($r['crs']===$crs,'Grid selection and exceptions');
    $f=$p('project',['crs'=>$crs,'latitude'=>$lat,'longitude'=>$lon]);
    $b=$p('unproject',['crs'=>$crs]+$f);
    block_api_check($near($b['latitude'],$lat,1e-9)&&$angNear($b['longitude'],$lon,1e-9),'Grid exception round trip');
}
foreach([['EPSG:32600','0','0'],['EPSG:32631','-1','3'],['EPSG:32631','50','30'],['EPSG:5041','59','0'],['EPSG:5042','90','0']] as [$crs,$lat,$lon])
    block_api_reject(fn()=>$p('project',['crs'=>$crs,'latitude'=>$lat,'longitude'=>$lon]));
block_api_reject(fn()=>$p('unproject',['crs'=>'EPSG:32631','easting_m'=>'0','northing_m'=>'0']));
block_api_reject(fn()=>$p('unproject',['crs'=>'EPSG:5041','easting_m'=>'9000000','northing_m'=>'0']));
$pt=static fn($x,$y):array=>['longitude'=>(string)$x,'latitude'=>(string)$y];
foreach([
    [[ $pt(170,0),$pt(-170,20)], [[$pt(170,0),$pt(180,10)],[$pt(-180,10),$pt(-170,20)]]],
    [[ $pt(-170,20),$pt(170,0)], [[$pt(-170,20),$pt(-180,10)],[$pt(180,10),$pt(170,0)]]],
    [[ $pt(170,0),$pt(180,10),$pt(-170,20)], [[$pt(170,0),$pt(180,10)],[$pt(-180,10),$pt(-170,20)]]],
    [[ $pt(170,0),$pt(180,10),$pt(170,20)], [[$pt(170,0),$pt(180,10),$pt(170,20)]]],
    [[ $pt(-180,0),$pt(180,0),$pt(-180,10)], [[$pt(-180,0),$pt(-180,10)]]],
    [[ $pt(0,0),$pt(1,1),$pt(2,2)], [[$pt(0,0),$pt(1,1),$pt(2,2)]]],
] as [$points,$want]) block_api_check($p('split_antimeridian',['points'=>$points])===['parts'=>$want],'Antimeridian pieces and touching seam');
foreach([[$pt(0,0),$pt(180,5)],[$pt(1,90),$pt(2,80)],[$pt(1,1),$pt(1,1)],[$pt(1,1)]] as $points)
    block_api_reject(fn()=>$p('split_antimeridian',['points'=>$points]));
foreach(['geodesic_inverse','project','unproject'] as $name)
    block_api_check(cms_core_api_definitions()['block.position.'.$name]['version']===2,'Versioned replacement, no historical operation');
foreach(['standard_grid','split_antimeridian'] as $name)
    block_api_check(!isset(cms_core_api_definitions()['block.position.'.$name]['calculation']),'No unreviewed external registration');
echo "POSITION_EXTENDED=PASS UTM_ROUNDTRIPS=".$utmCases." UPS_ROUNDTRIPS=".$upsCases."\n";

echo "POSITION_GEODESY=PASS GEODETIC_ROUNDTRIPS=".$positionCases." PROJECTION_ROUNDTRIPS=".$projectionCases."\n";
require __DIR__.'/position-local-frame-batch.php';
require __DIR__.'/position-geodesy-part-2.php';
require __DIR__.'/position-geodesy-part-3.php';
require __DIR__.'/position-geodesy-part-4.php';
