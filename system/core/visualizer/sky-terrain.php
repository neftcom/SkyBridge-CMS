<?php
// SPDX-License-Identifier: MIT
// Owner-only selection of an already reviewed and installed Position dataset.
// No new storage, browser-supplied grid, filesystem path or network fetch.
require_once __DIR__.'/sky-section-solar.php';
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
        return cms_visualizer_sky_surface_from_tile($db,$input,$review['record']['data']['terrain'],$s['sha256']);
    });
}
function cms_visualizer_sky_surface_from_tile(PDO $db,array $input,array $tile,string $digest): array {
    $mesh=cms_core_api_call('block.position.terrain_region_mesh',cms_visualizer_sky_tile_region($tile)+[
        'origin'=>$input['observer'],'stride'=>0,'face_limit'=>1000],CmsCoreApiContext::session($db),1);
    return ['dataset_sha256'=>$digest,'mesh'=>$mesh];
}

// Read the installed, reviewed DTM catalogue using the existing owner
// guard. Source selection is server-owned; no browser DEM, remote URL,
// private-data grant or new storage. Height is ellipsoidal surface + offset.
function cms_visualizer_sky_catalogue_observation(PDO $db,array $input,string $radius,?string $offset,int $now,
    ?array $sectionRequest=null): ?array {
    require_once dirname(__DIR__).'/geodata-site-map.php';
    if($now<1)throw new InvalidArgumentException('visualizer_observer_clock');
    if($input['mode']!=='topocentric-geometric'||abs((float)$input['observer']['latitude'])===90.0)return null;
    $grid=cms_visualizer_sky_terrain_grid($radius);
    $above=$offset===null?null:cms_visualizer_sky_number($offset,0,100);
    if($sectionRequest!==null) {
        cms_visualizer_keys($sectionRequest,['azimuth','utc']);
        if(!is_int($sectionRequest['azimuth'])||$sectionRequest['azimuth']<0||
            $sectionRequest['azimuth']>=180||$sectionRequest['azimuth']%5!==0||!is_int($sectionRequest['utc'])||
            $sectionRequest['utc']<$input['start_utc']||$sectionRequest['utc']>=$input['end_utc'])
            throw new InvalidArgumentException('visualizer_section_time');
    }
    return cms_transaction($db,static function(PDO $db)use($input,$grid,$above,$now,$sectionRequest):?array {
        $snapshot=cms_geodata_site_map_snapshot_inside($db);
        $ctx=CmsCoreApiContext::session($db);
        $point=array_intersect_key($input['observer'],['latitude'=>true,'longitude'=>true]);
        foreach($snapshot['sources'] as $s) {
            if($s['kind']!=='terrain-heights'||!$s['allow_display']||$now>=$s['valid_until'])continue;
            $review=cms_geodata_catalog_terrain($db,$s);$record=$review['record'];$tile=$record['data']['terrain'];
            if($tile['source_kind']!=='dtm'||$tile['vertical_reference']!=='ellipsoidal'||
                $tile['vertical_datum']!=='WGS84-ellipsoid'||$tile['grid']['periodic_longitude'])continue;
            $sample=cms_block_dataset_execute($db,$record,['points'=>[$point]])['samples'][0];
            if($sample['state']!=='ok'||$sample['height_m']===null)continue;
            $resolved=$input;
            if($above!==null) {
                $h=(float)$sample['height_m']+$above;
                if(!is_finite($h)||$h<-10000||$h>100000)throw new InvalidArgumentException('visualizer_observer_height');
                $resolved['observer']['height_m']=sprintf('%.17H',$h);
            }
            $request=['observer'=>$resolved['observer'],'terrain'=>$tile]+$grid;
            $solar=null;
            // Astronomy returns both its horizon and the sampled solar
            // transitions. Reuse that horizon rather than resampling it.
            try {
                $solar=cms_core_api_call('block.astronomy.terrain_solar_window',$request+[
                    'start_utc'=>$resolved['start_utc'],'end_utc'=>$resolved['end_utc'],
                    'step_seconds'=>min(900,$resolved['step_seconds']),
                    'maximum_azimuth_gap_degrees'=>'10'],$ctx,1);
            } catch(CmsAstronomyUnavailable $e) {
                if(!str_starts_with($e->getMessage(),'engine_'))throw $e;
            }
            $profile=$solar['profile']??cms_core_api_call('block.position.terrain_horizon',$request,$ctx,1);
            $terrain=null;
            if($profile['state']!=='observer-below-sampled-surface') {
                try {$terrain=cms_visualizer_sky_surface_from_tile($db,$resolved,$tile,$s['dataset_sha256']);}
                catch(InvalidArgumentException|LengthException $e) {
                    // A display mesh may exceed its budget. The horizon
                    // remains valid, and no replacement flat mesh is used.
                }
            }
            $section=[];$sectionSolar=null;
            if($sectionRequest!==null) {
                $section=cms_visualizer_sky_section($profile,$sectionRequest['azimuth']);
                if($section&&$solar!==null) {
                    try {
                        $sectionSolar=cms_visualizer_sky_section_solar($section,$tile,$grid['distances_m'],$sectionRequest['utc'],$ctx);
                        if($sectionSolar['engine']!==$solar['engine'])throw new LogicException('Section ephemeris identity changed.');
                    } catch(InvalidArgumentException|LengthException|CmsAstronomyUnavailable $e) {
                        // Geometry and observer daylight survive an independent
                        // unavailable section layer; never substitute a mesh shadow.
                        $sectionSolar=null;
                    }
                }
            }
            if(PHP_SAPI!=='cli'&&time()>=$s['valid_until'])throw new DomainException('Terrain source review expired.');
            return ['input'=>$resolved,'profile'=>$profile,'terrain'=>$terrain,'solar'=>$solar===null?null:$solar['scan'],
                'section'=>$section,'section_solar'=>$sectionSolar,
                'source'=>['id'=>$s['id'],'dataset_sha256'=>$s['dataset_sha256'],'catalogue_sha256'=>$snapshot['sha256'],
                    'attribution'=>$s['attribution'],'license'=>$s['license'],'surface_height_m'=>$sample['height_m']]];
        }
        return null;
    });
}

// A duration estimate from the *existing* Astronomy transition brackets.
// Unknown intervals are never counted as darkness or filled by interpolation.
function cms_visualizer_sky_daylight(?array $scan): ?int {
    if($scan===null||$scan['state']!=='sampled-complete'||$scan['gaps']||
        !is_bool($scan['initial_above'])||!is_bool($scan['final_above']))return null;
    $from=$scan['start_utc'];$end=$scan['end_utc_exclusive'];$lit=$scan['initial_above'];$seconds=0;
    foreach($scan['events'] as $event) {
        $lo=$event['from_epoch'];$hi=$event['to_epoch'];
        if(!is_int($lo)||!is_int($hi)||$lo>$hi||$hi>=$end||$lo<$from||
            $event['kind']!==($lit?'disappearance':'appearance'))return null;
        $at=$lo+intdiv($hi-$lo+1,2);
        if($lit)$seconds+=$at-$from;
        $from=$at;$lit=!$lit;
    }
    if($lit!==$scan['final_above']||$end<$from)return null;
    return $seconds+($lit?$end-$from:0);
}

// A vertical section through the observation point, using the two exact
// opposing radial samples already computed by Position. No new DEM sampler.
function cms_visualizer_sky_section(array $profile,int $azimuth): array {
    if($azimuth<0||$azimuth>=180||$azimuth%5!==0)throw new InvalidArgumentException('visualizer_section_angle');
    if($profile['observer_surface_state']!=='ok'||$profile['observer_surface_height_m']===null||
        $profile['state']==='observer-below-sampled-surface')return [];
    $rays=[];foreach($profile['rays'] as $ray)$rays[(int)$ray['azimuth_degrees']]=$ray['samples'];
    if(!isset($rays[$azimuth],$rays[$azimuth+180]))return [];
    $row=static function(array $s,bool $reverse):array {
        return ['distance_m'=>sprintf('%.17H',($reverse?-1:1)*(float)$s['distance_m']),
            'height_m'=>$s['state']==='ok'?$s['height_m']:null,'latitude'=>$s['latitude'],'longitude'=>$s['longitude'],
            'state'=>$s['state']];
    };
    $out=array_map(static fn($v)=>$row($v,true),array_reverse($rays[$azimuth+180]));
    $out[]=['distance_m'=>'0','height_m'=>$profile['observer_surface_height_m'],
        'latitude'=>$profile['observer']['latitude'],'longitude'=>$profile['observer']['longitude'],'state'=>'ok'];
    foreach($rays[$azimuth] as $v)$out[]=$row($v,false);
    return $out;
}
