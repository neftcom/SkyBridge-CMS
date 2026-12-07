<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('visual_check')) exit(2);
require_once dirname(__DIR__).'/system/core/visualizer/view.php';
$linked=cms_core_api_call('visualizer.chart_link_scene',array_replace($chart,['dataset'=>$dataset]),null,1);
visual_check($linked['links']===[
    ['row'=>0,'column'=>'y','object_id'=>'dot-0-0'],['row'=>1,'column'=>'y','object_id'=>'dot-0-1'],
    ['row'=>3,'column'=>'y','object_id'=>'dot-0-3']]&&$linked['dataset_sha256']===$hash,
    'Line chart point links preserve the same row order and gaps');
$mapStyle=['fill'=>'#117744','stroke'=>'none','stroke_width'=>'0','opacity'=>'1'];
$features=[];
foreach([0,1,2,3] as $i) $features[]=['id'=>'sample-'.$i,'kind'=>'point','style'=>$mapStyle,
    'point'=>['x'=>(string)(20+10*$i),'y'=>'20'],'radius'=>'3'];
$mapResult=cms_core_api_call('visualizer.map_scene',['title'=>'Route','description'=>'Projected positions',
    'width'=>100,'height'=>100,'projection'=>'fixture','layers'=>[['id'=>'samples','role'=>'markers',
        'visible'=>true,'features'=>$features]]],null,1);
$mapScene=$mapResult['scene'];$mapHash=hash('sha256',cms_visualizer_scene_bytes($mapScene));
$sourceView=cms_visualizer_default_view($linked['scene']);
$sourceView['selected']='dot-0-1';$sourceView['selection_scene_sha256']=$linked['scene_sha256'];
$targetView=cms_visualizer_default_view($mapScene);
$links=[];foreach($linked['links'] as $link) $links[]=['key'=>'row-'.$link['row'],
    'source_id'=>$link['object_id'],'target_id'=>'sample-'.$link['row']];
$input=['source_scene'=>$linked['scene'],'target_scene'=>$mapScene,'source_view'=>$sourceView,
    'target_view'=>$targetView,'binding'=>['source_sha256'=>$linked['scene_sha256'],'target_sha256'=>$mapHash,'links'=>$links]];
$sync=cms_core_api_call('visualizer.link_views',$input,null,1);
visual_check($sync['state']==='linked'&&$sync['key']==='row-1'&&$sync['target_view']['selected']==='sample-1',
    'Linked chart and map selection');
$render=cms_core_api_call('visualizer.view_svg',['scene'=>$mapScene,'view'=>$sync['target_view']],null,1);
visual_check(str_contains($render['svg'],'data-object-id="sample-1" data-selected="true"'),'Common SVG receives linked selection');
$hidden=$input;$hidden['target_view']['visible_layers']=[];
$sync=cms_core_api_call('visualizer.link_views',$hidden,null,1);
visual_check($sync['state']==='hidden'&&$sync['target_view']['selected']===null&&
    $sync['target_view']['visible_layers']===[],'Link never reveals a hidden layer');
$bad=$input;$bad['binding']['target_sha256']=str_repeat('0',64);visual_reject(fn()=>cms_core_api_call('visualizer.link_views',$bad,null,1));
$bad=$input;$bad['binding']['links'][1]['target_id']='sample-0';visual_reject(fn()=>cms_core_api_call('visualizer.link_views',$bad,null,1));
$bad=$input;$bad['target_scene']['title']='Refreshed';visual_reject(fn()=>cms_core_api_call('visualizer.link_views',$bad,null,1));
$graphCheck=['chart'=>['operation'=>'visualizer.chart_link_scene_private','input'=>array_replace($chart,['dataset'=>$dataset])],
    'svg'=>['operation'=>'visualizer.svg','input'=>[],'bindings'=>['scene'=>['request'=>'chart','field'=>'scene']]]];
visual_reject(fn()=>cms_read_job_compile($graphCheck,cms_core_api_definitions(),'cms_core_api_type'));
echo "CORE_VISUALIZER_LINKED=PASS\n";
