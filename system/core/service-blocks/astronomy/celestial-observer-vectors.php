<?php
// SPDX-License-Identifier: MIT
// Unit directions only. Display scale and observer height do not enter a free-vector rotation.
function cms_astronomy_celestial_observer_vectors(array $input): array {
    $result = cms_astronomy_celestial_transform([
        'source_frame' => $input['source_frame'], 'target_frame' => 'earth-rotating-equatorial',
        'utc' => $input['utc'], 'directions' => $input['directions']
    ]);
    $earth = array_column($result['directions'], 'vector');
    $local = cms_core_api_call('block.position.local_vectors', [
        'latitude_origin' => $input['latitude'], 'longitude_origin' => $input['longitude'],
        'direction' => 'ecef_to_enu', 'vectors' => $earth
    ], null, 1)['vectors'];
    $directions = [];
    foreach ($result['directions'] as $i => $row)
        $directions[] = ['id' => $row['id'], 'earth' => $earth[$i], 'local' => $local[$i]];
    return ['utc' => $result['utc'], 'source_frame' => $result['source_frame'],
        'transform_sha256' => hash('sha256', json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
        'directions' => $directions];
}

function cms_astronomy_sky_overview(array $in): array {
    cms_astronomy_utc($in['utc']);
    cms_astronomy_targets($in['bodies']);
    $sample=(new CmsAstronomyCandidate())->equatorialSample($in['utc'],$in['bodies']);
    $directions=[];
    foreach($sample['positions'] as $p)$directions[]=['id'=>$p['body'],
        'longitude_degrees'=>$p['right_ascension_degrees'],'latitude_degrees'=>$p['declination_degrees']];
    $fixed=cms_astronomy_celestial_transform(['source_frame'=>'true-equatorial-of-date',
        'target_frame'=>'earth-rotating-equatorial','utc'=>$in['utc'],'directions'=>$directions]);
    $rows=[];
    foreach($fixed['directions'] as $row)$rows[]=['id'=>$row['id'],'vector'=>$row['vector']];
    return ['utc'=>$sample['utc'],'frame'=>$fixed['target_frame'],'engine'=>$sample['engine'],'directions'=>$rows];
}

function cms_astronomy_ecliptic_bases(array $in,?callable $transform=null): array {
    $offset=(float)$in['offset_degrees'];
    if(!is_numeric($in['offset_degrees'])||!is_finite($offset)||abs($offset)>360.0)
        throw new InvalidArgumentException('Ecliptic offset.');
    $angles=cms_core_api_read_many('block.geometry.normalize_exact',array_map(
        static fn($x)=>['degrees'=>sprintf('%.17H',$x)],[0.0,90.0,$offset,$offset+90.0]),null);
    $directions=[];
    foreach($angles as $i=>$a) {
        $v=(float)$a['unsigned'];
        $directions[]=['id'=>'axis-'.$i,'longitude_degrees'=>sprintf('%.17H',$v>=360.0?0.0:$v),
            'latitude_degrees'=>'0'];
    }
    $request=['source_frame'=>'true-ecliptic-of-date','utc'=>$in['utc'],'directions'=>$directions,
        'latitude'=>$in['latitude'],'longitude'=>$in['longitude']];
    $result=$transform===null?cms_astronomy_celestial_observer_vectors($request):$transform($request);
    if(($result['utc']??null)!==$in['utc']||($result['source_frame']??null)!==$request['source_frame']||
        array_column($result['directions']??[],'id')!==array_column($directions,'id'))
        throw new LogicException('Ecliptic transform identity.');
    $earth=array_column($result['directions'],'earth');
    $local=array_column($result['directions'],'local');
    return ['utc'=>$result['utc'],'earth'=>$earth,'local'=>$local];
}
