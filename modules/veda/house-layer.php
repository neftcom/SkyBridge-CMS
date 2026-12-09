<?php
// SPDX-License-Identifier: MIT
// Equal and whole-sign houses. Astronomy owns angles and cusps, Astrology
// identifies the rising sign, Geometry partitions the circle.
require_once dirname(__DIR__,2).'/system/core/api.php';

function veda_house_layer(array $frame,array $raw,?CmsCoreApiContext $ctx=null,string $system='equal'): array {
    if(!in_array($system,['equal','whole-sign'],true))throw new LogicException('Veda house system.');
    $cusps=$raw['cusps']??[];
    if(array_column($cusps,'house')!==range(1,12))throw new LogicException('Veda house coverage.');
    $offset=$raw['ayanamsa']??null;
    if(!is_string($offset)||!is_numeric($offset)||!is_finite((float)$offset)||abs((float)$offset)>360)
        throw new LogicException('Veda house offset.');
    $values=[$raw['ascendant']??null,$raw['midheaven']??null,...array_column($cusps,'longitude')];
    $normalize=[];
    foreach($values as $v) {
        if(!is_string($v)||!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>360)
            throw new LogicException('Veda house longitude.');
        foreach([(float)$v,(float)$v-(float)$offset] as $lon)$normalize[]=['degrees'=>sprintf('%.17H',$lon)];
    }
    $angles=cms_core_api_read_many('block.geometry.normalize_exact',$normalize,$ctx);
    $modes=[];
    foreach(['tropical'=>0,'lahiri'=>1] as $mode=>$i) {
        $longitudes=[];
        for($j=0;$j<14;$j++) {
            $v=round((float)$angles[2*$j+$i]['unsigned'],10);
            $longitudes[]=number_format($v>=360.0?0.0:$v,10,'.','');
        }
        $starts=array_slice($longitudes,2);
        if($starts[0]!==$longitudes[0])throw new LogicException('Veda first house must start at ASC.');
        $positions=array_map(static fn($p)=>$p[$mode]['longitude'],$frame['positions']);
        $partition=cms_core_api_call('block.geometry.circular_partition',[
            'starts'=>$starts,'angles'=>$positions,'minimum_width'=>'0.00000001'],$ctx,1);
        foreach($partition['widths'] as $width)if(abs((float)$width-30)>1e-7)
            throw new LogicException('Veda equal-house width.');
        if($system==='whole-sign') {
            $sign=cms_core_api_call('block.astrology.varga_sign',['longitude'=>$longitudes[0],'division'=>1],$ctx,1)['sign'];
            $starts=[];for($j=0;$j<12;$j++)$starts[]=number_format((($sign-1+$j)%12)*30,10,'.','');
            $partition=cms_core_api_call('block.geometry.circular_partition',[
                'starts'=>$starts,'angles'=>$positions,'minimum_width'=>'0.00000001'],$ctx,1);
        }
        $rows=[];
        foreach($frame['positions'] as $j=>$p)$rows[]=['object_id'=>$p['object_id'],'house'=>$partition['sectors'][$j]];
        // Classification is explicitly in the selected zodiac; near-boundary
        // rounding may differ, so preserve each mode's own authoritative rows.
        $modes[$mode]=['ascendant'=>$longitudes[0],'midheaven'=>$longitudes[1],'cusps'=>$starts,'members'=>$rows];
    }
    return ['format'=>1,'epoch'=>$frame['epoch'],'system'=>$system,'modes'=>$modes];
}
