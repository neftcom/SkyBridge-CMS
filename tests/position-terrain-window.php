<?php
// SPDX-License-Identifier: MIT
// Typed regional grid windows. No installed site, no external DEM.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
$n=0;
function window_check(bool $ok,string $why): void {
    global $n;if(!$ok) throw new LogicException($why);++$n;
}
function window_reject(callable $run,string $why): void {
    try {$run();} catch(InvalidArgumentException $e) {window_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
$call=static fn(array $in):array=>cms_core_api_call('block.position.terrain_mosaic',$in,null,1);
$a=['model_id'=>'regional-fixture','revision'=>'a','source_sha256'=>str_repeat('a',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>'5','grid'=>['latitude_south'=>'0','longitude_west'=>'179',
    'latitude_step'=>'1','longitude_step'=>'1','periodic_longitude'=>false,
    'values_m'=>[['10','20','30'],['40','50','60'],['70','80','90']]]];
$b=$a;$b['revision']='b';$b['source_sha256']=str_repeat('b',64);$b['grid']['longitude_west']='-179';
$b['grid']['values_m']=[['30','31','32'],['60','61','62'],['90','91','92']];
$legacy=['tiles'=>[$a,$b],'anchor_longitude'=>'179'];
$all=$call($legacy);
$oldDigest=hash('sha256',json_encode(['179',[$a,$b]],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
window_check($all['algorithm']==='aligned-ellipsoidal-point-mosaic-v1'&&$all['input_sha256']===$oldDigest&&
    $all['terrain']['grid']['values_m']===[['10','20','30','31','32'],['40','50','60','61','62'],['70','80','90','91','92']],
    'Existing whole-mosaic numerical result and digest are unchanged');
$window=['latitude_south'=>'1','longitude_west'=>'-180','latitude_step'=>'1','longitude_step'=>'1','rows'=>2,'columns'=>4];
$in=$legacy+['window'=>$window];
$m=$call($in);$grid=$m['terrain']['grid'];
window_check($m['algorithm']==='aligned-ellipsoidal-point-window-v1'&&$m['state']==='complete'&&
    $m['total_nodes']===8&&$m['available_nodes']===8&&$grid['longitude_west']==='-180'&&
    $grid['latitude_south']==='1'&&$grid['values_m']===[['50','60','61','62'],['80','90','91','92']],
    'Exact clipped window across antimeridian');
window_check($m['terrain']['vertical_accuracy_m']===null&&$m['terrain']['source_sha256']===$m['input_sha256']&&
    $m['terrain']['revision']==='mosaic-sha256:'.$m['input_sha256']&&
    $m['input_sha256']===hash('sha256',json_encode(['179',[$a,$b],$window],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)),
    'Derived provenance, no inherited accuracy claim');
$other=$call(array_replace($in,['tiles'=>[$b,$a]]));
window_check($other['terrain']['grid']===$grid,'Explicit window independent of input tile order');
$half=cms_core_api_call('block.position.terrain_heights',['terrain'=>$m['terrain'],
    'points'=>[['latitude'=>'1.5','longitude'=>'-179.5']]],null,1);
window_check($half['samples'][0]['state']==='ok'&&abs((float)$half['samples'][0]['height_m']-70)<1e-10,
    'The common bilinear sampler crosses the joined seam');
$gap=$in;$gap['window']['longitude_west']='178';$gap['window']['columns']=7;
$missing=$call($gap);
window_check($missing['state']==='partial'&&$missing['total_nodes']===14&&$missing['available_nodes']===10&&
    $missing['terrain']['grid']['values_m'][0]===[null,'40','50','60','61','62',null],
    'Window holes remain null');
$none=$in;$none['window']['longitude_west']='20';
$empty=$call($none);
window_check($empty['state']==='unavailable'&&$empty['available_nodes']===0&&
    $empty['terrain']['grid']['values_m']===array_fill(0,2,array_fill(0,4,null)),
    'An empty window never invents elevations');
$only=$in;$only['window']['longitude_west']='-177';$only['window']['columns']=2;
$edge=$call($only);
window_check($edge['available_nodes']===2&&$edge['terrain']['grid']['values_m']===[['62',null],['92',null]],
    'A single intersecting node column is retained');
$bad=$in;$bad['tiles'][1]['grid']['values_m'][1][0]='61';
window_reject(fn()=>$call($bad),'Conflicting overlapping measurements');
$bad=$in;$bad['tiles'][1]['grid']['longitude_west']='-178.9';
window_reject(fn()=>$call($bad),'Misaligned intersecting tile');
$bad=$in;$bad['tiles'][1]['source_kind']='dsm';
window_reject(fn()=>$call($bad),'DTM and DSM cannot be mixed');
$bad=$in;$bad['tiles'][1]['vertical_reference']='orthometric';$bad['tiles'][1]['vertical_datum']='fixture-geoid';
window_reject(fn()=>$call($bad),'Ellipsoidal and orthometric heights cannot be mixed');
$nodata=$in;$nodata['tiles'][0]['grid']['values_m'][1][2]=null;
window_check($call($nodata)['terrain']['grid']===$grid,'Valid overlap can replace source no-data at the identical node');
foreach([['columns'=>257],['rows'=>256,'columns'=>256],['latitude_south'=>'89','rows'=>2],
    ['longitude_step'=>'90','columns'=>3],['longitude_step'=>'0']] as $patch)
    window_reject(fn()=>$call(array_replace($in,['window'=>array_replace($window,$patch)])),'Invalid output window');
$many=[];for($i=0;$i<17;++$i) {
    $t=$a;$t['revision']='tile-'.$i;$t['source_sha256']=hash('sha256',(string)$i);
    $t['grid']['longitude_west']=(string)($i*2);
    $t['grid']['values_m']=[['10','10','10'],['20','20','20']];
    $many[]=$t;
}
$regional=['tiles'=>$many,'anchor_longitude'=>'0'];
window_reject(fn()=>$call($regional),'Whole mosaic retains original source-count bound');
$regional['window']=['latitude_south'=>'0','longitude_west'=>'15','latitude_step'=>'1',
    'longitude_step'=>'1','rows'=>2,'columns'=>4];
$local=$call($regional);
window_check($local['state']==='complete'&&$local['total_nodes']===8&&count($local['source_tiles'])===17&&
    $local['terrain']['grid']['values_m']===[['10','10','10','10'],['20','20','20','20']],
    'A larger source inventory supplies a bounded window without retaining a full regional grid');
echo "POSITION_TERRAIN_WINDOW=PASS checks=$n\n";
