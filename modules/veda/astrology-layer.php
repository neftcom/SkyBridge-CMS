<?php
// SPDX-License-Identifier: MIT
// Thematic presentation only. Astronomy supplies geocentric longitude;
// Geometry normalizes the selected zodiac and Astrology supplies D1/aspects.
require_once dirname(__DIR__,2).'/system/core/api.php';
require_once dirname(__DIR__,2).'/system/core/visualizer/frame-layer.php';
require_once __DIR__.'/zodiac-ring.php';
require_once __DIR__.'/house-layer.php';

function veda_astrology_frame(int $epoch,array $samples,array $angular,?CmsCoreApiContext $ctx=null): array {
    $byBody = array_column($angular['positions'], null, 'body');
    if (count($byBody) !== count($angular['positions']) || count($byBody) !== count($samples))
        throw new LogicException('Veda angular coverage.');
    $positions = [];
    foreach ($samples as $sample) {
        $body = $sample['body'];
        if ($sample['epoch'] !== $epoch || !isset($byBody[$body])) throw new LogicException('Veda angular sample.');
        $positions[] = ['object_id' => $sample['object_id'], 'body' => $body, 'longitude' => $byBody[$body]['longitude']];
    }
    return cms_core_api_call('block.astrology.scene_frame', [
        'epoch' => $epoch, 'ayanamsa' => $angular['ayanamsa'], 'positions' => $positions
    ], $ctx, 1);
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
    $frames=[];$ringFailureLogged=false;$houseFailureLogged=false;
    $observer=$model['observation']['observer'];
    foreach($requests as $index=>$request) {
        $epoch=$epochs[$index];$raw=null;
        // One provider sample supplies both angular positions and houses when
        // available. Fall back to the existing angular-only read at locations
        // where house calculation is unsupported. Never invent house values.
        try {
            $raw=cms_core_api_call('block.astronomy.ephemeris_sample',[
                'utc'=>$epoch,'latitude'=>$observer['latitude'],'longitude'=>$observer['longitude'],
                'ayanamsa'=>'lahiri','houses'=>'equal','nodes'=>'mean'],$ctx,1);
            $row=$raw;
            $row['positions']=array_values(array_filter($raw['positions'],static fn($p)=>in_array($p['body'],$request['bodies'],true)));
            $frame=veda_astrology_frame($epoch,$byEpoch[$epoch],$row,$ctx);
        } catch(Throwable $e){
            $raw=null;
            if(!$houseFailureLogged){error_log('Veda: house sample unavailable: '.get_class($e));$houseFailureLogged=true;}
            $row=cms_core_api_call('block.astronomy.angular_sample',$request,$ctx,1);
            $frame=veda_astrology_frame($epoch,$byEpoch[$epoch],$row,$ctx);
        }
        if($raw!==null)try {
            $frame['houses']=veda_house_layer($frame,$raw,$ctx);
            $frame['whole_sign_houses']=veda_house_layer($frame,$raw,$ctx,'whole-sign');
        }
        catch(Throwable $e){if(!$houseFailureLogged){error_log('Veda: houses unavailable: '.get_class($e));$houseFailureLogged=true;}}
        try {$frame['ring']=veda_zodiac_axes($epoch,$observer,$row['ayanamsa'],$ctx);}
        catch(Throwable $e){if(!$ringFailureLogged){error_log('Veda: zodiac ring unavailable: '.get_class($e));$ringFailureLogged=true;}}
        $frames[]=$frame;
    }
    $source = $model['observation']['track_sha256'];
    $layer = ['format'=>1, 'track_sha256'=>$source, 'scene_sha256'=>$model['earth']['model_sha256'],
        'profile'=>'major', 'coordinate_frame'=>'geocentric-ecliptic-longitude', 'frames'=>$frames];
    return cms_visualizer_bind_frame_layer($model['timeline'], 0, $source, $layer,
        static fn(array $frame): array => array_column($frame['positions'], 'object_id'));
}
