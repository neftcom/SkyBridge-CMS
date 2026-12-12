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
// Whole known windows can skip redundant fine-node availability scans.
// A single missing interior node still removes its complete coarse patch;
// an entirely missing window never contributes geometry or coverage.
$wide=$base;$wide['region']=['latitude_south'=>'0','longitude_west'=>'0','latitude_step'=>'0.0001',
    'longitude_step'=>'0.0001','rows'=>129,'columns'=>127];
$wide['anchor_longitude']='0';$wide['window_rows']=129;$wide['window_columns']=127;
$wide['origin']=['latitude'=>'0','longitude'=>'0','height_m'=>'0'];$wide['face_limit']=1000;
$tile=region_lod_tile(0,'0');$tile['grid']=['latitude_south'=>'0','longitude_west'=>'0','latitude_step'=>'0.0001',
    'longitude_step'=>'0.0001','periodic_longitude'=>false,'values_m'=>array_fill(0,129,array_fill(0,127,'50'))];
$wide['tiles']=[['index'=>0,'terrain'=>$tile]];
foreach([16,32,64,128] as $stride) {
    foreach([$view(0,126,0,128),$view(1,63,2,127),$view(119,126,117,128)] as $v) {
        $fixture=array_replace($wide,['stride'=>$stride]);
        $complete=$run($fixture+['viewport'=>$v]);
        $expected=($v['column_end']-$v['column_start'])*($v['row_end']-$v['row_start']);
        region_lod_check($complete['viewport_state']==='complete'&&$complete['represented_viewport_cells']===$expected&&
            $complete['windows'][0]['available_nodes']===16383&&count($complete['faces'])>0,'Known large window, clipped or full patch');
        $fixture['tiles'][0]['terrain']['grid']['values_m'][7][7]=null;
        $partial=$run($fixture+['viewport'=>$v]);
        $lost=max(0,min($stride,$v['column_end'])-$v['column_start'])*max(0,min($stride,$v['row_end'])-$v['row_start']);
        region_lod_check($partial['represented_viewport_cells']===$expected-$lost&&$partial['windows'][0]['available_nodes']===16382&&
            $partial['viewport_state']===($lost===0?'complete':($lost===$expected?'unavailable':'partial')),'Interior no-data retains conservative coarse-patch coverage');
        $fixture['tiles'][0]['terrain']['grid']['values_m']=array_fill(0,129,array_fill(0,127,null));
        $empty=$run($fixture+['viewport'=>$v]);
        region_lod_check($empty['visible_windows']===1&&$empty['viewport_state']==='unavailable'&&
            $empty['windows'][0]['available_nodes']===0&&$empty['omitted_viewport_cells']===$expected&&
            !$empty['vertices']&&!$empty['faces'],'Empty window retains visibility metadata but no geometry');
    }
}
echo "POSITION_TERRAIN_REGION_VIEWPORT=PASS checks=$n\n";
