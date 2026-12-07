<?php
// SPDX-License-Identifier: MIT
// Real private installed DEM envelopes and reviewed cached map -> linked
// owner camera and map using the exact same regional physical faces.
if(PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/calculation-fixture.php';
$source=calculation_fixture_source();
require_once $source.'/system/core/visualizer/terrain-region-preview.php';
$db=cms_db_connect(':memory:');
cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$n=0;
function region_view_check(bool $ok,string $why): void {
    global $n;if(!$ok) throw new LogicException($why);++$n;
}
function region_view_reject(callable $run,string $why): void {
    try {$run();} catch(InvalidArgumentException|DomainException|RuntimeException $e) {region_view_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
function region_view_install(PDO $db,int $x,string $west): string {
    $values=[];for($y=0;$y<5;++$y) {
        $line=[];for($i=0;$i<5;++$i) $line[]=(string)(10+2*$y+$x+$i);
        $values[]=$line;
    }
    $tile=['model_id'=>'mesh-fixture','revision'=>'tile-'.$x,'source_sha256'=>hash('sha256',(string)$x),
        'source_kind'=>'dtm','horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
        'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'0','longitude_west'=>$west,
            'latitude_step'=>'0.01','longitude_step'=>'0.01','periodic_longitude'=>false,'values_m'=>$values]];
    $record=['format'=>1,'operation'=>'block.position.terrain_heights','version'=>1,
        'provenance'=>['source'=>'synthetic installed window '.$x,'sha256'=>$tile['source_sha256']],
        'data'=>['terrain'=>$tile],'probe'=>['points'=>[['latitude'=>'0','longitude'=>$west]]]];
    $raw=cms_calculation_json($record);$sha=hash('sha256',$raw);
    cms_block_dataset_install($db,$raw,$sha);return $sha;
}
$a=region_view_install($db,0,'179.96');$b=region_view_install($db,4,'-180');
$spec=['region'=>['latitude_south'=>'0','longitude_west'=>'179.96','latitude_step'=>'0.01',
    'longitude_step'=>'0.01','rows'=>5,'columns'=>9],'anchor_longitude'=>'179.96','window_rows'=>5,'window_columns'=>5];
$post=['region_spec'=>json_encode($spec,JSON_THROW_ON_ERROR),'region_tiles'=>"1:$b\n0:$a",'region_stride'=>'2',
    'region_latitude'=>'0','region_longitude'=>'-180','region_height_m'=>'0','region_azimuth'=>'45',
    'region_elevation'=>'60','region_scale'=>'1'];
$labels=['title'=>'Regional terrain','description'=>'Synthetic fixture'];
$now=time();$before=cms_query($db,'SELECT COUNT(*) FROM core_records')->fetchColumn();
$r=cms_visualizer_region_request($post);
region_view_check(array_column($r['tiles'],'index')===[0,1]&&$r['map']===null,'Bound installed window browser selector');
$plain=cms_visualizer_region_owner_model($db,$r,$labels,$now);
region_view_check($plain['mesh']['state']==='complete'&&$plain['mesh']['represented_cells']===32&&
    $plain['display_faces']===16&&count($plain['browser']['objects'])===16&&
    $plain['datasets'][0]['dataset']['sha256']===$a,'Existing renderer receives one regional mesh');
$zoom=cms_visualizer_region_request(array_replace($post,['region_navigation'=>'zoom-in']));
region_view_check($zoom['stride']===0&&$zoom['viewport']===['column_start'=>1,'column_end'=>7,'row_start'=>0,'row_end'=>3],
    'Ground zoom submits an explicit cell viewport and selects auto stride');
$zoomed=cms_visualizer_region_owner_model($db,$zoom,$labels,$now);
region_view_check($zoomed['mesh']['viewport_cells']===18&&$zoomed['mesh']['represented_viewport_cells']===18&&
    $zoomed['mesh']['stride']===1,'Owner computes regional viewport mesh');
$pan=cms_visualizer_region_request(array_replace($post,['region_viewport'=>json_encode($zoom['viewport'],JSON_THROW_ON_ERROR),
    'region_navigation'=>'right']));
region_view_check($pan['viewport']['column_start']===2&&$pan['viewport']['column_end']===8,'Ground pan clamps at region edge');
$reset=cms_visualizer_region_request(array_replace($post,['region_viewport'=>json_encode($pan['viewport'],JSON_THROW_ON_ERROR),
    'region_navigation'=>'reset']));
region_view_check($reset['viewport']===['column_start'=>0,'column_end'=>8,'row_start'=>0,'row_end'=>4],'Ground reset');
foreach(['{"column_start":0,"column_end":9,"row_start":0,"row_end":4}','[]','{"column_start":0.5}'] as $bad)
    region_view_reject(fn()=>cms_visualizer_region_request(array_replace($post,['region_viewport'=>$bad])),'Invalid viewport');
$profileLabels=$labels+['distance'=>'Distance','height'=>'Height','latitude'=>'Latitude','longitude'=>'Longitude','state'=>'State'];
$profilePost=$post+['region_profile_mode'=>'route','terrain_waypoints'=>"0,179.96\n0,-180\n0,-179.96",'terrain_step'=>'1000'];
$profileView=cms_visualizer_region_owner_model($db,cms_visualizer_region_request($profilePost),$profileLabels,$now);
region_view_check($profileView['profile']['state']==='complete'&&$profileView['profile']['metrics']['sampled_ascent_m']==='8'&&
    $profileView['profile']['profile']['chart']!==null,'Owner regional route rendered by existing profile renderer');
$group=$profileView['selection'];$g=$group['binding']['groups'];
region_view_check(count($group['panels'])===2&&count($g)===count($profileView['profile']['samples'])&&
    $g[0]['members']===[['panel'=>0,'object_id'=>'station-0'],['panel'=>1,'object_id'=>'dot-0-0']],
    'Exact profile sample links the camera and chart without a map');
require_once $source.'/system/core/visualizer/terrain-region-evidence.php';
$identity=cms_visualizer_region_profile_identity($profileView);
$packet=cms_visualizer_region_evidence_packet($profileView,$identity,'3,1');
region_view_check(array_column($packet['selected_samples'],'sample_index')===[0,2]&&
    count($packet['sources'])===2&&$packet['sources'][0]['dataset_sha256']===$a&&
    $packet['full_profile_sample_metrics']===$profileView['profile']['metrics']&&
    !str_contains(cms_calculation_json($packet),'"values_m"'),'Only exact selected samples, profile metrics and source receipts');
foreach(['','0','1,1','999','1:2'] as $bad)
    region_view_reject(fn()=>cms_visualizer_region_evidence_packet($profileView,$identity,$bad),'Invalid sample selection');
region_view_reject(fn()=>cms_visualizer_region_evidence_packet($profileView,str_repeat('0',64),'1'),'Changed result identity');
$profileZoom=cms_visualizer_region_owner_model($db,cms_visualizer_region_request(
    array_replace($profilePost,['region_navigation'=>'zoom-in'])),$profileLabels,$now);
region_view_check($profileZoom['profile']['result_sha256']===$profileView['profile']['result_sha256']&&
    $profileZoom['result_sha256']!==$profileView['result_sha256'],'Profile is independent of viewport and display detail');
region_view_check(cms_visualizer_region_profile_identity($profileZoom)===$identity,'Evidence source independent of display detail');
$metricLabels=$labels+['metric_title'=>'Native metrics','metric_grid'=>'Cell grid','metric_map'=>'Reviewed map'];
$metricPost=$post+['region_surface_metric'=>'slope'];
$metric=cms_visualizer_region_owner_model($db,cms_visualizer_region_request($metricPost),$metricLabels,$now)['analysis'];
region_view_check($metric['state']==='complete'&&$metric['result']['available_cells']===32&&
    count($metric['browser']['objects'])===32&&$metric['map_state']==='grid','Native slope grid in owner preview');
$aspect=cms_visualizer_region_owner_model($db,cms_visualizer_region_request(array_replace($metricPost,
    ['region_surface_metric'=>'aspect','region_azimuth'=>'90','region_stride'=>'4'])),$metricLabels,$now)['analysis'];
region_view_check($aspect['result_sha256']===$metric['result_sha256']&&
    $aspect['browser']['scene_sha256']!==$metric['browser']['scene_sha256'],'Analytical values independent of metric presentation and LOD');
$rotated=cms_visualizer_region_owner_model($db,cms_visualizer_region_request(
    array_replace($post,['region_azimuth'=>'135','region_scale'=>'2'])),$labels,$now);
region_view_check($rotated['result_sha256']===$plain['result_sha256']&&
    $rotated['browser']['scene_sha256']!==$plain['browser']['scene_sha256'],'Camera changes only presentation');
foreach([['region_tiles'=>"0:$a\n0:$b"],['region_tiles'=>"0:$a\n1:$a"],['region_tiles'=>'0:../private'],
    ['region_spec'=>json_encode($spec+['terrain'=>[]],JSON_THROW_ON_ERROR)],['region_stride'=>'3']] as $patch)
    region_view_reject(fn()=>cms_visualizer_region_request(array_replace($post,$patch)),'Invalid regional browser input');
region_view_reject(fn()=>cms_visualizer_region_owner_model($db,cms_visualizer_region_request(
    array_replace($post,['region_tiles'=>"0:$b\n1:$a"])),$labels,$now),'Installed window not at selected index');
region_view_check(cms_query($db,'SELECT COUNT(*) FROM core_records')->fetchColumn()===$before,'Preview creates no records');

$chunk=static fn(string $type,string $data):string=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));
$png="\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',256,256,8,0,0,0,0)).
    $chunk('IDAT',gzcompress(str_repeat("\x00".str_repeat("\x55",256),256))).$chunk('IEND','');
$receipt=['bytes'=>strlen($png),'sha256'=>hash('sha256',$png)];
$extent=['south'=>'-0.05','north'=>'0.05','west'=>'179.94','east'=>'-179.94','zoom'=>12];
$review=['format'=>1,'provider'=>'fixture','revision'=>'r1','license'=>'Synthetic fixture',
    'attribution'=>'Synthetic & reviewed','url_template'=>'https://maps.example.test/{z}/{x}/{y}.png',
    'kind'=>'map-png','tile_pixels'=>256,'extent'=>$extent,'tiles'=>[]];
$plan=cms_core_api_call('block.position.web_map_tiles',$extent,null,1);
foreach($plan['tiles'] as $tile) $review['tiles'][]=['x'=>$tile['x'],'y'=>$tile['y']]+$receipt;
$catalogue=['format'=>1,'sources'=>[['id'=>'maps','kind'=>'xyz','valid_until'=>$now+600,
    'allow_display'=>true,'allow_download'=>true,'cache_bytes'=>strlen($png),'review'=>$review]]];
$raw=cms_calculation_json($catalogue);$hash=hash('sha256',$raw);
cms_geodata_catalog_replace($db,$raw,$hash,hash('sha256',''));
$dir=sps_data_path('private/geodata-tiles');if(!mkdir($dir,0700,true)) throw new RuntimeException('Cache fixture.');
chmod(dirname($dir),0700);
$calls=0;$read=static function($url,$authorize,...$args)use($png,&$calls):array {
    ++$calls;$authorize($url);return ['url'=>$url,'body'=>$png,'type'=>'image/png'];
};
$staged=cms_geodata_catalog_stage_map($db,$extent,'maps',$dir,$read,static fn():int=>$now);
$mapPost=$post+['region_map_source'=>'maps','region_map_catalogue'=>$hash];
$linked=cms_visualizer_region_owner_model($db,cms_visualizer_region_request($mapPost),$labels,$now);
$map=$linked['map'];$pair=$map['pair'];
region_view_check($linked['result_sha256']===$plain['result_sha256']&&$map['linked_faces']===16&&
    $map['drawn_faces']===16&&$map['omitted_faces']===0&&$linked['browser']===null&&
    $pair['source']['scene_sha256']===$plain['browser']['scene_sha256'],'Map and camera share identical regional physical faces');
region_view_check(array_column($pair['target']['layers'],'id')===['tiles','height-bands','attribution']&&
    count($pair['binding']['links'])===16&&$pair['binding']['links'][0]===['key'=>'face-0','source_id'=>'face-0','target_id'=>'face-0']&&
    str_contains($pair['target']['svg'],'Synthetic &amp; reviewed')&&!str_contains($pair['target']['svg'],'maps.example.test')&&$calls===1,
    'Existing linked-browser contract, private cache and attribution');
region_view_reject(fn()=>cms_visualizer_region_owner_model($db,cms_visualizer_region_request($mapPost),$labels,$now+600),
    'Expired map cannot be displayed');
region_view_reject(fn()=>cms_visualizer_region_owner_model($db,cms_visualizer_region_request(
    array_replace($mapPost,['region_map_catalogue'=>str_repeat('0',64)])),$labels,$now),'Stale map catalogue');
$triple=cms_visualizer_region_owner_model($db,cms_visualizer_region_request($profilePost+
    ['region_map_source'=>'maps','region_map_catalogue'=>$hash]),$profileLabels,$now);
$group=$triple['selection'];$station=array_values(array_filter($group['binding']['groups'],static fn($g)=>$g['key']==='station-0'))[0];
region_view_check(count($group['panels'])===3&&$station['members']===[
    ['panel'=>0,'object_id'=>'station-0'],['panel'=>1,'object_id'=>'station-0'],['panel'=>2,'object_id'=>'dot-0-0']],
    'Reviewed map, camera and profile share exact source station');
region_view_check($triple['profile']['result_sha256']===$profileView['profile']['result_sha256'],'Map does not change profile calculation');
$badGroup=['key'=>'bad','members'=>[['panel'=>0,'scene_sha256'=>str_repeat('0',64),'object_id'=>'station-0'],
    ['panel'=>1,'scene_sha256'=>$group['panels'][1]['scene_sha256'],'object_id'=>'station-0']]];
region_view_reject(fn()=>cms_visualizer_browser_selection_group($group['panels'],[$badGroup]),'Stale scene selection refused');
$local=cms_core_api_call('block.position.terrain_local_points',['origin'=>$r['origin'],'points'=>[
    ['latitude'=>'0','longitude'=>'-180','height_m'=>'14'],['latitude'=>'0','longitude'=>'0','height_m'=>'14']]],null,1);
region_view_check($local['points'][0]['state']==='ok'&&abs((float)$local['points'][0]['vector_m'][2]-14)<1e-7&&
    $local['points'][1]===['state'=>'outside-range','vector_m'=>[]],'Position local point projection and explicit range refusal');
$metricMap=cms_visualizer_region_owner_model($db,cms_visualizer_region_request($mapPost+
    ['region_surface_metric'=>'slope']),$metricLabels,$now)['analysis'];
region_view_check($metricMap['result_sha256']===$metric['result_sha256']&&$metricMap['map_state']==='reviewed-map'&&
    $metricMap['omitted_map_cells']===0&&str_contains($metricMap['browser']['svg'],'Synthetic &amp; reviewed'),
    'Native metrics use the reviewed raster frame and same exact calculation');
$path=$dir.'/'.$receipt['sha256'].'.png';$tampered=$png;$tampered[20]=chr(ord($tampered[20])^1);file_put_contents($path,$tampered);
region_view_reject(fn()=>cms_visualizer_region_owner_model($db,cms_visualizer_region_request($mapPost),$labels,$now),
    'Corrupt staged tile refused');
echo "POSITION_TERRAIN_REGION_VIEW=PASS checks=$n\n";
