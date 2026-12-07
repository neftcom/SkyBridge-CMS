<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/geodata-tiles.php';
require_once __DIR__.'/map.php';
require_once __DIR__.'/svg.php';
// Small offline preview of complete, verified XYZ placements. It shows
// whole tile extents, not a cropped or reprojected geographic rectangle.
// No network in the renderer; no new asset URL or storage system.
function cms_geodata_tile_map_input(array $review,string $directory): array {
    $plan=cms_geodata_tile_plan($review);
    return cms_geodata_tile_map_from_plan($plan,static fn(array $spec,int $p):string=>cms_geodata_tile_read($spec,$directory,$p));
}
// Render the identical approved plan using a server-supplied verified-byte
// reader. Never accept a reader, plan or path from a request.
function cms_geodata_tile_map_from_plan(array $plan,callable $read): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $p=$plan['tile_pixels'];$features=[];$w=0;$h=0;$budget=0;
    $style=['fill'=>'none','stroke'=>'none','stroke_width'=>'0','opacity'=>'1'];
    foreach($plan['coverage']['tiles'] as $i=>$tile) {
        $spec=$plan['specs'][$tile['x'].':'.$tile['y']];
        if($spec['bytes']>262144||($budget+=4*(int)ceil($spec['bytes']/3))>850000)
            throw new InvalidArgumentException('visualizer_tile_preview_budget');
        $raw=$read($spec,$p);cms_geodata_tile_validate($spec,$raw,$p);
        $mime=match($spec['kind']){'map-png'=>'image/png','map-jpeg'=>'image/jpeg','map-webp'=>'image/webp'};
        $x=$tile['column']*$p;$y=$tile['row']*$p;$w=max($w,$x+$p);$h=max($h,$y+$p);
        $features[]=['id'=>'tile-'.$i,'kind'=>'raster','style'=>$style,
            'x'=>(string)$x,'y'=>(string)$y,'width'=>(string)$p,'height'=>(string)$p,
            'image'=>['mime'=>$mime,'sha256'=>$spec['sha256'],'base64'=>base64_encode($raw)]];
    }
    // Attribution is also in the accessible description; reserve visible
    // footer width rather than silently dropping it in a standalone preview.
    $label=cms_plain_text($plan['attribution'],1024);
    $mapWidth=$w;$mapHeight=$h;
    $w=max($w,16+14*strlen($label));$h+=28;
    if($w>8192||$h>8192) throw new InvalidArgumentException('visualizer_tile_preview_extent');
    $textStyle=['fill'=>'#111111','stroke'=>'none','stroke_width'=>'0','opacity'=>'1'];
    $input=['title'=>$plan['provider'].' '.$plan['revision'],
        'description'=>$label,'width'=>$w,'height'=>$h,'projection'=>'EPSG:3857',
        'layers'=>[['id'=>'tiles','role'=>'base','visible'=>true,'features'=>$features],
            ['id'=>'attribution','role'=>'overlay','visible'=>true,'features'=>[
                ['id'=>'attribution-text','kind'=>'label','style'=>$textStyle,
                    'point'=>['x'=>'8','y'=>(string)($h-9)],'text'=>$label,'font_size'=>'12','anchor'=>'start']]]]];
    return ['input'=>$input,'map_width'=>$mapWidth,'map_height'=>$mapHeight,'review_sha256'=>$plan['review_sha256']];
}
function cms_geodata_tile_preview(array $review,string $directory): array {
    $base=cms_geodata_tile_map_input($review,$directory);
    $map=cms_visualizer_map_scene($base['input']);
    return cms_visualizer_svg($map['scene'])+['review_sha256'=>$base['review_sha256'],'map_sha256'=>$map['map_sha256']];
}
