<?php
// SPDX-License-Identifier: MIT
// Native reviewed catalogue routing, deterministic plan and planned-window
// preparation. No live sources, production data or automatic installation.
if(PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/calculation-fixture.php';
$source=calculation_fixture_source();
require_once $source.'/system/core/geodata-terrain-routing.php';
$db=cms_db_connect(':memory:');
cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$n=0;
function route_plan_check(bool $ok,string $why): void {
    global $n;if(!$ok) throw new LogicException($why);++$n;
}
function route_plan_reject(callable $run,string $why): void {
    try {$run();} catch(InvalidArgumentException|DomainException|RuntimeException $e) {route_plan_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
function route_plan_install(PDO $db,string $id,array $tile): array {
    $tile['revision']=$id;$tile['source_sha256']=hash('sha256',$id);
    $record=['format'=>1,'operation'=>'block.position.terrain_heights','version'=>1,
        'provenance'=>['source'=>'synthetic terrain '.$id,'sha256'=>$tile['source_sha256']],
        'data'=>['terrain'=>$tile],'probe'=>['points'=>[['latitude'=>$tile['grid']['latitude_south'],
            'longitude'=>$tile['grid']['longitude_west']]]]];
    $raw=cms_calculation_json($record);$sha=hash('sha256',$raw);
    cms_block_dataset_install($db,$raw,$sha);
    return ['id'=>$id,'kind'=>'terrain-heights','valid_until'=>2000,'allow_display'=>true,
        'dataset_sha256'=>$sha,'license'=>'Fixture license','attribution'=>'Synthetic tile '.$id];
}
$a=['model_id'=>'routing-fixture','revision'=>'a','source_sha256'=>str_repeat('a',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'0','longitude_west'=>'179',
    'latitude_step'=>'1','longitude_step'=>'1','periodic_longitude'=>false,
    'values_m'=>[['10',null,'30'],['40','50','60']]]];
$b=$a;$b['grid']['longitude_west']='-179';$b['grid']['values_m']=[['30','31','32'],['60','61','62']];
$east=route_plan_install($db,'east',$b);$west=route_plan_install($db,'west',$a);
$mis=$b;$mis['grid']['longitude_west']='-178.75';
$other=$b;$other['model_id']='other-model';
$dsm=$b;$dsm['source_kind']='dsm';
$outside=$b;$outside['grid']['longitude_west']='20';
$catalogue=['format'=>1,'sources'=>[$west,$east,array_replace($east,['id'=>'east-copy']),
    route_plan_install($db,'misaligned',$mis),route_plan_install($db,'other',$other),
    route_plan_install($db,'surface',$dsm),route_plan_install($db,'outside',$outside),
    array_replace($west,['id'=>'disabled','allow_display'=>false]),
    array_replace($east,['id'=>'expired','valid_until'=>1000])]];
$raw=cms_calculation_json($catalogue);$hash=hash('sha256',$raw);
cms_geodata_catalog_replace($db,$raw,$hash,hash('sha256',''));
$request=['catalogue_sha256'=>$hash,'model_id'=>'routing-fixture','source_kind'=>'dtm','anchor_longitude'=>'179',
    'region'=>['latitude_south'=>'0','longitude_west'=>'179','latitude_step'=>'1','longitude_step'=>'1','rows'=>2,'columns'=>5],
    'window_rows'=>2,'window_columns'=>3];
$before=cms_query($db,'SELECT COUNT(*) FROM core_records')->fetchColumn();
$p=cms_geodata_region_plan($db,$request,1000);$copy=$p;unset($copy['plan_sha256']);
route_plan_check($p['plan_sha256']===cms_calculation_digest($copy)&&$p['state']==='complete-footprint'&&
    $p['coverage']==='source-footprints-only'&&$p['footprint_nodes']===10&&count($p['windows'])===2,
    'Canonical read-only plan from installed sources');
route_plan_check(array_column($p['sources'],'id')===['east','west']&&$p['sources'][0]['dataset_sha256']===$east['dataset_sha256']&&
    $p['sources'][0]['license']==='Fixture license'&&$p['sources'][1]['attribution']==='Synthetic tile west',
    'Exact approved source identity and provenance');
route_plan_check(array_column($p['excluded'],'reason','id')===['disabled'=>'display-disabled','east-copy'=>'duplicate-dataset',
    'expired'=>'expired','misaligned'=>'misaligned','other'=>'incompatible-reference','outside'=>'outside-region',
    'surface'=>'incompatible-reference'],'No automatic mixing of incompatible, stale or duplicate sources');
route_plan_check($p['windows'][0]['preparable']&&$p['windows'][1]['preparable']&&
    $p['windows'][0]['sources']===['east','west']&&$p['windows'][1]['sources']===['east','west']&&
    $p['windows'][0]['source_bytes']===$p['sources'][0]['bytes']+$p['sources'][1]['bytes']&&
    $p['windows'][0]['valid_until']===2000,'Per-window source/byte budgets and shared edge routing');
route_plan_check(cms_geodata_region_plan($db,$request,1001)===$p&&
    cms_query($db,'SELECT COUNT(*) FROM core_records')->fetchColumn()===$before,
    'Plan is deterministic while approvals are unchanged and writes nothing');
$dir=DR.'/routing-output';if(!mkdir($dir,0700)) throw new RuntimeException('Fixture directory.');
$prepare=['plan_request'=>$request,'plan_sha256'=>$p['plan_sha256'],'window_index'=>0,
    'operation'=>'terrain_heights','probe'=>['points'=>[['latitude'=>'0','longitude'=>'-179']]]];
$cacheRequest=['catalogue_sha256'=>$hash,'sources'=>$p['windows'][0]['sources'],
    'anchor_longitude'=>$request['anchor_longitude'],'window'=>$p['windows'][0]['window'],
    'operation'=>'terrain_heights','probe'=>$prepare['probe']];
$cold=cms_geodata_region_prepare($db,$cacheRequest,1000,true);
$warm=cms_geodata_region_prepare($db,$cacheRequest,1001,true);
route_plan_check($cold['cache_state']==='stored'&&$warm['cache_state']==='hit'&&
    $cold['envelope_bytes']===$warm['envelope_bytes']&&
    $cold['receipt']===$warm['receipt']&&
    cms_geodata_region_prepare($db,$cacheRequest,1001)===array_intersect_key($warm,array_flip(['receipt','envelope_bytes'])),
    'Persistent window cache preserves exact reviewed envelope and probe');
$cacheDir=cms_geodata_region_cache_dir(false);
$key=cms_geodata_region_cache_key(cms_geodata_region_request($cacheRequest),$cold['receipt']['sources']);
$slot=$cacheDir.'/'.substr($key,0,1).'.json';
route_plan_check(is_file($slot)&&(fileperms($slot)&0077)===0,'Private cache file permissions');
$anotherProbe=$cacheRequest;$anotherProbe['probe']=['points'=>[['latitude'=>'0','longitude'=>'179']]];
$probeChange=cms_geodata_region_prepare($db,$anotherProbe,1001,true);
route_plan_check($probeChange['cache_state']==='hit'&&$probeChange['envelope_bytes']!==$warm['envelope_bytes']&&
    $probeChange['receipt']['probe_result_sha256']!==$warm['receipt']['probe_result_sha256'],
    'Cache only holds prepared mosaic, not old operation probe or envelope');
file_put_contents($slot,'{"format":1}');
$recovered=cms_geodata_region_prepare($db,$cacheRequest,1002,true);
route_plan_check($recovered['cache_state']==='stored'&&
    $recovered['envelope_bytes']===$cold['envelope_bytes'],'Corrupt derivative is rebuilt');
unlink($slot);
$lock=sps_storage_lock($cacheDir.'/write.lock',true);
try {$busy=cms_geodata_region_prepare($db,$cacheRequest,1002,true);}
finally {fclose($lock);}
route_plan_check($busy['cache_state']==='bypass'&&
    $busy['envelope_bytes']===$cold['envelope_bytes'],'Busy cache never blocks reviewed computation');
$recovered=cms_geodata_region_prepare($db,$cacheRequest,1002,true);
route_plan_reject(fn()=>cms_geodata_region_prepare($db,$cacheRequest,2000),'Cache cannot bypass source expiry');
route_plan_check($recovered['cache_state']==='stored'&&
    cms_query($db,'SELECT COUNT(*) FROM core_records')->fetchColumn()===$before,
    'Persistent derivative does not install a dataset or write database records');
$one=cms_geodata_region_publish_planned($db,$prepare,$dir.'/one.json',static fn():int=>1000);
$two=cms_geodata_region_publish_planned($db,array_replace($prepare,['window_index'=>1]),$dir.'/two.json',static fn():int=>1000);
$g1=json_decode(file_get_contents($dir.'/one.json'),true,32,JSON_THROW_ON_ERROR)['data']['terrain']['grid'];
$g2=json_decode(file_get_contents($dir.'/two.json'),true,32,JSON_THROW_ON_ERROR)['data']['terrain']['grid'];
route_plan_check($one['plan_sha256']===$p['plan_sha256']&&$one['window_index']===0&&$two['window_index']===1&&
    $one['footprint_nodes']===6&&$one['available_nodes']===5&&$one['mosaic_state']==='partial'&&
    $two['mosaic_state']==='complete'&&$two['available_nodes']===6,'Actual measured coverage separate from plan');
route_plan_check(array_column($g1['values_m'],2)===array_column($g2['values_m'],0)&&
    array_column($g1['values_m'],2)===['30','60']&&$g1['values_m'][0][1]===null&&
    cms_query($db,'SELECT COUNT(*) FROM core_records')->fetchColumn()===$before,
    'Published neighboring windows agree on the seam and do not install data');
foreach([['plan_sha256'=>str_repeat('0',64)],['window_index'=>2],['probe'=>['terrain'=>$a]]] as $patch)
    route_plan_reject(fn()=>cms_geodata_region_publish_planned($db,array_replace($prepare,$patch),$dir.'/bad.json',static fn():int=>1000),
        'Tampered or unavailable planned window refused');
route_plan_reject(fn()=>cms_geodata_region_publish_planned($db,$prepare,$dir.'/expired.json',static fn():int=>2000),
    'Source expiry invalidates plan before publication');
$catalogue['sources'][0]['allow_display']=false;$raw=cms_calculation_json($catalogue);$next=hash('sha256',$raw);
cms_geodata_catalog_replace($db,$raw,$next,$hash);
route_plan_reject(fn()=>cms_geodata_region_publish_planned($db,$prepare,$dir.'/stale.json',static fn():int=>1000),
    'Catalogue replacement invalidates the plan');
route_plan_reject(fn()=>cms_geodata_region_prepare($db,$cacheRequest,1000),'Warm cache cannot bypass catalogue replacement');
$new=cms_geodata_region_plan($db,array_replace($request,['catalogue_sha256'=>$next]),1000);
route_plan_check($new['state']==='partial-footprint'&&$new['footprint_nodes']===6&&
    $new['plan_sha256']!==$p['plan_sha256']&&array_column($new['sources'],'id')===['east'],
    'Replanning respects revocation');
route_plan_check(!file_exists($dir.'/bad.json')&&!file_exists($dir.'/expired.json')&&!file_exists($dir.'/stale.json'),
    'Rejected preparation leaves no candidate');
unlink($dir.'/one.json');unlink($dir.'/two.json');rmdir($dir);
echo "POSITION_REVIEWED_TERRAIN_ROUTING=PASS checks=$n\n";
