<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('visual_check')) exit(2);
require_once dirname(__DIR__).'/system/core/visualizer/timeline.php';
$pair=cms_visualizer_admin_linked_preview('Time chart','Time map','Synthetic');
$panels=[$pair['source'],$pair['target']];$a=$panels[0]['scene_sha256'];$b=$panels[1]['scene_sha256'];
$bindings=[['panel'=>0,'scene_sha256'=>$a,'epoch'=>100,'object_id'=>'dot-0-1'],
    ['panel'=>1,'scene_sha256'=>$b,'epoch'=>100,'object_id'=>'point-a'],
    ['panel'=>0,'scene_sha256'=>$a,'epoch'=>200,'object_id'=>'dot-0-3']];
$m=cms_visualizer_timeline_model($panels,[100,150,200],$bindings);
visual_check(count($m['frames'][0]['objects'])===2&&$m['frames'][1]['objects']===[]&&count($m['frames'][2]['objects'])===1,
    'Shared exact UTC frames and explicit empty frame');
visual_reject(fn()=>cms_visualizer_timeline_model($panels,[100,100],[]));
visual_reject(fn()=>cms_visualizer_timeline_model($panels,[100,200],[$bindings[0],array_replace($bindings[0],['epoch'=>200])]));
foreach([['panel'=>2],['scene_sha256'=>$b],['epoch'=>101],['object_id'=>'excluded']] as $patch)
    visual_reject(fn()=>cms_visualizer_timeline_model($panels,[100,200],[array_replace($bindings[0],$patch)]));
echo "CORE_VISUALIZER_TIMELINE=PASS\n";
