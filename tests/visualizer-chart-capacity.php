<?php
// SPDX-License-Identifier: MIT
// Shared chart contract: no DB, optional provider or browser required.
if(PHP_SAPI!=='cli')exit(2);
require_once dirname(__DIR__).'/system/core/visualizer/spatial-model.php';

function chart_capacity_check(bool $ok,string $label): void {
    if(!$ok)throw new LogicException($label);
}
function chart_capacity_reject(callable $fn,string $code): void {
    try {$fn();}catch(InvalidArgumentException $e){
        chart_capacity_check($e->getMessage()===$code,'Unexpected chart rejection: '.$e->getMessage());
        return;
    }
    throw new LogicException('Expected chart rejection: '.$code);
}
function chart_capacity_input(int $count,int $rows=6): array {
    $columns=[['id'=>'time','label'=>'Time','kind'=>'number']];$series=[];
    for($i=0;$i<$count;++$i) {
        $id='value-'.$i;
        $columns[]=['id'=>$id,'label'=>'Series '.$i,'kind'=>'number'];
        $series[]=['column'=>$id,'color'=>'#334455'];
    }
    $values=[];
    for($j=0;$j<$rows;++$j) {
        $row=[(string)$j];
        for($i=0;$i<$count;++$i)$row[]=$i===0&&$j===2?null:(string)($i+$j-10);
        $values[]=$row;
    }
    return ['dataset'=>['format'=>1,'columns'=>$columns,'rows'=>$values],
        'kind'=>'line','x_column'=>'time','series'=>$series,'width'=>720,'height'=>360,
        'title'=>'Capacity fixture','description'=>'Explicit sample identity','axis_color'=>'#334155',
        'x_bounds'=>['min'=>'0','max'=>(string)max(1,$rows-1)],
        'y_bounds'=>['min'=>'-90','max'=>'90'],'ticks'=>4];
}
foreach([1,8,9,10,15] as $n) {
    $in=chart_capacity_input($n);$plain=cms_visualizer_chart_scene($in);
    $linked=cms_visualizer_chart_scene($in,true);
    $spatial=cms_visualizer_spatial_chart($in);
    foreach(['line','scatter'] as $kind) {
        $fixture=array_replace($in,['kind'=>$kind]);
        $pair=cms_visualizer_chart_scene($fixture,true,true);
        chart_capacity_check($pair['spatial']===cms_visualizer_spatial_chart($fixture),'Paired native chart identity');
        unset($pair['spatial']);
        chart_capacity_check($pair===cms_visualizer_chart_scene($fixture,true),'Paired SVG identity');
    }
    chart_capacity_check(count($plain['scene']['layers'])===$n+1,'Every series appears in the SVG chart');
    chart_capacity_check(count($linked['links'])===6*$n-1&&$linked['missing']===1,'All available samples retain links');
    chart_capacity_check(count($spatial['series'])===$n&&$spatial['scene_sha256']===$linked['scene_sha256'],'Same series and receipt in native chart');
    chart_capacity_check($spatial['series'][0]['points'][2]['object_id']===null,'Missing sample not fabricated');
    chart_capacity_check($spatial['series'][$n-1]['points'][5]['object_id']==='dot-'.($n-1).'-5','Stable final selection identity');
}
chart_capacity_reject(fn()=>cms_visualizer_chart_scene(chart_capacity_input(16),true),'visualizer_list');
chart_capacity_reject(fn()=>cms_visualizer_chart_scene(chart_capacity_input(15,57),true),'visualizer_chart_budget');
$bad=chart_capacity_input(10);$bad['series'][9]=$bad['series'][0];
chart_capacity_reject(fn()=>cms_visualizer_chart_scene($bad,true),'visualizer_chart_series');
$small=chart_capacity_input(15);$small['height']=240;
chart_capacity_reject(fn()=>cms_visualizer_chart_scene($small,true),'visualizer_chart_viewport');
chart_capacity_reject(fn()=>cms_visualizer_chart_scene(chart_capacity_input(1),false,true),'visualizer_spatial_chart_links');
chart_capacity_reject(fn()=>cms_visualizer_chart_scene($bad,true,true),'visualizer_chart_series');
chart_capacity_reject(fn()=>cms_visualizer_chart_scene(chart_capacity_input(15,57),true,true),'visualizer_chart_budget');
echo "VISUALIZER_CHART_CAPACITY=PASS series=1,8,9,10,15; existing budgets retained\n";
