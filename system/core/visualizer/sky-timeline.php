<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/sky-preview.php';
require_once __DIR__.'/browser-linked.php';
require_once __DIR__.'/timeline.php';
// Both views use the exact same sampled source. No ephemeris calls here,
// no browser interpolation and no reconstruction of missing sky points.
function cms_visualizer_sky_timeline(array $track,?array $profile,array $options,array $labels,
    ?CmsCoreApiContext $context=null): array {
    return cms_visualizer_sky_timeline_build($track,$profile,$options,$labels,$context,false)['fallback'];
}
// Compose both chart presentations without revalidating and reprojecting the
// same sampled altitude dataset. Internal companion metadata is not serialized.
function cms_visualizer_sky_timeline_build(array $track,?array $profile,array $options,array $labels,
    ?CmsCoreApiContext $context,bool $withSpatial): array {
    cms_visualizer_keys($labels,['altitude_title','elapsed_seconds','description']);
    $sky=cms_visualizer_sky_preview($track,$profile,$options,$context);
    $projection=cms_visualizer_sky_altitude_input($track,$options['series'],$labels);
    $epochs=$projection['epochs'];$altitude=cms_visualizer_chart_scene($projection['input'],true,$withSpatial);
    $spatial=$altitude['spatial']??null;unset($altitude['spatial']);
    $a=$sky['scene'];$b=$altitude['scene'];$aHash=$sky['scene_sha256'];$bHash=$altitude['scene_sha256'];
    $binding=['source_sha256'=>$aHash,'target_sha256'=>$bHash,'links'=>[]];$time=[];$lookup=[];
    foreach($sky['links'] as $link) {
        $lookup[$link['body'].':'.$link['utc']]=$link['object_id'];
        $time[]=['panel'=>0,'scene_sha256'=>$aHash,'epoch'=>$link['utc'],'object_id'=>$link['object_id']];
    }
    foreach($altitude['links'] as $link) {
        $epoch=$epochs[$link['row']];$body=$link['column'];$key=$body.':'.$epoch;
        $time[]=['panel'=>1,'scene_sha256'=>$bHash,'epoch'=>$epoch,'object_id'=>$link['object_id']];
        if(isset($lookup[$key])) $binding['links'][]=['key'=>'sample-'.$link['object_id'],
            'source_id'=>$lookup[$key],'target_id'=>$link['object_id']];
    }
    $pair=cms_visualizer_browser_link_models($a,array_column($a['layers'],'id'),$b,array_column($b['layers'],'id'),$binding);
    // Series IDs are index-based in both projections; resolve localized text
    // by body identity in actual track order, not the caller's style order.
    $styles=array_column($options['series'],'label','id');$sourceLabels=[];$targetLabels=[];
    foreach($track['tracks'] as $i=>$series) {
        $sourceLabels['sky-track-'.$i]=$styles[$series['id']];
        $targetLabels['series-'.$i]=$styles[$series['id']];
    }
    $pair['source']=cms_visualizer_browser_labels($pair['source'],$sourceLabels);
    $pair['target']=cms_visualizer_browser_labels($pair['target'],$targetLabels);
    $timeline=cms_visualizer_timeline_model([$pair['source'],$pair['target']],$epochs,$time);
    return ['fallback'=>['pair'=>$pair,'timeline'=>$timeline,'sky'=>$sky,'altitude'=>$altitude,
        'coverage'=>'sampled-epochs-only','engine'=>$track['engine']], 'chart'=>$spatial,'epochs'=>$epochs];
}

function cms_visualizer_sky_altitude_input(array $track,array $series,array $labels): array {
    $epochs=array_column($track['tracks'][0]['samples'],'utc');
    if(!$epochs) throw new InvalidArgumentException('visualizer_sky_epochs');
    $columns=[['id'=>'time','label'=>$labels['elapsed_seconds'],'kind'=>'number']];$colors=[];$values=[];
    $styles=array_column($series,null,'id');
    foreach($track['tracks'] as $s) {
        $id=$s['id'];$style=$styles[$id];
        if(array_column($s['samples'],'utc')!==$epochs) throw new InvalidArgumentException('visualizer_sky_shared_epochs');
        $columns[]=['id'=>$id,'label'=>$style['label'],'kind'=>'number'];
        $colors[]=['column'=>$id,'color'=>$style['color']];
        $values[]=array_column($s['samples'],'altitude_degrees');
    }
    $rows=[];
    foreach($epochs as $i=>$epoch) {
        $row=[(string)($epoch-$epochs[0])];
        foreach($values as $v) $row[]=$v[$i];$rows[]=$row;
    }
    $end=max(1,end($epochs)-$epochs[0]);
    $input=['dataset'=>['format'=>1,'columns'=>$columns,'rows'=>$rows],
        'kind'=>'line','x_column'=>'time','series'=>$colors,'width'=>720,'height'=>360,
        'title'=>$labels['altitude_title'],'description'=>$labels['description'],'axis_color'=>'#334155',
        'x_bounds'=>['min'=>'0','max'=>(string)$end],'y_bounds'=>['min'=>'-90','max'=>'90'],'ticks'=>4];
    return ['epochs'=>$epochs,'input'=>$input];
}
