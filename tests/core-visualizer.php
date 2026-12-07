<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
require_once dirname(__DIR__).'/system/core/visualizer/svg.php';
function visual_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
function visual_reject(callable $fn): void {
    try {$fn();}catch(InvalidArgumentException $e){return;}
    throw new LogicException('Invalid visual document accepted.');
}
$style=['fill'=>'#ABCDEF','stroke'=>'#112233','stroke_width'=>'1.00','opacity'=>'1'];
$scene=['format'=>1,'title'=>'<script> & "title"','description'=>'Plain description',
    'width'=>300,'height'=>200,'layers'=>[
        ['id'=>'visible','visible'=>true,'objects'=>[
            ['id'=>'line','type'=>'line','style'=>$style,'x1'=>'-0.00','y1'=>'2','x2'=>'30','y2'=>'40'],
            ['id'=>'rect','type'=>'rect','style'=>$style,'x'=>'10','y'=>'20','width'=>'25','height'=>'15'],
            ['id'=>'circle','type'=>'circle','style'=>$style,'cx'=>'100','cy'=>'100','r'=>'5'],
            ['id'=>'poly','type'=>'polygon','style'=>$style,'points'=>[['x'=>'0','y'=>'0'],['x'=>'10','y'=>'0'],['x'=>'5','y'=>'10']]],
            ['id'=>'text','type'=>'text','style'=>$style,'x'=>'20','y'=>'50','font_size'=>'12','anchor'=>'start',
                'text'=>'<image href="https://invalid.example/">']]],
        ['id'=>'hidden','visible'=>false,'objects'=>[
            ['id'=>'hidden-rect','type'=>'rect','style'=>$style,'x'=>'0','y'=>'0','width'=>'1','height'=>'1']]]]];
$r=cms_core_api_call('visualizer.validate',['scene'=>$scene],null,1);
visual_check(isset(cms_core_services()['visualizer'])&&$r['scene']['layers'][0]['objects'][0]['x1']==='0','Core service and canonical scene');
visual_check($r===cms_core_api_call('visualizer.validate',['scene'=>$r['scene']],null,1),'Stable validation and hash');
$svg=cms_core_api_call('visualizer.svg',['scene'=>$scene],null,1);
visual_check($svg['scene_sha256']===$r['scene_sha256']&&hash('sha256',$svg['svg'])===$svg['sha256'],'Renderer receipt');
visual_check(!str_contains($svg['svg'],'<script>')&&!str_contains($svg['svg'],'<image ')&&
    str_contains($svg['svg'],'&lt;image')&&!str_contains($svg['svg'],'hidden-rect'),'Inert markup, hidden layer omitted');
foreach(['line','rect','circle','polygon','text'] as $tag)
    visual_check(str_contains($svg['svg'],'<'.$tag.' '),'Primitive '.$tag);
foreach([
    ['style'=>array_replace($style,['fill'=>'url(https://invalid.example/)'])],
    ['x1'=>'NaN'],['x1'=>'1e2'],['x1'=>'1000001'],['onclick'=>'bad'],['id'=>'visible'],
    ['type'=>'foreignObject']
] as $patch) {
    $bad=$scene;$bad['layers'][0]['objects'][0]=array_replace($bad['layers'][0]['objects'][0],$patch);
    visual_reject(fn()=>cms_visualizer_svg($bad));
}
$bad=$scene;$bad['layers'][0]['objects'][0]['style']['opacity']='1.1';
visual_reject(fn()=>cms_visualizer_svg($bad));
$bad=$scene;$bad['width']=8193;visual_reject(fn()=>cms_visualizer_svg($bad));
$in=['title'=>'Series','description'=>'Gap','width'=>300,'height'=>200,'color'=>'#0066aa',
    'points'=>[['x'=>'0','y'=>'20'],['x'=>'1','y'=>'21'],['x'=>'2','y'=>null],['x'=>'3','y'=>'23']]];
$jobs=['series'=>['line'=>['operation'=>'visualizer.line_scene','input'=>$in],
    'svg'=>['operation'=>'visualizer.svg','input'=>[],'bindings'=>['scene'=>['request'=>'line','field'=>'scene']]]]];
$run=cms_core_api_read_jobs($jobs);
visual_check(empty($run['failed']),'Static visualizer graph');
$objects=$run['results']['series']['line']['scene']['layers'][0]['objects'];
visual_check(array_column($objects,'type')===['polyline','circle']&&count($objects[0]['points'])===2,'Null values split line runs');
$jobs['series']['line']['operation']='visualizer.line_scene_private';
visual_reject(fn()=>cms_read_job_compile($jobs['series'],cms_core_api_definitions(),'cms_core_api_type'));
try {cms_core_api_call('visualizer.svg_private',['scene'=>$scene],null,1);throw new LogicException('Anonymous private visualization');}
catch(DomainException $e) {}
foreach(cms_visualizer_api_definitions() as $op=>$d)
    visual_check(!array_intersect_key($d,array_fill_keys(['ai_public','ai_account','ai_licensed','transport'],true))&&
        $d['service']==='visualizer'&&$d['effect']==='read','No external grant '.$op);
require __DIR__.'/core-visualizer-view.php';
require __DIR__.'/core-visualizer-raster.php';
require __DIR__.'/core-visualizer-data.php';
require __DIR__.'/core-visualizer-linked.php';
require __DIR__.'/core-visualizer-surface.php';
require __DIR__.'/core-visualizer-camera.php';
require __DIR__.'/core-visualizer-browser.php';
require __DIR__.'/core-visualizer-admin.php';
require __DIR__.'/core-visualizer-saved.php';
require __DIR__.'/core-visualizer-browser-linked.php';
require __DIR__.'/core-visualizer-timeline.php';
echo "CORE_VISUALIZER=PASS\n";
