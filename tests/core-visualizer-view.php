<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('visual_check')) exit(2);
require_once dirname(__DIR__).'/system/core/visualizer/view.php';
require_once dirname(__DIR__).'/system/core/visualizer/plan.php';
$view=cms_visualizer_default_view($scene);
$view['x']='20';$view['width']='150';$view['selected']='circle';
$view['selection_scene_sha256']=cms_visualizer_svg($scene)['scene_sha256'];
$zoom=cms_core_api_call('visualizer.view_svg',['scene'=>$scene,'view'=>$view],null,1);
visual_check($zoom['scene_sha256']===$view['selection_scene_sha256']&&
    str_contains($zoom['svg'],'viewBox="20 0 150 200"')&&
    str_contains($zoom['svg'],'data-object-id="circle" data-selected="true"')&&
    !str_contains($zoom['svg'],'hidden-rect'),'Zoom and selection retain original scene identity');
visual_check(hash('sha256',$zoom['svg'])===$zoom['sha256']&&
    $zoom['view_sha256']===hash('sha256',cms_visualizer_scene_bytes($zoom['view'])),'View receipts');
foreach([['x'=>'9999'],['width'=>'0'],['visible_layers'=>['bad']],
    ['visible_layers'=>['visible','visible']],['selected'=>'hidden-rect'],
    ['selected'=>'missing'],['visible_layers'=>[]],['selection_scene_sha256'=>str_repeat('0',64)]] as $patch)
    visual_reject(fn()=>cms_visualizer_view_svg($scene,array_replace($view,$patch)));
$both=array_replace($view,['visible_layers'=>['hidden','visible'],'selected'=>'hidden-rect']);
$all=cms_visualizer_view_svg($scene,$both);
visual_check($all['view']['visible_layers']===['visible','hidden']&&str_contains($all['svg'],'hidden-rect'),
    'Authorized scene layer visibility is canonical presentation state');
$map=['title'=>'Projected map','description'=>'Contours','width'=>300,'height'=>200,
    'projection'=>'display:fixture','layers'=>[
        ['id'=>'land','role'=>'base','visible'=>true,'features'=>[
            ['id'=>'coast','kind'=>'area','style'=>$style,'points'=>[['x'=>'0','y'=>'0'],['x'=>'10','y'=>'0'],['x'=>'5','y'=>'10']]]]],
        ['id'=>'height','role'=>'relief','visible'=>true,'features'=>[
            ['id'=>'contour','kind'=>'path','style'=>$style,'points'=>[['x'=>'1','y'=>'1'],['x'=>'2','y'=>'2']]]]],
        ['id'=>'places','role'=>'markers','visible'=>true,'features'=>[
            ['id'=>'place','kind'=>'point','style'=>$style,'point'=>['x'=>'2','y'=>'3'],'radius'=>'3']]]]];
$m=cms_core_api_call('visualizer.map_scene',$map,null,1);
visual_check(array_column($m['layer_roles'],'role')===['base','relief','markers']&&
    $m['scene']['layers'][2]['objects'][0]['cx']==='2'&&
    str_contains(cms_visualizer_svg($m['scene'])['svg'],'data-object-id="contour"'),'One map scene and SVG renderer');
$bad=$map;$bad['layers'][0]['features'][0]['url']='https://example.test';
visual_reject(fn()=>cms_visualizer_map_scene($bad));
$bad=$map;$bad['layers'][1]['features'][0]['id']='coast';
visual_reject(fn()=>cms_visualizer_map_scene($bad));
$bad=$map;$bad['projection']='https://example.test';
visual_reject(fn()=>cms_visualizer_map_scene($bad));
$spec=['format'=>1,'access'=>'viewer','source'=>['operation'=>'public_addresses.page','version'=>1,
    'input'=>['number'=>1,'size'=>1],'field'=>'items'],
    'projection'=>[['id'=>'path','label'=>'Path','kind'=>'text','field'=>'url']],
    'kind'=>'table','options'=>['title'=>'Addresses','missing_label'=>'Missing','row_header'=>null],'view'=>null];
$plan=cms_visualizer_read_plan($spec);
visual_check(array_keys($plan)===['source','project','display']&&
    $plan['display']['bindings']['dataset']===['request'=>'project','field'=>'dataset'],'One typed dynamic read graph');
$bad=$spec;$bad['source']['version']=999;visual_reject(fn()=>cms_visualizer_read_plan($bad));
$bad=$spec;$bad['source']['operation']='content.placement.read';
$bad['source']['input']=['block_id'=>1,'revision'=>1,'number'=>1,'size'=>1];
visual_reject(fn()=>cms_visualizer_read_plan($bad));
$bad['access']='account';$private=cms_visualizer_read_plan($bad);
visual_check($private['display']['operation']==='visualizer.table_private','Account graph retains rank');
$bad=$spec;$bad['source']['operation']='content.placement.render';visual_reject(fn()=>cms_visualizer_read_plan($bad));
$bad=$spec;$bad['source']['input']['actor']=1;visual_reject(fn()=>cms_visualizer_read_plan($bad));
$bad=$spec;$bad['options']['dataset']=[];visual_reject(fn()=>cms_visualizer_read_plan($bad));
foreach(['view_svg'=>['scene'=>$scene,'view'=>$view],'map_scene'=>$map] as $op=>$input) {
    try {cms_core_api_call('visualizer.'.$op.'_private',$input,null,1);throw new LogicException('Anonymous private visualization');}
    catch(DomainException $e) {}
}
echo "CORE_VISUALIZER_VIEW=PASS\n";
