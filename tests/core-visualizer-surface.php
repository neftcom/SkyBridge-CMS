<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('visual_check')) exit(2);
$vertex=static fn($x,$y,$value,$depth=null)=>['x'=>$x,'y'=>$y,'value'=>$value,'depth'=>$depth];
$surface=['title'=>'Relief','description'=>'Projected sample mesh','width'=>200,'height'=>100,
    'projection'=>'fixture','mode'=>'planar','x_bounds'=>['min'=>'0','max'=>'2'],'y_bounds'=>['min'=>'0','max'=>'1'],
    'vertices'=>[$vertex('0','0','0'),$vertex('1','0','0'),$vertex('1','1','9'),
        $vertex('0','1','9'),$vertex('2','0',null)],
    'faces'=>[['a'=>0,'b'=>1,'c'=>2],['a'=>0,'b'=>2,'c'=>3],['a'=>1,'b'=>4,'c'=>2]],
    'bands'=>[['upper'=>'3','color'=>'#118833'],['upper'=>'9','color'=>'#ccaa77']],'stroke'=>'none'];
$r=cms_core_api_call('visualizer.surface_scene',$surface,null,1);
$o=$r['scene']['layers'][0]['objects'];
visual_check($r['drawn']===2&&$r['missing']===1&&$r['degenerate']===0&&
    $o[0]['style']['fill']==='#118833'&&$o[1]['style']['fill']==='#ccaa77'&&
    $o[0]['points'][2]===['x'=>'100','y'=>'0'],'Projected triangle bands and missing values');
visual_check(substr_count(cms_visualizer_svg($r['scene'])['svg'],'<polygon ' )===2,'Shared SVG surface drawing');
$depth=$surface;$depth['mode']='depth-preview';
foreach($depth['vertices'] as $i=>&$row) $row['depth']=$i===3?'9':'0';unset($row);
$r=cms_core_api_call('visualizer.surface_scene',$depth,null,1);
visual_check(array_column($r['scene']['layers'][0]['objects'],'id')===['face-1','face-0'],'Explicit approximate depth order');
$bad=$surface;$bad['faces'][]=['a'=>2,'b'=>1,'c'=>0];
visual_reject(fn()=>cms_core_api_call('visualizer.surface_scene',$bad,null,1));
$bad=$surface;$bad['faces'][0]['c']=99;visual_reject(fn()=>cms_core_api_call('visualizer.surface_scene',$bad,null,1));
$bad=$surface;$bad['bands']=[['upper'=>'1','color'=>'#112233']];
visual_reject(fn()=>cms_core_api_call('visualizer.surface_scene',$bad,null,1));
echo "CORE_VISUALIZER_SURFACE=PASS\n";
