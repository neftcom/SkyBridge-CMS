<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('visual_check')) exit(2);
require_once dirname(__DIR__).'/system/core/visualizer/browser-panel.php';
$browserSource=['format'=>1,'title'=>'Browser','description'=>'Authorized preview','width'=>100,'height'=>100,'layers'=>[
    ['id'=>'visible','visible'=>true,'objects'=>[['id'=>'public-dot','type'=>'circle','style'=>$style,'cx'=>'20','cy'=>'20','r'=>'3']]],
    ['id'=>'toggle','visible'=>false,'objects'=>[['id'=>'toggle-dot','type'=>'circle','style'=>$style,'cx'=>'50','cy'=>'50','r'=>'3']]],
    ['id'=>'excluded','visible'=>false,'objects'=>[['id'=>'secret-dot','type'=>'circle','style'=>$style,'cx'=>'70','cy'=>'70','r'=>'3']]]]];
$m=cms_visualizer_browser_model($browserSource,['visible','toggle']);
visual_check(str_contains($m['svg'],'data-layer-id="toggle" display="none"')&&
    str_contains($m['svg'],'toggle-dot')&&!str_contains($m['svg'],'secret-dot')&&
    array_column($m['objects'],'id')===['public-dot','toggle-dot'],'Only explicitly authorized interactive layer bytes');
visual_check(!str_contains(cms_visualizer_svg($browserSource)['svg'],'toggle-dot'),'Static renderer retains hidden layer omission');
visual_reject(fn()=>cms_visualizer_browser_model($browserSource,['unknown']));
visual_reject(fn()=>cms_visualizer_browser_model($browserSource,['visible','visible']));
$labelled=cms_visualizer_browser_labels($m,['visible'=>'Visible & public','toggle'=>'Initially hidden']);
visual_check($labelled['scene_sha256']===$m['scene_sha256']&&$labelled['svg']===$m['svg']&&
    $labelled['view']===$m['view']&&array_column($labelled['layers'],'label')===['Visible & public','Initially hidden'],
    'Display metadata does not change scene identity or visibility');
visual_reject(fn()=>cms_visualizer_browser_labels($m,['excluded'=>'Private label']));
visual_reject(fn()=>cms_visualizer_browser_labels($m,['visible'=>str_repeat('a',513)]));
visual_reject(fn()=>cms_visualizer_browser_labels($m,['visible'=>[]]));
echo "CORE_VISUALIZER_BROWSER_MODEL=PASS\n";
