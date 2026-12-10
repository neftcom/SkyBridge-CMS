<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/timeline.php';

// Bind prepared, authorized layer data to one panel of an existing timeline.
// Only the provider knows how to enumerate the object IDs in its typed payload.
function cms_visualizer_bind_frame_layer(array $timeline, int $panel, string $sourceSha, array $layer, callable $objectIds): array {
    $scene = $timeline['scene_sha256'][$panel] ?? null;
    if (($timeline['format'] ?? null) !== 1 || ($layer['format'] ?? null) !== 1 ||
        !is_string($scene) || !preg_match('/^[a-f0-9]{64}$/D', $scene) || ($layer['scene_sha256'] ?? null) !== $scene ||
        !preg_match('/^[a-f0-9]{64}$/D', $sourceSha) || ($layer['track_sha256'] ?? null) !== $sourceSha ||
        !is_string($layer['coordinate_frame'] ?? null) || !preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $layer['coordinate_frame']))
        throw new InvalidArgumentException('visualizer_layer_source');

    $frames = cms_visualizer_list($layer['frames'] ?? null, 512);
    if (!$frames || count($frames) !== count($timeline['frames'])) throw new InvalidArgumentException('visualizer_layer_coverage');
    foreach ($frames as $index => $frame) {
        $target = $timeline['frames'][$index];
        if (!is_int($frame['epoch'] ?? null) || $frame['epoch'] !== $target['epoch'])
            throw new InvalidArgumentException('visualizer_layer_epoch');
        $available = [];
        foreach ($target['objects'] as $object) {
            if ($object['panel'] === $panel) $available[$object['object_id']] = true;
        }
        foreach (cms_visualizer_list($objectIds($frame), 4096) as $id) {
            if (!is_string($id) || !isset($available[$id])) throw new InvalidArgumentException('visualizer_layer_object');
        }
    }
    return $layer;
}
