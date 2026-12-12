<?php
// SPDX-License-Identifier: MIT
// Multi-window Position mesh: common ENU, exact source nodes, conservative LOD.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
$n=0;
function region_mesh_check(bool $ok,string $why): void {
    global $n;if(!$ok) throw new LogicException($why);++$n;
}
function region_mesh_reject(callable $run,string $why): void {
    try {$run();} catch(InvalidArgumentException $e) {region_mesh_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
function region_mesh_fixture(int $x,int $rows=5,int $cols=5,string $west='179.96'): array {
    $values=[];for($y=0;$y<$rows;++$y) {
        $line=[];for($i=0;$i<$cols;++$i) $line[]=(string)(10+2*$y+$x+$i);
        $values[]=$line;
    }
    return ['model_id'=>'mesh-fixture','revision'=>'tile-'.$x,'source_sha256'=>hash('sha256',(string)$x),
        'source_kind'=>'dtm','horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal',
        'vertical_datum'=>'WGS84-ellipsoid','grid_registration'=>'point','vertical_accuracy_m'=>null,
        'grid'=>['latitude_south'=>'0','longitude_west'=>$west,'latitude_step'=>'0.01','longitude_step'=>'0.01',
            'periodic_longitude'=>false,'values_m'=>$values]];
}
$a=region_mesh_fixture(0);$b=region_mesh_fixture(4,5,5,'-180');
$in=['region'=>['latitude_south'=>'0','longitude_west'=>'179.96','latitude_step'=>'0.01','longitude_step'=>'0.01','rows'=>5,'columns'=>9],
    'anchor_longitude'=>'179.96','window_rows'=>5,'window_columns'=>5,
    'tiles'=>[['index'=>0,'terrain'=>$a],['index'=>1,'terrain'=>$b]],
    'origin'=>['latitude'=>'0','longitude'=>'-180','height_m'=>'0'],'stride'=>1];
$call=static fn(array $in):array=>cms_core_api_call('block.position.terrain_region_mesh',$in,null,1);
$m=$call($in);
region_mesh_check($m['state']==='complete'&&$m['stride']===1&&$m['selected_windows']===2&&$m['total_windows']===2&&
    $m['region_cells']===32&&$m['represented_cells']===32&&$m['omitted_cells']===0&&count($m['faces'])===64&&
    count($m['vertices'])===45&&count(array_unique($m['node_indices']))===45,'One shared mesh across antimeridian, no duplicate seam vertices');
foreach($m['node_indices'] as $i=>$id) {
    $x=$id%9;$y=intdiv($id,9);
    region_mesh_check($m['values'][$i]===(string)(10+2*$y+$x)&&$m['geographic_vertices'][$i]['height_m']===$m['values'][$i],
        'Retained original node height');
}
$left=array_search(4,$m['node_indices'],true);$seam=$m['geographic_vertices'][$left];
region_mesh_check($seam['longitude']==='-180'&&abs((float)$m['vertices'][$left][0])<1e-8&&
    abs((float)$m['vertices'][$left][1])<1e-8&&abs((float)$m['vertices'][$left][2]-14)<1e-7,'Canonical ENU seam node');
region_mesh_check(array_count_values($m['face_windows'])===[0=>32,1=>32]&&
    $call(array_replace($in,['tiles'=>array_reverse($in['tiles'])]))===$m,'Stable face identity and deterministic selected-window ordering');
$coarse=$call(array_replace($in,['stride'=>2]));
region_mesh_check($coarse['state']==='complete'&&$coarse['represented_cells']===32&&count($coarse['faces'])===16&&
    count($coarse['vertices'])===15&&array_diff($coarse['node_indices'],$m['node_indices'])===[],'Conservative detail retains original vertices');
foreach($coarse['node_indices'] as $i=>$id) {
    $j=array_search($id,$m['node_indices'],true);
    region_mesh_check($coarse['vertices'][$i]===$m['vertices'][$j]&&$coarse['values'][$i]===$m['values'][$j],
        'Detail does not change physical vertex coordinates or height');
}
$limited=$call(array_replace($in,['stride'=>0,'face_limit'=>8]));
region_mesh_check($limited['stride']===4&&count($limited['faces'])===4&&$limited['represented_cells']===32,
    'Automatic detail chooses finest permitted global stride');
region_mesh_reject(fn()=>$call(array_replace($in,['face_limit'=>8])),'Explicit over-budget detail');
region_mesh_reject(fn()=>$call(array_replace($in,['stride'=>3])),'Unsupported detail');
$bad=$in;$bad['tiles'][0]['terrain']['grid']['values_m'][1][1]=null;$bad['stride']=2;
$missing=$call($bad);
region_mesh_check($missing['state']==='partial'&&$missing['represented_cells']===28&&$missing['omitted_cells']===4&&
    count($missing['faces'])===14&&$missing['windows'][0]['available_nodes']===24,
    'A coarse patch with a missing interior fine node is omitted');
$bad=$in;$bad['tiles'][1]['terrain']['grid']['values_m'][1][0]='99';$bad['stride']=4;
region_mesh_reject(fn()=>$call($bad),'Conflicting seam even at hidden detail node');
$bad=$in;$bad['tiles'][1]['terrain']['grid']['values_m'][1][0]=null;
region_mesh_reject(fn()=>$call($bad),'Seam missing vs measured mismatch');
$bad=$in;$bad['tiles'][1]['terrain']['model_id']='different';
region_mesh_reject(fn()=>$call($bad),'Different terrain model');
$bad=$in;$bad['tiles'][1]['terrain']['grid']['longitude_west']='-179.99';
region_mesh_reject(fn()=>$call($bad),'Unaligned window identity');
$bad=$in;$bad['tiles'][1]['index']=0;
region_mesh_reject(fn()=>$call($bad),'Duplicate window index');
$one=$call(array_replace($in,['tiles'=>[$in['tiles'][1]]]));
region_mesh_check($one['state']==='partial'&&$one['selected_cells']===16&&$one['represented_cells']===16&&
    $one['omitted_cells']===16&&$one['selected_windows']===1,'Unselected windows remain unrepresented');
$empty=$in;$empty['tiles']=[['index'=>0,'terrain'=>$a]];
$empty['tiles'][0]['terrain']['grid']['values_m']=array_fill(0,5,array_fill(0,5,null));
$none=$call($empty);
region_mesh_check($none['state']==='unavailable'&&$none['faces']===[]&&$none['vertices']===[]&&
    $none['omitted_cells']===32,'No fabricated surface');
$single=cms_core_api_call('block.position.terrain_local_mesh',['terrain'=>$a,'origin'=>$in['origin']],null,1);
foreach($single['source_indices'] as $i=>$local) {
    $global=intdiv($local,5)*9+$local%5;$j=array_search($global,$m['node_indices'],true);
    $d=array_map(static fn($v,$w)=>abs((float)$v-(float)$w),$single['vertices'][$i],$m['vertices'][$j]);
    region_mesh_check(max($d)<1e-7&&$single['values'][$i]===$m['values'][$j],'Single and regional mesh use the same physical projection');
}
// Compare the boundary sweep to independent point-by-point union counts.
// Include clipped rectangles, gaps, intersections and source reordering.
mt_srand(6217);$coverageCases=0;
for($case=0;$case<1200;$case++) {
    $rows=mt_rand(1,32);$cols=mt_rand(1,32);$rects=[];
    $count=mt_rand(0,32);
    for($i=0;$i<$count;++$i) {
        $x0=mt_rand(0,$cols-1);$y0=mt_rand(-8,$rows+7);
        $rects[]=['x0'=>$x0,'x1'=>mt_rand($x0,$cols-1),'y0'=>$y0,'y1'=>mt_rand($y0,$rows+8)];
    }
    $expected=0;
    for($y=0;$y<$rows;++$y)for($x=0;$x<$cols;++$x)foreach($rects as $r) {
        if($r['x0']<=$x&&$r['x1']>=$x&&$r['y0']<=$y&&$r['y1']>=$y) {++$expected;break;}
    }
    region_mesh_check(cms_position_terrain_region_coverage($rects,$rows)===$expected&&
        cms_position_terrain_region_coverage(array_reverse($rects),$rows)===$expected,
        'Exact coverage sweep with clipped and intersecting footprints');
    ++$coverageCases;
}
region_mesh_check(cms_position_terrain_region_coverage([],1024)===0,'Empty region footprint');
region_mesh_check(cms_position_terrain_region_coverage([['x0'=>0,'x1'=>255,'y0'=>0,'y1'=>1023]],1024)===262144,
    'Inclusive full-height footprint at the regional node budget');
$coverageCases+=2;
echo "POSITION_TERRAIN_REGION_COVERAGE=PASS cases=$coverageCases\n";
echo "POSITION_TERRAIN_REGION_MESH=PASS checks=$n\n";
