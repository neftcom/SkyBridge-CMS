<?php
// SPDX-License-Identifier: MIT
// Pure regional routing and agreement with the existing sampled mosaic.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
$n=0;
function routing_check(bool $ok,string $why): void {
    global $n;if(!$ok) throw new LogicException($why);++$n;
}
function routing_reject(callable $run,string $why): void {
    try {$run();} catch(InvalidArgumentException $e) {routing_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
function routing_window(string $south,string $west,int $rows,int $columns,string $step='1'): array {
    return ['latitude_south'=>$south,'longitude_west'=>$west,'latitude_step'=>$step,'longitude_step'=>$step,
        'rows'=>$rows,'columns'=>$columns];
}
function routing_footprint(string $id,array $window,bool $periodic=false): array {
    return ['id'=>$id,'window'=>$window,'periodic_longitude'=>$periodic];
}
function routing_tile(array $s,int $offsetX,int $offsetY): array {
    $id=$s['id'];$w=$s['window'];$values=[];
    for($y=0;$y<$w['rows'];++$y) {
        $row=[];for($x=0;$x<$w['columns'];++$x) $row[]=(string)(100+10*($offsetY+$y)+$offsetX+$x);
        $values[]=$row;
    }
    unset($w['rows'],$w['columns']);
    return ['model_id'=>'routing-fixture','revision'=>$id,'source_sha256'=>hash('sha256',$id),'source_kind'=>'dtm',
        'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid',
        'grid_registration'=>'point','vertical_accuracy_m'=>null,'grid'=>$w+['periodic_longitude'=>false,'values_m'=>$values]];
}
$a=routing_footprint('a',routing_window('0','179',3,3));
$b=routing_footprint('b',routing_window('0','-179',4,3));
$c=routing_footprint('c',routing_window('2','-176',2,2));
$sources=[$c,$a,$b,routing_footprint('misaligned',routing_window('0','-179.5',2,2)),
    routing_footprint('resolution',routing_window('0','-179',2,2,'2')),
    routing_footprint('outside',routing_window('20','20',2,2)),
    routing_footprint('periodic',routing_window('0','0',2,2),true)];
$in=['anchor_longitude'=>'179','region'=>routing_window('0','179',4,6),
    'window_rows'=>3,'window_columns'=>3,'sources'=>$sources];
$call=static fn(array $in):array=>cms_core_api_call('block.position.terrain_region_plan',$in,null,1);
$p=$call($in);
routing_check($p['algorithm']==='aligned-regional-footprint-plan-v1'&&$p['state']==='partial-footprint'&&
    $p['total_nodes']===24&&$p['footprint_nodes']===20&&count($p['windows'])===6,
    'Unique regional node coverage, not sum of overlapping windows');
routing_check(array_column($p['windows'],'footprint_nodes')===[9,9,4,4,6,4]&&
    array_column($p['windows'],'total_nodes')===[9,9,6,6,6,4]&&
    array_column($p['windows'],'column')===[0,2,4,0,2,4]&&
    array_column($p['windows'],'row')===[0,0,0,2,2,2],
    'Exactly one shared row/column and clipped edge windows');
routing_check($p['windows'][0]['sources']===['a','b']&&$p['windows'][2]['sources']===['b','c']&&
    $p['windows'][0]['source_nodes']===21&&$p['windows'][0]['within_node_budget']&&
    $p['windows'][1]['window']['longitude_west']==='-179','Aligned antimeridian source routing includes common edges');
routing_check($p['rejected']===[['id'=>'misaligned','reason'=>'misaligned'],['id'=>'outside','reason'=>'outside-region'],
    ['id'=>'periodic','reason'=>'unsupported-grid'],['id'=>'resolution','reason'=>'misaligned']],
    'Explicit incompatible source diagnostics');
routing_check($call(array_replace($in,['sources'=>array_reverse($sources)]))===$p,'Source inventory order does not change plan');
$tiles=['a'=>routing_tile($a,0,0),'b'=>routing_tile($b,2,0),'c'=>routing_tile($c,5,2)];
$nodes=[];
foreach($p['windows'] as $w) {
    $m=cms_core_api_call('block.position.terrain_mosaic',['tiles'=>array_map(static fn($id)=>$tiles[$id],$w['sources']),
        'anchor_longitude'=>'179','window'=>$w['window']],null,1);
    routing_check($m['available_nodes']===$w['footprint_nodes'],'Fully populated fixture agrees with footprint count');
    foreach($m['terrain']['grid']['values_m'] as $y=>$line) foreach($line as $x=>$height) {
        $key=($w['row']+$y).':'.($w['column']+$x);
        if(array_key_exists($key,$nodes)) routing_check($height===$nodes[$key],'Shared window node is physically identical');
        $nodes[$key]=$height;
    }
}
routing_check(count($nodes)===24&&count(array_filter($nodes,static fn($v)=>$v!==null))===20,
    'All regional nodes represented exactly once after seam deduplication');
$missing=$tiles;$missing['a']['grid']['values_m'][0][0]=null;
$m=cms_core_api_call('block.position.terrain_mosaic',['tiles'=>[$missing['a'],$missing['b']],
    'anchor_longitude'=>'179','window'=>$p['windows'][0]['window']],null,1);
routing_check($p['windows'][0]['state']==='complete-footprint'&&$m['state']==='partial'&&$m['available_nodes']===8,
    'Footprint completeness never guarantees elevation completeness');
$empty=$call(array_replace($in,['sources'=>[]]));
routing_check($empty['state']==='unavailable'&&$empty['footprint_nodes']===0&&count($empty['windows'])===6&&
    $empty['windows'][0]['sources']===[],'Uncovered windows remain explicit');
$large=['anchor_longitude'=>'0','region'=>routing_window('0','0',2,513,'0.01'),
    'window_rows'=>2,'window_columns'=>128,'sources'=>[]];
$plan=$call($large);
routing_check(count($plan['windows'])===5&&$plan['windows'][4]['column']===508&&
    $plan['windows'][4]['window']['columns']===5,'Region can exceed one mosaic dimension');
$heavy=[];for($i=0;$i<9;++$i) $heavy[]=routing_footprint('large-'.$i,routing_window('0','0',128,128,'0.01'));
$over=$call(['anchor_longitude'=>'0','region'=>routing_window('0','0',2,2,'0.01'),
    'window_rows'=>2,'window_columns'=>2,'sources'=>$heavy]);
routing_check($over['state']==='complete-footprint'&&$over['windows'][0]['source_nodes']===147456&&
    !$over['windows'][0]['within_node_budget'],'Plan identifies a geometrically covered but over-budget window');
foreach([['window_rows'=>1],['window_rows'=>256,'window_columns'=>256],['region'=>routing_window('0','0',1024,1024,'0.01')],
    ['region'=>routing_window('0','0',20,20,'0.01'),'window_rows'=>2,'window_columns'=>2],
    ['sources'=>[$a,$a]]] as $patch)
    routing_reject(fn()=>$call(array_replace($in,$patch)),'Invalid region plan');
echo "POSITION_TERRAIN_ROUTING=PASS checks=$n\n";
