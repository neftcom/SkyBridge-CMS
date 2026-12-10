<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__,2).'/system/core/api.php';

function veda_house_layer(array $frame,array $raw,?CmsCoreApiContext $ctx=null,string $system='equal'): array {
    $positions = [];
    foreach ($frame['positions'] as $row) {
        $positions[] = ['object_id' => $row['object_id'], 'tropical' => $row['tropical']['longitude'],
            'lahiri' => $row['lahiri']['longitude']];
    }
    return cms_core_api_call('block.astrology.scene_houses', [
        'epoch' => $frame['epoch'], 'system' => $system, 'positions' => $positions,
        'ayanamsa' => $raw['ayanamsa'] ?? null, 'ascendant' => $raw['ascendant'] ?? null,
        'midheaven' => $raw['midheaven'] ?? null, 'cusps' => $raw['cusps'] ?? []
    ], $ctx, 1);
}
