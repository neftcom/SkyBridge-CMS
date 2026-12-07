<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/api.php';
// Fixed synthetic examples only. This is not a data-source authorization
// or a second layout/calculation path. The existing typed API owns all work.
function cms_visualizer_admin_preview(string $kind,string $title,string $description,string $az='45',string $el='40'): array {
    if($kind==='chart') {
        $data=['format'=>1,'columns'=>[['id'=>'x','label'=>'X','kind'=>'number'],['id'=>'y','label'=>'Y','kind'=>'number']],
            'rows'=>[['0','2'],['1','4'],['2',null],['3','3'],['4','5']]];
        return cms_core_api_call('visualizer.chart_link_scene',['dataset'=>$data,'kind'=>'line','x_column'=>'x',
            'series'=>[['column'=>'y','color'=>'#146d9e']],'width'=>640,'height'=>360,
            'title'=>$title,'description'=>$description,'axis_color'=>'#243642',
            'x_bounds'=>['min'=>'0','max'=>'4'],'y_bounds'=>['min'=>'0','max'=>'6'],'ticks'=>4],null,1);
    }
    if($kind==='map') {
        $style=static fn($fill,$stroke)=>['fill'=>$fill,'stroke'=>$stroke,'stroke_width'=>'2','opacity'=>'1'];
        $area=['id'=>'area','kind'=>'area','style'=>$style('#c5dcb6','#60874f'),'points'=>[
            ['x'=>'50','y'=>'40'],['x'=>'500','y'=>'60'],['x'=>'570','y'=>'290'],['x'=>'80','y'=>'310']]];
        $line=['id'=>'contour','kind'=>'path','style'=>$style('none','#76543c'),'points'=>[
            ['x'=>'95','y'=>'220'],['x'=>'280','y'=>'110'],['x'=>'520','y'=>'180']]];
        $a=['id'=>'point-a','kind'=>'point','style'=>$style('#146d9e','#ffffff'),'point'=>['x'=>'180','y'=>'180'],'radius'=>'8'];
        $b=['id'=>'point-b','kind'=>'point','style'=>$style('#146d9e','#ffffff'),'point'=>['x'=>'420','y'=>'205'],'radius'=>'8'];
        $layers=[['id'=>'base','role'=>'base','visible'=>true,'features'=>[$area]],
            ['id'=>'relief','role'=>'relief','visible'=>true,'features'=>[$line]],
            ['id'=>'markers','role'=>'markers','visible'=>true,'features'=>[$a,$b]]];
        return cms_core_api_call('visualizer.map_scene',['title'=>$title,'description'=>$description,
            'width'=>640,'height'=>360,'projection'=>'synthetic-display','layers'=>$layers],null,1);
    }
    if($kind!=='camera') throw new InvalidArgumentException('visualizer_preview_kind');
    $job=['camera'=>['operation'=>'block.geometry.mesh_camera','input'=>[
        'vertices'=>[['0','0','0'],['100','0','15'],['100','100','40'],['0','100','10'],['50','50','80']],
        'values'=>['0','15','40','10','80'],'faces'=>[['a'=>0,'b'=>1,'c'=>4],['a'=>1,'b'=>2,'c'=>4],
            ['a'=>2,'b'=>3,'c'=>4],['a'=>3,'b'=>0,'c'=>4]],
        'azimuth_degrees'=>$az,'elevation_degrees'=>$el,'vertical_scale'=>'1',
        'light_direction'=>['1','1','2'],'ambient'=>'0.25']],
        'surface'=>['operation'=>'visualizer.camera_surface_scene','input'=>[
            'title'=>$title,'description'=>$description,'width'=>640,'height'=>360,'projection'=>'synthetic-cartesian',
            'bands'=>[['upper'=>'35','color'=>'#79a759'],['upper'=>'100','color'=>'#c7a77e']],'stroke'=>'none'],
            'bindings'=>['vertices'=>['request'=>'camera','field'=>'vertices'],'faces'=>['request'=>'camera','field'=>'faces'],
                'illumination'=>['request'=>'camera','field'=>'illumination']]]];
    $result=cms_core_api_read_jobs(['preview'=>$job]);
    if($result['failed']) throw reset($result['failed']);
    return $result['results']['preview']['surface'];
}

// Synthetic pair uses the existing chart/map adapters and exact scene
// binding. Real domain producers use the same common browser component.
function cms_visualizer_admin_linked_preview(string $chartTitle,string $mapTitle,string $description): array {
    require_once __DIR__.'/browser-linked.php';
    $chart=cms_visualizer_admin_preview('chart',$chartTitle,$description);
    $map=cms_visualizer_admin_preview('map',$mapTitle,$description);
    $binding=['source_sha256'=>$chart['scene_sha256'],
        'target_sha256'=>hash('sha256',cms_visualizer_scene_bytes($map['scene'])),
        'links'=>[['key'=>'sample-one','source_id'=>'dot-0-1','target_id'=>'point-a'],
            ['key'=>'sample-three','source_id'=>'dot-0-3','target_id'=>'point-b']]];
    return cms_visualizer_browser_link_models($chart['scene'],array_column($chart['scene']['layers'],'id'),
        $map['scene'],array_column($map['scene']['layers'],'id'),$binding);
}
