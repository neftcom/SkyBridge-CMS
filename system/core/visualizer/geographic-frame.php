<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/chart.php';
require_once dirname(__DIR__).'/api.php';
// Projection is exclusively Position's responsibility. These helpers
// adapt ordered positions to neutral presentation primitives.
function cms_geodata_overlay_project(array $review,array $rows,?CmsCoreApiContext $context=null): array {
    if(count($rows)>4096) throw new InvalidArgumentException('visualizer_overlay_points_budget');
    $points=array_map(static fn(array $p):array=>['latitude'=>$p['latitude'],'longitude'=>$p['longitude']],$rows);
    return cms_core_api_call('block.position.web_map_project_points',[
        'extent'=>$review['extent'],'tile_pixels'=>$review['tile_pixels'],'points'=>$points],$context,1);
}
function cms_geodata_overlay_display_point(array $p): array {
    if($p['state']!=='ok') throw new InvalidArgumentException('visualizer_overlay_point');
    return ['x'=>cms_visualizer_chart_coordinate((float)$p['x']),
        'y'=>cms_visualizer_chart_coordinate((float)$p['y'])];
}
// Bounded whole-tile preview: omit edges that cannot be drawn completely
// in the selected longitude branch/window. Never bridge a missing point.
// Precise clipping of partially visible geographic primitives is separate.
function cms_geodata_overlay_edge(array $a,array $b,int $world): bool {
    return $a['state']==='ok'&&$b['state']==='ok'&&
        abs((float)$a['x']-(float)$b['x'])<$world/2;
}

// One run splitter for all sampled geographic paths. No interpolation
// across unknown coordinates, source part boundaries or display seams.
function cms_geodata_overlay_path_runs(array $xy,int $world): array {
    $runs=[];$run=[];$omitted=0;
    $flush=static function()use(&$run,&$runs):void {
        if(count($run)>1) $runs[]=$run;
        $run=[];
    };
    foreach($xy as $i=>$point) {
        if($i>0&&!cms_geodata_overlay_edge($xy[$i-1],$point,$world)) {++$omitted;$flush();}
        if($point['state']==='ok') $run[]=cms_geodata_overlay_display_point($point);
    }
    $flush();return ['runs'=>$runs,'omitted'=>$omitted];
}
