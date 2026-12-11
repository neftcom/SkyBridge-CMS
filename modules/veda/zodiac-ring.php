<?php
// SPDX-License-Identifier: MIT
// The display basis follows the selected UTC. Astronomy owns the dated
// celestial rotation, Position owns the free-vector ENU conversion; no
// physical observation or model coordinate is replaced by the overlay.
require_once dirname(__DIR__,2).'/system/core/api.php';

function veda_zodiac_axes(int $epoch,array $observer,string $ayanamsa,?CmsCoreApiContext $ctx=null): array {
    $axes=cms_core_api_call('block.astronomy.ecliptic_bases',['utc'=>$epoch,'latitude'=>$observer['latitude'],
        'longitude'=>$observer['longitude'],'offset_degrees'=>$ayanamsa],$ctx,1);
    return veda_zodiac_ring($axes);
}
function veda_zodiac_ring(array $axes): array {
    $modes=static function(array $v):array {
        if(count($v)!==4)throw new LogicException('Veda zodiac basis count.');
        return ['tropical'=>array_slice($v,0,2),'lahiri'=>array_slice($v,2,2)];
    };
    return ['format'=>1,'epoch'=>$axes['utc'],'earth'=>$modes($axes['earth']),'local'=>$modes($axes['local'])];
}
