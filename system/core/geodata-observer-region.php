<?php
// SPDX-License-Identifier: MIT
// Read-only observer-region assembly from the same approved catalogue.
// Grid indexing is presentation planning; all alignment, mosaic, sampling
// and reference validation are delegated to the existing Position API.
// Reuse the bounded private prepared-window cache after live review;
// no observer profile cache, network requests or dataset writes.
require_once __DIR__.'/geodata-site-map.php';
require_once __DIR__.'/geodata-terrain-region.php';

const CMS_OBSERVER_REGION_BYTES=8388608;

// Bound a region on the seed's native lattice, not a resampled DEM.
// Unwrap the short observation interval around the actual observer.
function cms_geodata_observer_region_spec(array $seed,array $point,array $points): ?array {
    $g=$seed['grid'];$anchor=(float)$point['longitude'];
    $local=static fn(float $lon):float=>$anchor+fmod($lon-$anchor+540.0,360.0)-180.0;
    $south=(float)$g['latitude_south'];$west=$local((float)$g['longitude_west']);
    $dy=(float)$g['latitude_step'];$dx=(float)$g['longitude_step'];
    if($dx<=0||$dy<=0)return null;
    $xs=[];$ys=[];
    foreach($points as $p) {
        $xs[]=($local((float)$p['longitude'])-$west)/$dx;
        $ys[]=((float)$p['latitude']-$south)/$dy;
    }
    // Include interpolation support around each outermost station.
    $x0=(int)floor(min($xs));$x1=(int)ceil(max($xs));
    $y0=(int)floor(min($ys));$y1=(int)ceil(max($ys));
    $columns=max(2,$x1-$x0+1);$rows=max(2,$y1-$y0+1);
    $left=$west+$x0*$dx;$bottom=$south+$y0*$dy;
    if($columns>1024||$rows>1024||$columns*$rows>131072||
        $bottom<=-90||$bottom+($rows-1)*$dy>=90||($columns-1)*$dx>=180)return null;
    $windowRows=min(129,$rows);$windowColumns=min(127,$columns);
    $wx=(int)ceil(($columns-1)/($windowColumns-1));$wy=(int)ceil(($rows-1)/($windowRows-1));
    if($wx*$wy>16)return null;
    $region=['latitude_south'=>sprintf('%.17H',$bottom),
        'longitude_west'=>sprintf('%.17H',fmod($left+540.0,360.0)-180.0),
        'latitude_step'=>$g['latitude_step'],'longitude_step'=>$g['longitude_step'],
        'rows'=>$rows,'columns'=>$columns];
    return ['region'=>$region,'anchor_longitude'=>$point['longitude'],
        'window_rows'=>$windowRows,'window_columns'=>$windowColumns];
}

// Consider adjacent compatible tiles even when they do not contain the
// centre. The native footprint planner rejects off-lattice grids. Never
// silently resample different resolutions or merge different models.
function cms_geodata_observer_region_inside(PDO $db,array $snapshot,array $best,array $point,
    array $points,array $grid,int $now,CmsCoreApiContext $ctx): ?array {
    cms_geodata_site_map_guard($db);
    $seed=$best['tile'];$spec=cms_geodata_observer_region_spec($seed,$point,$points);
    if($spec===null)return null;
    $footprints=[];$sources=[];$seen=[];
    foreach($snapshot['sources'] as $s) {
        if($s['kind']!=='terrain-heights'||!$s['allow_display']||$now>=$s['valid_until']||
            isset($seen[$s['dataset_sha256']]))continue;
        $r=cms_geodata_catalog_terrain($db,$s);$tile=$r['record']['data']['terrain'];$g=$tile['grid'];
        foreach(['model_id','source_kind','horizontal_frame','vertical_reference','vertical_datum','grid_registration'] as $key)
            if($tile[$key]!==$seed[$key])continue 2;
        if($g['periodic_longitude'])continue;
        $seen[$s['dataset_sha256']]=true;
        $window=array_intersect_key($g,array_fill_keys(['latitude_south','longitude_west',
            'latitude_step','longitude_step'],true))+['rows'=>count($g['values_m']),'columns'=>count($g['values_m'][0])];
        $id=$s['id'];$footprints[]=['id'=>$id,'window'=>$window,'periodic_longitude'=>false];
        $sources[$id]=['id'=>$id,'dataset_sha256'=>$s['dataset_sha256'],'bytes'=>$r['receipt']['bytes'],
            'valid_until'=>$s['valid_until'],'license'=>$s['license'],'attribution'=>$s['attribution']];
    }
    if(count($sources)<2)return null;
    $plan=cms_core_api_call('block.position.terrain_region_plan',$spec+['sources'=>$footprints],$ctx,1);
    $needed=[];$nodes=0;
    foreach($plan['windows'] as $w)if($w['sources']) {
        if(!$w['within_node_budget']||($nodes+=$w['total_nodes'])>131072)return null;
        foreach($w['sources'] as $id)$needed[$id]=$sources[$id];
    }
    if(count($needed)<2||array_sum(array_column($needed,'bytes'))>CMS_OBSERVER_REGION_BYTES)return null;
    ksort($needed,SORT_STRING);
    $rawTiles=[];
    foreach($needed as $id=>$s) {
        $review=cms_geodata_catalog_terrain($db,$snapshot['sources'][$id]);
        if($review['receipt']['sha256']!==$s['dataset_sha256'])throw new LogicException('Regional source identity changed.');
        $rawTiles[$id]=$review['record']['data']['terrain'];
    }
    $tiles=[];$windows=[];
    foreach($plan['windows'] as $w) {
        if(!$w['sources'])continue;
        $members=array_map(static fn($id)=>$needed[$id],$w['sources']);
        $cached=cms_geodata_region_cached_mosaic($db,['catalogue_sha256'=>$snapshot['sha256'],
            'anchor_longitude'=>$spec['anchor_longitude'],'window'=>$w['window']],$members,
            array_map(static fn($id)=>$rawTiles[$id],$w['sources']));
        $m=$cached['mosaic'];unset($cached);
        // Keep even all-NoData intersecting windows. Native seam checks
        // must see the same missing nodes along shared edges.
        $tiles[]=['index'=>$w['index'],'terrain'=>$m['terrain']];
        $windows[]=['index'=>$w['index'],'window'=>$w['window'],'sources'=>$w['sources'],
            'available_nodes'=>$m['available_nodes'],'total_nodes'=>$m['total_nodes'],
            'mosaic_sha256'=>$m['input_sha256']];
    }
    unset($rawTiles);
    if(!$tiles)return null;
    $regional=$spec+['tiles'=>$tiles];
    // This coverage-only probe uses an explicitly high observer above
    // all admissible DEM heights. It is not the actual observation.
    // The real height is resolved independently before the solar scan.
    $probe=cms_core_api_call('block.position.terrain_region_horizon',$regional+[
        'observer'=>$point+['height_m'=>'13000']]+$grid,$ctx,1);
    if($probe['observer_surface_state']!=='ok'||$probe['observer_surface_height_m']===null)return null;
    $p=[['azimuth_degrees'=>null,'distance_m'=>'0']+$point];
    $samples=[['state'=>'ok','height_m'=>$probe['observer_surface_height_m']]];
    foreach($probe['rays'] as $ray)foreach($ray['samples'] as $row) {
        $state=$row['state']==='unavailable-window'?'uncovered':$row['state'];
        if(!in_array($state,['ok','outside','nodata','uncovered'],true))return null;
        $p[]=['azimuth_degrees'=>$ray['azimuth_degrees'],'distance_m'=>$row['distance_m'],
            'latitude'=>$row['latitude'],'longitude'=>$row['longitude']];
        $samples[]=['state'=>$state,'height_m'=>$row['height_m']];
    }
    if(count($p)!==count($points))throw new LogicException('Regional radial coverage mismatch.');
    $measured=cms_geodata_observer_coverage($p,$samples);
    if(cms_geodata_observer_score($measured['coverage'],$seed['grid'])<=
        cms_geodata_observer_score($best['coverage'],$seed['grid']))return null;
    $receipt=['catalogue_sha256'=>$snapshot['sha256'],'spec'=>$spec,
        'sources'=>array_values($needed),'windows'=>$windows];
    $source=array_replace($best['source'],['surface_height_m'=>$probe['observer_surface_height_m'],
        'valid_until'=>min(array_column($needed,'valid_until')),
        'region_sha256'=>cms_calculation_digest($receipt),'region_sources'=>$receipt['sources'],
        'region_windows'=>$windows]);
    return $measured+['tile'=>null,'regional'=>$regional,'source'=>$source];
}
