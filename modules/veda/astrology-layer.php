<?php
// SPDX-License-Identifier: MIT
// Thematic presentation only. Astronomy supplies geocentric longitude;
// Geometry normalizes the selected zodiac and Astrology supplies D1/aspects.
require_once dirname(__DIR__,2).'/system/core/api.php';
require_once __DIR__.'/zodiac-ring.php';

function veda_astrology_frame(int $epoch,array $samples,array $angular,?CmsCoreApiContext $ctx=null): array {
    $positions=array_column($angular['positions'],null,'body');
    $offset=(float)$angular['ayanamsa'];
    if(count($positions)!==count($angular['positions'])||count($positions)!==count($samples)||!is_finite($offset))
        throw new LogicException('Veda angular coverage.');
    $normalize=[];$ids=[];
    foreach($samples as $s) {
        $body=$s['body'];$id=$s['object_id'];
        if($s['epoch']!==$epoch||!isset($positions[$body])||isset($ids[$id]))throw new LogicException('Veda angular sample.');
        $ids[$id]=$body;$lon=(float)$positions[$body]['longitude'];
        foreach([$lon,$lon-$offset] as $v)$normalize[]=['degrees'=>sprintf('%.17H',$v)];
    }
    $angles=cms_core_api_read_many('block.geometry.normalize_exact',$normalize,$ctx);
    $signInputs=[];$longitudes=[];
    foreach($angles as $angle) {
        $v=round((float)$angle['unsigned'],10);
        $lon=number_format($v>=360.0?0.0:$v,10,'.','');
        $longitudes[]=$lon;$signInputs[]=['longitude'=>$lon,'division'=>1];
    }
    $signs=cms_core_api_read_many('block.astrology.varga_sign',$signInputs,$ctx);
    $rows=[];$pairs=[];$members=[];
    foreach(array_keys($ids) as $i=>$id) {
        $t=2*$i;$l=$t+1;
        $rows[]=['object_id'=>$id,'body'=>$ids[$id],
            'tropical'=>['longitude'=>$longitudes[$t],'sign'=>$signs[$t]['sign']],
            'lahiri'=>['longitude'=>$longitudes[$l],'sign'=>$signs[$l]['sign']]];
        for($j=0;$j<$i;$j++) {
            $members[]=[$rows[$j]['object_id'],$id];
            $pairs[]=['left'=>$longitudes[2*$j],'right'=>$longitudes[$t],'relative_speed'=>null];
        }
    }
    $links=[];
    if($pairs)foreach(cms_core_api_call('block.astrology.longitude_aspect_pairs',['profile'=>'major','pairs'=>$pairs],$ctx,1)['rows'] as $r) {
        [$a,$b]=$members[$r['index']];
        $links[]=['a'=>$a,'b'=>$b,'aspect'=>$r['aspect'],'orb'=>$r['orb']];
    }
    return ['epoch'=>$epoch,'positions'=>$rows,'aspects'=>$links];
}
function veda_astrology_layer(array $model,?CmsCoreApiContext $ctx=null): array {
    $byEpoch=[];
    foreach($model['samples'] as $s)$byEpoch[$s['epoch']][]=$s;
    $requests=[];$epochs=array_column($model['timeline']['frames'],'epoch');
    foreach($epochs as $epoch) {
        $bodies=array_column($byEpoch[$epoch]??[],'body');
        if(!$bodies||count($bodies)>10||count(array_unique($bodies))!==count($bodies))throw new LogicException('Veda angular bodies.');
        $requests[]=['utc'=>$epoch,'ayanamsa'=>'lahiri','bodies'=>$bodies];
    }
    $frames=[];$index=0;$ringFailureLogged=false;
    foreach(array_chunk($requests,32) as $batch) {
        $angular=cms_core_api_read_many('block.astronomy.angular_sample',$batch,$ctx);
        foreach($angular as $row) {
            $epoch=$epochs[$index++];
            $frame=veda_astrology_frame($epoch,$byEpoch[$epoch],$row,$ctx);
            // Failure to obtain a dated ring does not hide the positions or aspects.
            try {$frame['ring']=veda_zodiac_axes($epoch,$model['observation']['observer'],$row['ayanamsa'],$ctx);}
            catch(Throwable $e){
                if(!$ringFailureLogged){error_log('Veda: zodiac ring unavailable: '.get_class($e));$ringFailureLogged=true;}
            }
            $frames[]=$frame;
        }
    }
    return ['format'=>1,'track_sha256'=>$model['observation']['track_sha256'],'profile'=>'major',
        'coordinate_frame'=>'geocentric-ecliptic-longitude','frames'=>$frames];
}
