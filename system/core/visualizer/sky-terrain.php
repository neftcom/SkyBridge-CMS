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
