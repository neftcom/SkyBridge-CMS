<?php
// SPDX-License-Identifier: MIT
// Shared, read-only geographic coverage planning. The Position operations
// own geodesic destinations and measured height interpolation. No network
// requests, source grants, browser coordinates stored in a registry or
// fabricated missing values. Use the existing owner/CLI catalogue guard.
require_once __DIR__.'/geodata-site-map.php';
require_once __DIR__.'/geodata-observer-region.php';

function cms_geodata_observer_grid(string $radius): array {
    if(!in_array($radius,['1000','5000','10000','20000'],true))
        throw new InvalidArgumentException('visualizer_sky_terrain_radius');
    $distances=['25','50','100','200','300','500','750','1000','1500','2000','3000','5000',
        '7500','10000','15000','20000'];
    return ['azimuths_degrees'=>array_map('strval',range(0,355,5)),
        'distances_m'=>array_values(array_filter($distances,static fn($d)=>(int)$d<=(int)$radius))];
}

function cms_geodata_observer_points(array $point,array $grid,CmsCoreApiContext $context): array {
    $requests=[];$rows=[];
    foreach($grid['azimuths_degrees'] as $az)foreach($grid['distances_m'] as $d) {
        $requests[]=['ellipsoid'=>'WGS84']+$point+['azimuth'=>$az,'distance_m'=>$d];
        $rows[]=['azimuth_degrees'=>$az,'distance_m'=>$d];
    }
    $points=[['azimuth_degrees'=>null,'distance_m'=>'0']+$point];
    $i=0;
    foreach(array_chunk($requests,64) as $batch) {
        $reply=cms_core_api_read_many('block.position.geodesic_direct',$batch,$context);
        if(count($reply)!==count($batch))throw new LogicException('Incomplete geodesic result.');
        foreach($reply as $r) {
            $points[]=$rows[$i++]+['latitude'=>$r['latitude'],'longitude'=>$r['longitude']];
        }
    }
    return $points;
}

// The first point is the centre; every subsequent point is a radial
// station. Coverage describes available height samples, not the physical
// horizon, a continuous disk, source accuracy or obstruction clearance.
function cms_geodata_observer_coverage(array $points,array $samples): array {
    if(!$points||count($points)!==count($samples)||$points[0]['azimuth_degrees']!==null)
        throw new LogicException('Invalid observation coverage sequence.');
    $originKnown=false;$available=0;$rays=[];$missing=[];$counts=['outside'=>0,'nodata'=>0,'uncovered'=>0];
    foreach($points as $i=>$p) {
        $sample=$samples[$i];$state=$sample['state'];
        if(!in_array($state,['ok','outside','nodata','uncovered'],true)||
            (($state==='ok')!==($sample['height_m']!==null)))
            throw new LogicException('Invalid terrain sample state.');
        $az=$p['azimuth_degrees'];
        if($i===0)$originKnown=$state==='ok';
        else {
            if($az===null)throw new LogicException('Missing radial azimuth.');
            if(!isset($rays[$az]))$rays[$az]=true;
            if($state==='ok')++$available;
            else $rays[$az]=false;
        }
        if($state!=='ok') {
            ++$counts[$state];
            $missing[]=$p+['state'=>$state];
        }
    }
    $requested=count($points)-1;$complete=count(array_filter($rays));
    $coverage=['state'=>!$originKnown?'unavailable':($available===$requested?'sampled-complete':'sampled-partial'),
        'origin_known'=>$originKnown,'available_samples'=>$available,'requested_samples'=>$requested,
        'complete_rays'=>$complete,'requested_rays'=>count($rays),'missing_counts'=>$counts];
    return compact('coverage','missing');
}

function cms_geodata_observer_score(array $coverage,array $g): array {
    // Prefer complete angular rays, then actual coverage, then finer
    // nominal angular spacing. Do not equate spacing with accuracy.
    $dy=(float)$g['latitude_step'];$dx=(float)$g['longitude_step'];
    return [$coverage['complete_rays'],$coverage['available_samples'],-max($dy,$dx),-min($dy,$dx)];
}

// Must run inside the same read snapshot as the consumer. The trusted
// adapter retains only the best tile, not all candidate height grids.
function cms_geodata_observer_terrain_plan_inside(PDO $db,array $point,string $radius,int $now): array {
    if($now<1)throw new InvalidArgumentException('Observation plan clock required.');
    $snapshot=cms_geodata_site_map_snapshot_inside($db);
    cms_geodata_tile_keys($point,['latitude','longitude']);
    $ctx=CmsCoreApiContext::session($db);
    foreach(['latitude','longitude'] as $axis) {
        if(!is_string($point[$axis]))throw new InvalidArgumentException('Observation coordinate required.');
        cms_core_api_call('block.position.coordinate_exact',['kind'=>$axis,'value'=>$point[$axis],
            'encoding'=>'binary64'],$ctx,1);
    }
    if(abs((float)$point['latitude'])===90.0)throw new InvalidArgumentException('Polar terrain plan unavailable.');
    $grid=cms_geodata_observer_grid($radius);
    $points=null;$locations=null;$best=null;$score=null;$seen=[];
    foreach($snapshot['sources'] as $s) {
        if($s['kind']!=='terrain-heights'||!$s['allow_display']||$now>=$s['valid_until']||
            isset($seen[$s['dataset_sha256']]))continue;
        $seen[$s['dataset_sha256']]=true;
        $review=cms_geodata_catalog_terrain($db,$s);$record=$review['record'];$tile=$record['data']['terrain'];$g=$tile['grid'];
        if($tile['source_kind']!=='dtm'||$tile['vertical_reference']!=='ellipsoidal'||
            $tile['vertical_datum']!=='WGS84-ellipsoid'||$g['periodic_longitude'])continue;
        $origin=cms_block_dataset_execute($db,$record,['points'=>[$point]])['samples'][0];
        if($origin['state']!=='ok'||$origin['height_m']===null)continue;
        if($points===null) {
            $points=cms_geodata_observer_points($point,$grid,$ctx);
            $locations=array_map(static fn($p)=>['latitude'=>$p['latitude'],'longitude'=>$p['longitude']],
                array_slice($points,1));
        }
        $samples=[$origin];
        foreach(array_chunk($locations,512) as $batch) {
            $r=cms_block_dataset_execute($db,$record,['points'=>$batch]);
            if(count($r['samples'])!==count($batch))throw new LogicException('Incomplete terrain height result.');
            array_push($samples,...$r['samples']);
        }
        $measured=cms_geodata_observer_coverage($points,$samples);
        $rank=cms_geodata_observer_score($measured['coverage'],$g);
        // The catalogue is sorted by ID. Equal scores retain the first
        // source deterministically, without choosing by apparent height.
        if($score===null||$rank>$score) {
            $score=$rank;
            $best=$measured+['tile'=>$tile,'source'=>[
                'id'=>$s['id'],'dataset_sha256'=>$s['dataset_sha256'],'valid_until'=>$s['valid_until'],
                'attribution'=>$s['attribution'],'license'=>$s['license'],'surface_height_m'=>$origin['height_m'],
                'model_id'=>$tile['model_id'],'revision'=>$tile['revision'],'source_sha256'=>$tile['source_sha256'],
                'latitude_step'=>$g['latitude_step'],'longitude_step'=>$g['longitude_step']]];
        }
        unset($samples,$measured,$record,$review,$tile,$g);
    }
    // A neighbouring window can improve a partial centre source. If
    // alignment, overlapping values or native resource limits reject the
    // joined region, preserve the original reviewed single-source result.
    if($best!==null&&$best['coverage']['state']!=='sampled-complete') {
        try {
            $joined=cms_geodata_observer_region_inside($db,$snapshot,$best,$point,$points,$grid,$now,$ctx);
            if($joined!==null)$best=$joined;
        } catch(InvalidArgumentException|LengthException $e) {
            // Expected native compatibility/budget rejection, not a
            // permission or integrity bypass. No blended substitute.
        }
    }
    if($best===null) {
        $points??=cms_geodata_observer_points($point,$grid,$ctx);
        $best=cms_geodata_observer_coverage($points,array_fill(0,count($points),['state'=>'uncovered','height_m'=>null]))
            +['source'=>null,'tile'=>null];
    }
    $tile=$best['tile'];$regional=$best['regional']??null;unset($best['tile'],$best['regional']);
    $plan=['format'=>1,'algorithm'=>'reviewed-observer-radial-coverage-v1',
        'catalogue_sha256'=>$snapshot['sha256'],'observer'=>$point,'radius_m'=>$radius,'grid'=>$grid]+$best;
    return $plan+['plan_sha256'=>cms_calculation_digest($plan),'tile'=>$tile,'regional'=>$regional];
}

// Operator-facing read-only preparation receipt. Missing WGS84 positions
// can be used to prepare a reviewed acquisition plan, but no raw tile,
// URL, download or installation authority is returned or persisted.
function cms_geodata_observer_terrain_plan(PDO $db,array $request,int $now): array {
    if(PHP_SAPI!=='cli')throw new DomainException('Operator observation plan required.');
    cms_geodata_tile_keys($request,['latitude','longitude','radius_m']);
    if(!is_string($request['radius_m']))throw new InvalidArgumentException('Observation radius required.');
    $point=['latitude'=>$request['latitude'],'longitude'=>$request['longitude']];
    return cms_transaction($db,static function(PDO $db)use($point,$request,$now):array {
        $plan=cms_geodata_observer_terrain_plan_inside($db,$point,$request['radius_m'],$now);
        unset($plan['tile'],$plan['regional']);return $plan;
    });
}
