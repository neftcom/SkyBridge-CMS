<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('astro_provider_check')) exit(2);
$westernNatal=mod_astro_calculations__chart(array_replace($input,['profile'=>'western-natal']),$p);
$westernFacts=mod_astro_calculations__facts($westernNatal);
astro_provider_check($westernNatal['profile']['houses']==='placidus'&&$westernFacts['western_natal']['body_count']===10,'Real provider western natal Placidus');
echo "ASTRO_WESTERN_NATAL_PROVIDER=PASS\n";

// Canonical deployment-only, using the real pinned ephemeris provider.
// Preserve the isolated/canonical stdout parity contract.
if($root===mod_astro_calculations__candidate_root()) {
    require_once dirname(__DIR__).'/system/core/visualizer/terrain-region-metric-view.php';
    require_once dirname(__DIR__).'/system/core/visualizer/terrain-region-evidence.php';
    $terrainFixture=['model_id'=>'sun-fixture','revision'=>'flat','source_sha256'=>str_repeat('c',64),
        'source_kind'=>'dtm','horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal',
        'vertical_datum'=>'WGS84-ellipsoid','grid_registration'=>'point','vertical_accuracy_m'=>null,
        'grid'=>['latitude_south'=>'-0.01','longitude_west'=>'-0.01','latitude_step'=>'0.01','longitude_step'=>'0.01',
            'periodic_longitude'=>false,'values_m'=>array_fill(0,3,array_fill(0,3,'10'))]];
    $terrainShared=['region'=>['latitude_south'=>'-0.01','longitude_west'=>'-0.01','latitude_step'=>'0.01',
        'longitude_step'=>'0.01','rows'=>3,'columns'=>3],'anchor_longitude'=>'0','window_rows'=>3,'window_columns'=>3,
        'tiles'=>[['index'=>0,'terrain'=>$terrainFixture]]];
    $terrainView=['column_start'=>0,'column_end'=>2,'row_start'=>0,'row_end'=>2];
    $terrainLabels=['metric_title'=>'Solar candidate','metric_grid'=>'Native cell grid','metric_map'=>'Reviewed map'];
    $terrainContext=CmsCoreApiContext::anonymous();
    $noon=cms_core_api_call('block.position.utc',['utc'=>'2026-03-20T12:00:00Z'],null,1)['timestamp'];
    $terrainRequest=['surface_metric'=>'solar-shadow','viewport'=>$terrainView,
        'solar'=>['utc'=>$noon,'distances_m'=>['10','50','100']]];
    $shadowMap=cms_visualizer_region_metric_model($terrainShared,$terrainRequest,null,$terrainContext,$terrainLabels);
    $shadowResult=$shadowMap['result'];
    astro_provider_check($shadowMap['state']==='complete'&&$shadowMap['map_state']==='grid'&&
        $shadowResult['sampled_clear_cells']===4&&$shadowResult['unknown_cells']===0&&
        count($shadowMap['browser']['objects'])===4,'Provider-backed native solar map on flat equatorial terrain');
    foreach($shadowResult['cells'] as $cell) astro_provider_check((float)$cell['sampled_direct_factor']>0.95&&
        $cell['available_radial_samples']===3,'Daytime native solar shadow calculation');
    $terrainModel=['analysis'=>$shadowMap,'datasets'=>[['index'=>0,'dataset'=>['sha256'=>str_repeat('d',64)]]]];
    $terrainIdentity=cms_visualizer_region_surface_identity($terrainModel);
    $solarPacket=cms_visualizer_region_surface_packet($terrainModel,$terrainIdentity,'3,1');
    astro_provider_check($solarPacket['operation']==='block.astronomy.terrain_region_solar_shadows'&&
        $solarPacket['solar_request']===$terrainRequest['solar']&&$solarPacket['engine']===$shadowResult['engine']&&
        $solarPacket['surface_result_sha256']===$shadowMap['result_sha256']&&
        array_column($solarPacket['selected_cells'],'cell_index')===[0,2]&&
        !isset($solarPacket['tiles'],$solarPacket['cells']),'Selected solar evidence binds exact time, provider and sampling');
    $changedTerrain=$terrainModel;$changedTerrain['analysis']['solar_request']['distances_m']=['10','100'];
    astro_provider_check(cms_visualizer_region_surface_identity($changedTerrain)!==$terrainIdentity,
        'Solar evidence identity binds full sampling configuration');
    $terrainRequest['solar']['utc']=$noon-43200;
    $nightMap=cms_visualizer_region_metric_model($terrainShared,$terrainRequest,null,$terrainContext,$terrainLabels);
    astro_provider_check($nightMap['result']['back_facing_cells']===4&&
        array_column($nightMap['result']['cells'],'sampled_direct_factor')===['0','0','0','0'],
        'Nighttime zero factor is not unknown terrain');
    fwrite(STDERR,"ASTRO_REGIONAL_SOLAR_MAP_EVIDENCE=PASS\n");
    // One equatorial flat cell, one day and hourly midpoints. Independently
    // compare selected temporal samples with the existing instant API.
    $durationView=['column_start'=>0,'column_end'=>1,'row_start'=>0,'row_end'=>1];
    $durationRequest=['surface_metric'=>'solar-duration','viewport'=>$durationView,
        'solar'=>['start_utc'=>$noon-43200,'end_utc'=>$noon+43200,'step_seconds'=>3600,
            'distances_m'=>['10','50','100']]];
    $durationMap=cms_visualizer_region_metric_model($terrainShared,$durationRequest,null,$terrainContext,$terrainLabels);
    $durationResult=$durationMap['result'];$durationCell=$durationResult['cells'][0];
    astro_provider_check($durationMap['state']==='complete'&&count($durationResult['time_bins'])===24&&
        $durationResult['known_cell_bins']===24&&$durationResult['duration_seconds']===86400&&
        $durationCell['sampled_lit_bin_seconds']===43200&&$durationCell['sampled_dark_bin_seconds']===43200&&
        $durationCell['unknown_bin_seconds']===0&&(float)$durationCell['sampled_lit_fraction']===0.5,
        'Provider-backed flat equatorial midpoint day estimate');
    foreach([0,11,12,23] as $i) {
        $at=cms_core_api_call('block.astronomy.terrain_region_solar_shadows',$terrainShared+[
            'viewport'=>$durationView,'utc'=>$durationResult['time_bins'][$i]['sample_utc'],
            'distances_m'=>$durationRequest['solar']['distances_m']],null,1);
        $instant=$at['cells'][0];$sample=$durationCell['samples'][$i];
        foreach(array_keys($sample) as $key)
            astro_provider_check($sample[$key]===$instant[$key],'Temporal and instant solar result agree: '.$key);
    }
    $durationModel=['analysis'=>$durationMap,'datasets'=>$terrainModel['datasets']];
    $durationPacket=cms_visualizer_region_surface_packet($durationModel,
        cms_visualizer_region_surface_identity($durationModel),'1');
    $restoredBins=array_map(static fn(array $row)=>array_combine($durationPacket['time_bin_fields'],$row),$durationPacket['time_bins']);
    $restoredSamples=array_map(static fn(array $row)=>array_combine($durationPacket['sample_fields'],$row),
        $durationPacket['selected_cells'][0]['samples']);
    astro_provider_check($durationPacket['series_encoding']==='ordered-field-rows-v1'&&
        cms_calculation_digest($restoredBins)===cms_calculation_digest($durationResult['time_bins'])&&
        $durationPacket['solar_request']===$durationRequest['solar']&&
        cms_calculation_digest($restoredSamples)===cms_calculation_digest($durationCell['samples'])&&
        strlen(cms_calculation_json($durationPacket))<=CMS_SELECTED_FILE_BYTES&&
        $durationPacket['operation']==='block.astronomy.terrain_region_solar_duration',
        'Duration evidence retains selected cell series and exact midpoint times');
    $gapRequest=$durationRequest;
    $gapRequest['solar']=['start_utc'=>$noon-1800,'end_utc'=>$noon+1800,'step_seconds'=>3600,'distances_m'=>['5000']];
    $gapMap=cms_visualizer_region_metric_model($terrainShared,$gapRequest,null,$terrainContext,$terrainLabels);
    $gapCell=$gapMap['result']['cells'][0];
    astro_provider_check($gapMap['state']==='unavailable'&&$gapCell['unknown_bin_seconds']===3600&&
        $gapCell['sampled_dark_bin_seconds']===0&&$gapCell['sampled_lit_fraction']===null,
        'Missing distant terrain never becomes darkness or sampled clearance');
    fwrite(STDERR,"ASTRO_REGIONAL_SOLAR_DURATION=PASS\n");
    require_once dirname(__DIR__).'/system/core/visualizer/sky-section-solar.php';
    $section=[
        ['distance_m'=>'-100','latitude'=>'0','longitude'=>'-0.001','height_m'=>'10','state'=>'ok'],
        ['distance_m'=>'0','latitude'=>'0','longitude'=>'0','height_m'=>'10','state'=>'ok'],
        ['distance_m'=>'100','latitude'=>'0','longitude'=>'0.001','height_m'=>'10','state'=>'ok']];
    $sunSection=cms_visualizer_sky_section_solar($section,$terrainFixture,['10','50','100'],$noon,$terrainContext);
    astro_provider_check($sunSection['engine']===$raw->angularIdentity()&&$sunSection['utc']===$noon&&
        array_column($sunSection['rows'],'solar_state')===array_fill(0,3,'sampled-clear')&&
        !$sunSection['boundaries'],'Pinned provider solar section at equatorial noon');
    $darkSection=cms_visualizer_sky_section_solar($section,$terrainFixture,['10','50','100'],$noon-43200,$terrainContext);
    astro_provider_check(array_column($darkSection['rows'],'solar_state')===array_fill(0,3,'sampled-obstructed'),
        'Pinned provider solar section at equatorial midnight');
    fwrite(STDERR,"ASTRO_SECTION_SOLAR=PASS\n");
}
