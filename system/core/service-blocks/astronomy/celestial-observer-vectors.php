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
