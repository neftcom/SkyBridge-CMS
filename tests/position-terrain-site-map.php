<?php
// SPDX-License-Identifier: MIT
// Native isolated fixture: reviewed catalogue -> staged immutable tiles ->
// installed DEM -> one sampled profile -> linked browser scene.
if(PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/calculation-fixture.php';
$source=calculation_fixture_source();
require_once $source.'/system/core/visualizer/terrain-preview.php';
$db=cms_db_connect(':memory:');
cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$n=0;
function terrain_map_check(bool $ok,string $why): void {
    global $n;if(!$ok) throw new LogicException($why);++$n;
}
function terrain_map_reject(callable $run,string $why): void {
    try {$run();} catch(DomainException|InvalidArgumentException|RuntimeException $e) {terrain_map_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
function terrain_map_install(PDO $db,string $operation,array $terrain,array $probe): string {
    $record=['format'=>1,'operation'=>$operation,'version'=>1,
        'provenance'=>['source'=>'synthetic reviewed elevation','sha256'=>$terrain['source_sha256']],
        'data'=>['terrain'=>$terrain],'probe'=>$probe];
    $bytes=json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    $digest=hash('sha256',$bytes);
    cms_block_dataset_install($db,$bytes,$digest);
    return $digest;
}
$terrain=['model_id'=>'map-fixture','revision'=>'r1','source_sha256'=>str_repeat('a',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
    'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'-0.01','longitude_west'=>'0',
    'latitude_step'=>'0.01','longitude_step'=>'0.01','periodic_longitude'=>false,
    'values_m'=>[['10','10','10'],['20','20','20'],['30','30','30']]]];
$waypoints=[['latitude'=>'0','longitude'=>'0'],['latitude'=>'0','longitude'=>'0.02']];
$route='block.position.terrain_route_section';
$probe=['waypoints'=>$waypoints,'max_step_m'=>'600'];
$digest=terrain_map_install($db,$route,$terrain,$probe);
$labels=['title'=>'Terrain profile','description'=>'Synthetic DEM','distance'=>'Offset (m)',
    'height'=>'Height (m)','latitude'=>'Latitude','longitude'=>'Longitude','state'=>'Coverage'];
$post=['terrain_mode'=>'route','terrain_sha256'=>$digest,'terrain_waypoints'=>"0,0\n0,0.02",'terrain_step'=>'600'];
$plain=cms_visualizer_terrain_owner_model($db,cms_visualizer_terrain_request($post),$labels);
$chunk=static fn(string $type,string $data):string=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));
$png="\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',256,256,8,0,0,0,0)).
    $chunk('IDAT',gzcompress(str_repeat("\x00".str_repeat("\x55",256),256))).$chunk('IEND','');
$receipt=['bytes'=>strlen($png),'sha256'=>hash('sha256',$png)];
$extent=['south'=>'-0.05','north'=>'0.05','west'=>'-0.05','east'=>'0.05','zoom'=>12];
$review=['format'=>1,'provider'=>'fixture','revision'=>'r1','license'=>'Synthetic fixture',
    'attribution'=>'Synthetic & reviewed','url_template'=>'https://maps.example.test/{z}/{x}/{y}.png',
    'kind'=>'map-png','tile_pixels'=>256,'extent'=>$extent,'tiles'=>[]];
foreach([2047,2048] as $x) foreach([2047,2048] as $y) $review['tiles'][]=['x'=>$x,'y'=>$y]+$receipt;
$now=time();$valid=$now+600;
$record=['format'=>1,'sources'=>[['id'=>'maps','kind'=>'xyz','valid_until'=>$valid,
    'allow_display'=>true,'allow_download'=>true,'cache_bytes'=>strlen($png),'review'=>$review]]];
$encode=static fn(array $r):string=>json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
$bytes=$encode($record);$catalogue=hash('sha256',$bytes);
cms_geodata_catalog_replace($db,$bytes,$catalogue,hash('sha256',''));
$inventory=cms_geodata_site_map_inventory($db,$now);
terrain_map_check($inventory['sha256']===$catalogue&&array_column($inventory['sources'],'id')===['maps']&&
    !str_contains($encode($inventory),'https://'),'Owner inventory omits URLs and raw descriptors');
require_once $source.'/system/core/visualizer/sky-map.php';
$observer=['latitude'=>'0','longitude'=>'0.01','height_m'=>'40'];
$skySelection=cms_visualizer_sky_map_request(['sky_map_source'=>'maps','sky_map_catalogue'=>$catalogue]);
terrain_map_reject(fn()=>cms_visualizer_sky_map($db,$observer,$skySelection,null,$now),'Observation map requires staged bytes');
$mapPost=$post+['terrain_map_source'=>'maps','terrain_map_catalogue'=>$catalogue,
    'terrain_map_relief'=>'1','terrain_map_levels'=>'15,25'];
$request=cms_visualizer_terrain_request($mapPost);
terrain_map_reject(fn()=>cms_visualizer_terrain_owner_model($db,$request,$labels),'Missing staged cache refused');
$dir=sps_data_path('private/geodata-tiles');
if(!mkdir($dir,0700,true)) throw new RuntimeException('Cannot create private fixture cache.');
chmod(dirname($dir),0700);
$calls=0;
$read=static function($url,$authorize,...$args)use($png,&$calls):array {
    ++$calls;$authorize($url);return ['url'=>$url,'body'=>$png,'type'=>'image/png'];
};
$staged=cms_geodata_catalog_stage_map($db,$extent,'maps',$dir,$read,static fn():int=>$now);
terrain_map_check($calls===1&&$staged['downloaded']===1&&$staged['reused']===3,'Shared immutable tile bytes staged once');
$skyMesh=cms_core_api_call('block.position.terrain_region_mesh',[
    'region'=>['latitude_south'=>'-0.01','longitude_west'=>'0','latitude_step'=>'0.01','longitude_step'=>'0.01','rows'=>3,'columns'=>3],
    'anchor_longitude'=>'0','window_rows'=>3,'window_columns'=>3,'tiles'=>[['index'=>0,'terrain'=>$terrain]],
    'origin'=>$observer,'stride'=>1],null,1);
$skyTerrain=['mesh'=>$skyMesh];
$skyMap=cms_visualizer_sky_map($db,$observer,$skySelection,$skyTerrain,$now);
terrain_map_check($skyMap['observer_state']==='ok'&&$skyMap['terrain_state']==='complete'&&$skyMap['drawn_faces']===8&&
    $skyMap['terrain_sha256']===hash('sha256',cms_visualizer_dataset_bytes($skyMesh))&&
    substr_count($skyMap['svg'],'data:image/png;base64,')===4&&str_contains($skyMap['svg'],'data-object-id="observer"')&&
    str_contains($skyMap['svg'],'Synthetic &amp; reviewed')&&!str_contains($skyMap['svg'],'maps.example.test')&&$calls===1,
    'Observation map binds exact observer, same terrain, reviewed imagery and attribution');
terrain_map_reject(fn()=>cms_visualizer_sky_map($db,array_replace($observer,['height_m'=>'41']),$skySelection,$skyTerrain,$now),
    'Reject a different DEM origin');
terrain_map_reject(fn()=>cms_visualizer_sky_map($db,$observer,$skySelection,null,$valid),'Expired observation map refused');
$model=cms_visualizer_terrain_owner_model($db,$request,$labels);
$map=$model['map'];$pair=$map['pair'];
terrain_map_check($model['result_sha256']===$plain['result_sha256']&&
    $model['profile']['dataset_sha256']===$plain['profile']['dataset_sha256'],'Map preserves exact profile and result identity');
terrain_map_check($map['coverage']['linked_points']===5&&$map['coverage']['drawn_faces']===8&&
    $map['coverage']['outside_points']===0&&$map['coverage']['omitted_contours']===0&&
    array_column($pair['target']['layers'],'id')===['tiles','height-bands','contours','route','stations','attribution'],
    'One linked chart and independently switchable map layers');
terrain_map_check($pair['source']['scene_sha256']===$model['profile']['chart']['scene_sha256']&&
    $pair['binding']['links'][2]['target_id']==='station-2'&&
    substr_count($pair['target']['svg'],'data:image/png;base64,')===4&&
    str_contains($pair['target']['svg'],'Synthetic &amp; reviewed')&&
    !str_contains($pair['target']['svg'],'maps.example.test')&&$calls===1,'Verified cache-only browser model');
$crossOp='block.position.terrain_cross_sections';
$crossProbe=['waypoints'=>$waypoints,'station_step_m'=>'1000','half_width_m'=>'300','samples_per_side'=>2];
$crossDigest=terrain_map_install($db,$crossOp,$terrain,$crossProbe);
$cross=array_replace($mapPost,['terrain_mode'=>'cross','terrain_sha256'=>$crossDigest,'terrain_step'=>'1000',
    'terrain_half_width'=>'300','terrain_side'=>'2','terrain_section'=>'2']);
$crossModel=cms_visualizer_terrain_owner_model($db,cms_visualizer_terrain_request($cross),$labels);
terrain_map_check($crossModel['station_m']==='1000'&&$crossModel['map']['coverage']['linked_points']===5&&
    $crossModel['profile']['dataset']['rows'][0][0]==='-300','Cross-section binds the selected physical sample set');
$missing=$terrain;$missing['grid']['values_m'][1][1]=null;$missing['revision']='r2';
$missingDigest=terrain_map_install($db,$route,$missing,$probe);
$partial=cms_visualizer_terrain_owner_model($db,cms_visualizer_terrain_request(
    array_replace($mapPost,['terrain_sha256'=>$missingDigest])),$labels);
terrain_map_check($partial['state']==='partial'&&$partial['map']['coverage']['linked_points']===2&&
    $partial['map']['coverage']['missing_cells']===4&&$partial['map']['coverage']['drawn_faces']===0,
    'No fabricated chart links or faces for missing elevation');
$outside=cms_visualizer_terrain_owner_model($db,cms_visualizer_terrain_request(
    array_replace($mapPost,['terrain_waypoints'=>"0.03,0\n0.03,0.02"])),$labels);
terrain_map_check($outside['profile']['chart']===null&&$outside['map']['pair']===null&&
    $outside['map']['browser']!==null&&$outside['map']['coverage']['linked_points']===0,
    'Unavailable elevation retains geographic map without invented profile');
foreach([['terrain_map_source'=>'../maps'],['terrain_map_levels'=>'25,15'],
    ['terrain_map_source'=>'','terrain_map_relief'=>'1']] as $patch)
    terrain_map_reject(fn()=>cms_visualizer_terrain_request(array_replace($mapPost,$patch)),'Invalid map selection');
terrain_map_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_geodata_site_map_select_inside($db,'maps',$catalogue,$valid)),
    'Expired source refused before file read');
$record['sources'][0]['allow_download']=false;$bytes=$encode($record);$next=hash('sha256',$bytes);
cms_geodata_catalog_replace($db,$bytes,$next,$catalogue);
terrain_map_reject(fn()=>cms_visualizer_terrain_owner_model($db,$request,$labels),'Stale catalogue receipt refused');
terrain_map_reject(fn()=>cms_visualizer_sky_map($db,$observer,$skySelection,null,$now),'Stale observation map receipt refused');
$nextRequest=cms_visualizer_terrain_request(array_replace($mapPost,['terrain_map_catalogue'=>$next]));
terrain_map_check(cms_visualizer_terrain_owner_model($db,$nextRequest,$labels)['map']['coverage']['linked_points']===5&&$calls===1,
    'Display permission independent of download permission');
$file=$dir.'/'.$receipt['sha256'].'.png';$tampered=$png;$tampered[20]=chr(ord($tampered[20])^1);
file_put_contents($file,$tampered);
terrain_map_reject(fn()=>cms_visualizer_terrain_owner_model($db,$nextRequest,$labels),'Same-size corrupt cache refused');
terrain_map_reject(fn()=>cms_visualizer_sky_map($db,$observer,['id'=>'maps','catalogue_sha256'=>$next],null,$now),'Corrupt observation imagery refused');
$record['sources'][0]['allow_display']=false;$bytes=$encode($record);$last=hash('sha256',$bytes);
cms_geodata_catalog_replace($db,$bytes,$last,$next);
terrain_map_check(cms_geodata_site_map_inventory($db,$now)['sources']===[],'Display revocation removes source');
terrain_map_reject(fn()=>cms_visualizer_terrain_owner_model($db,cms_visualizer_terrain_request(
    array_replace($mapPost,['terrain_map_catalogue'=>$last])),$labels),'Revoked map source refused');
echo "POSITION_TERRAIN_SITE_MAP=PASS checks=$n\n";
