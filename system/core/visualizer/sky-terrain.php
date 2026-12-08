<?php
// SPDX-License-Identifier: MIT
// Owner-only selection of an already reviewed and installed Position dataset.
// No new storage, browser-supplied grid, filesystem path or network fetch.
function cms_visualizer_sky_terrain_request(array $post,array $input): ?array {
    $digest=$post['sky_terrain_sha256']??'';
    $radius=$post['sky_terrain_radius']??'5000';
    if(!is_string($digest)||!in_array($radius,['1000','5000','10000','20000'],true))
        throw new InvalidArgumentException('visualizer_sky_terrain_request');
    if($digest==='') return null;
    if(!preg_match('/^[a-f0-9]{64}$/D',$digest)||$input['mode']!=='topocentric-geometric'||
        abs((float)$input['observer']['latitude'])===90.0)
        throw new InvalidArgumentException('visualizer_sky_terrain_request');
    return ['sha256'=>$digest,'radius_m'=>$radius];
}
function cms_visualizer_sky_terrain_grid(string $radius): array {
    if(!in_array($radius,['1000','5000','10000','20000'],true))
        throw new InvalidArgumentException('visualizer_sky_terrain_radius');
    $distances=['25','50','100','200','300','500','750','1000','1500','2000','3000','5000',
        '7500','10000','15000','20000'];
    return ['azimuths_degrees'=>array_map('strval',range(0,355,5)),
        'distances_m'=>array_values(array_filter($distances,static fn($d)=>(int)$d<=(int)$radius))];
}
function cms_visualizer_sky_installed_horizon(PDO $db,array $input,array $selection): array {
    require_once dirname(__DIR__).'/block-datasets.php';
    $s=cms_visualizer_sky_terrain_request(['sky_terrain_sha256'=>$selection['sha256'],
        'sky_terrain_radius'=>$selection['radius_m']],$input);
    if($s===null) throw new InvalidArgumentException('visualizer_sky_terrain_request');
    $out=cms_block_dataset_run($db,'block.position.terrain_horizon',$s['sha256'],
        ['observer'=>$input['observer']]+cms_visualizer_sky_terrain_grid($s['radius_m']));
    $profile=$out['result'];
    if($profile['observer']!==$input['observer'])
        throw new LogicException('visualizer_sky_terrain_observer');
    return $profile;
}

/** Use the exact same immutable horizon dataset for a bounded physical DEM surface. */
function cms_visualizer_sky_installed_surface(PDO $db,array $input,array $selection): array {
    require_once dirname(__DIR__).'/block-datasets.php';
    $s=cms_visualizer_sky_terrain_request(['sky_terrain_sha256'=>$selection['sha256'],
        'sky_terrain_radius'=>$selection['radius_m']],$input);
    if($s===null)throw new InvalidArgumentException('visualizer_sky_terrain_request');
    return cms_transaction($db,static function(PDO $db)use($s,$input):array {
        $review=cms_block_dataset_load($db,'block.position.terrain_horizon',$s['sha256']);
        $tile=$review['record']['data']['terrain'];$g=$tile['grid'];
        // A single reviewed non-periodic grid is a single regional window.
        // Position selects the finest admissible stride and omits no-data cells.
        $rows=count($g['values_m']);$columns=count($g['values_m'][0]);
        $region=array_intersect_key($g,array_fill_keys(['latitude_south','longitude_west','latitude_step','longitude_step'],true));
        $region+=compact('rows','columns');
        $mesh=cms_core_api_call('block.position.terrain_region_mesh',[
            'region'=>$region,'anchor_longitude'=>$g['longitude_west'],'window_rows'=>$rows,'window_columns'=>$columns,
            'tiles'=>[['index'=>0,'terrain'=>$tile]],'origin'=>$input['observer'],'stride'=>0,'face_limit'=>1000],
            CmsCoreApiContext::session($db),1);
        return ['dataset_sha256'=>$s['sha256'],'mesh'=>$mesh];
    });
}
