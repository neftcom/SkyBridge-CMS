<?php
// SPDX-License-Identifier: MIT
// The display basis follows the selected UTC. Astronomy owns the dated
// celestial rotation, Position owns the free-vector ENU conversion; no
// physical observation or model coordinate is replaced by the overlay.
require_once dirname(__DIR__,2).'/system/core/api.php';

function veda_zodiac_axes(int $epoch,array $observer,string $ayanamsa,?CmsCoreApiContext $ctx=null,?callable $transform=null): array {
    $offset=(float)$ayanamsa;
    if(!is_numeric($ayanamsa)||!is_finite($offset)||abs($offset)>360.0)
        throw new LogicException('Veda zodiac offset.');
    $angles=cms_core_api_read_many('block.geometry.normalize_exact',array_map(
        static fn($x)=>['degrees'=>sprintf('%.17H',$x)],[0.0,90.0,$offset,$offset+90.0]),$ctx);
    $directions=[];
    foreach($angles as $i=>$a) {
        $v=(float)$a['unsigned'];
        $directions[]=['id'=>'zodiac-axis-'.$i,'longitude_degrees'=>sprintf('%.17H',$v>=360.0?0.0:$v),
            'latitude_degrees'=>'0'];
    }
    $request=['source_frame'=>'true-ecliptic-of-date','utc'=>$epoch,'directions'=>$directions,
        'latitude'=>$observer['latitude'],'longitude'=>$observer['longitude']];
    $result=$transform===null?cms_core_api_call('block.astronomy.celestial_observer_vectors',$request,$ctx,1):$transform($request);
    if(($result['utc']??null)!==$epoch||($result['source_frame']??null)!==$request['source_frame']||
        array_column($result['directions']??[],'id')!==array_column($directions,'id'))
        throw new LogicException('Veda zodiac transform identity.');
    $earth=array_column($result['directions'],'earth');
    $local=array_column($result['directions'],'local');
    $modes=static function(array $v):array {
        if(count($v)!==4)throw new LogicException('Veda zodiac basis count.');
        return ['tropical'=>array_slice($v,0,2),'lahiri'=>array_slice($v,2,2)];
    };
    return ['format'=>1,'epoch'=>$epoch,'earth'=>$modes($earth),'local'=>$modes($local)];
}
