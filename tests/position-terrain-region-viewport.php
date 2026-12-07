<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
$n=0;
function region_lod_check(bool $ok,string $why): void {
    global $n;if(!$ok) throw new LogicException($why);++$n;
}
function region_lod_reject(callable $run,string $why): void {
    try {$run();} catch(InvalidArgumentException $e) {region_lod_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
function region_lod_tile(int $x,string $west): array {
    $values=[];for($y=0;$y<5;++$y) {
        $row=[];for($i=0;$i<5;++$i) $row[]=(string)(10+2*$y+$x+$i);
        $values[]=$row;
    }
    return ['model_id'=>'lod-fixture','revision'=>'tile-'.$x,'source_sha256'=>hash('sha256',(string)$x),
        'source_kind'=>'dtm','horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal',
        'vertical_datum'=>'WGS84-ellipsoid','grid_registration'=>'point','vertical_accuracy_m'=>null,
        'grid'=>['latitude_south'=>'0','longitude_west'=>$west,'latitude_step'=>'0.01','longitude_step'=>'0.01',
            'periodic_longitude'=>false,'values_m'=>$values]];
}
$base=['region'=>['latitude_south'=>'0','longitude_west'=>'179.96','latitude_step'=>'0.01',
    'longitude_step'=>'0.01','rows'=>5,'columns'=>9],'anchor_longitude'=>'179.96','window_rows'=>5,'window_columns'=>5,
    'tiles'=>[['index'=>0,'terrain'=>region_lod_tile(0,'179.96')],['index'=>1,'terrain'=>region_lod_tile(4,'-180')]],
    'origin'=>['latitude'=>'0','longitude'=>'-180','height_m'=>'0'],'stride'=>0,'face_limit'=>8];
$view=static fn(int $x,int $x1,int $y,int $y1):array=>['column_start'=>$x,'column_end'=>$x1,'row_start'=>$y,'row_end'=>$y1];
$run=static fn(array $in):array=>cms_core_api_call('block.position.terrain_region_view_mesh',$in,null,1);
$full=$run($base+['viewport'=>$view(0,8,0,4)]);
region_lod_check($full['stride']===4&&count($full['faces'])===4&&$full['visible_windows']===2&&
    $full['viewport_state']==='complete'&&$full['represented_viewport_cells']===32,'Overview obeys face limit');
$left=$run($base+['viewport'=>$view(1,3,1,3)]);
region_lod_check($left['stride']===1&&count($left['faces'])===8&&$left['visible_windows']===1&&
    $left['viewport_state']==='complete'&&$left['represented_viewport_cells']===4&&
    $left['state']==='partial'&&array_unique($left['face_windows'])===[0],'Zoom increases detail inside one window');
$right=$run($base+['viewport'=>$view(5,7,1,3)]);
region_lod_check($right['stride']===1&&array_unique($right['face_windows'])===[1]&&
    $right['viewport_state']==='complete'&&$right['visible_windows']===1,'Pan selects a different window');
$seam=$run($base+['viewport'=>$view(3,5,1,3)]);
region_lod_check($seam['stride']===1&&count($seam['faces'])===8&&count($seam['node_indices'])===9&&
    count(array_unique($seam['node_indices']))===9&&array_count_values($seam['face_windows'])===[0=>4,1=>4],
    'Seam vertices shared with matching subdivisions');
$coarse=$run(array_replace($base,['stride'=>4])+['viewport'=>$view(3,5,1,3)]);
region_lod_check($coarse['represented_cells']===32&&$coarse['represented_viewport_cells']===4&&
    $coarse['viewport_cells']===4,'Whole coarse patches retained but viewport counted only once');
$one=array_replace($base,['tiles'=>[$base['tiles'][0]]]);
$missing=$run($one+['viewport'=>$view(5,7,1,3)]);
region_lod_check($missing['viewport_state']==='unavailable'&&$missing['visible_windows']===0&&
    $missing['faces']===[]&&$missing['omitted_viewport_cells']===4,'Unloaded viewport stays empty');
$hole=$base;$hole['tiles'][0]['terrain']['grid']['values_m'][1][1]=null;$hole['stride']=4;
$partial=$run($hole+['viewport'=>$view(3,5,1,3)]);
region_lod_check($partial['viewport_state']==='partial'&&$partial['represented_viewport_cells']===2&&
    $partial['omitted_viewport_cells']===2,'A hidden fine-node hole invalidates its whole coarse patch');
$bad=$base;$bad['tiles'][1]['terrain']['grid']['values_m'][4][0]='99';
region_lod_reject(fn()=>$run($bad+['viewport'=>$view(1,3,1,3)]),'Offscreen seam still validated');
foreach([$view(-1,2,0,2),$view(1,1,0,2),$view(0,9,0,2),$view(0,2,2,1)] as $v)
    region_lod_reject(fn()=>$run($base+['viewport'=>$v]),'Invalid viewport');
$normal=cms_core_api_call('block.position.terrain_region_mesh',$base,null,1);
foreach(['stride','faces','vertices','node_indices','face_windows','represented_cells'] as $k)
    region_lod_check($normal[$k]===$full[$k],'Overview equals ordinary mesh: '.$k);
echo "POSITION_TERRAIN_REGION_VIEWPORT=PASS checks=$n\n";
