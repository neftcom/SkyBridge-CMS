<?php
// SPDX-License-Identifier: MIT
// Shared ground-lattice navigation, no source selection from browser input.
if(!defined('DR')||$reviewed===null||!$actor['owner']){http_response_code(404);return;}
$n=$reviewed['terrain_navigation'];$mesh=$reviewed['terrain']['mesh']??null;
?>
<fieldset class="veda-observer-location">
<legend><?=$tr('visualizer_terrain_region_viewport')?></legend>
<p><?=$tr('visualizer_terrain_region_viewport_help')?></p>
<input type="hidden" name="sky_region_plan" value="<?=$h($n['plan_sha256'])?>">
<input type="hidden" name="region_spec" value="<?=$h(json_encode($n['spec'],JSON_THROW_ON_ERROR))?>">
<input type="hidden" name="region_viewport" value="<?=$h(json_encode($n['viewport'],JSON_THROW_ON_ERROR))?>">
<input type="hidden" name="region_stride" value="0">
<div class="cms-region-ground-navigator" data-region-ground-navigator hidden>
<svg viewBox="0 0 100 100" preserveAspectRatio="none" width="300" height="140" role="img"
    aria-label="<?=$tr('visualizer_terrain_region_viewport')?>">
<rect x="0.5" y="0.5" width="99" height="99" fill="none" stroke="currentColor"/>
<rect data-region-ground-box fill="currentColor" fill-opacity="0.18" stroke="currentColor" vector-effect="non-scaling-stroke"/>
</svg><output data-region-ground-size aria-live="polite"></output>
</div>
<link rel="stylesheet" href="/templates/admin/assets/core/visualizer.css">
<script type="module" src="/templates/admin/assets/core/terrain-region-selection.js"></script>
<div class="cms-visualizer-toolbar">
<?php foreach(['zoom-in'=>['+','visualizer_zoom_in'],'zoom-out'=>['−','visualizer_zoom_out'],
    'left'=>['←','visualizer_left'],'right'=>['→','visualizer_right'],'up'=>['↑','visualizer_up'],
    'down'=>['↓','visualizer_down'],'reset'=>['↺','visualizer_reset']] as $action=>[$symbol,$key]): ?>
<button name="region_navigation" value="<?=$h($action)?>" aria-label="<?=$tr($key)?>" title="<?=$tr($key)?>"><?=$h($symbol)?></button>
<?php endforeach; ?>
</div>
<?php if($mesh!==null&&$mesh['faces']&&isset($result['model']['observation']['terrain_surface']['source_sha256'])):
    $faces=array_map(static fn($f)=>[$mesh['node_indices'][$f['a']],$mesh['node_indices'][$f['b']],$mesh['node_indices'][$f['c']]],$mesh['faces']); ?>
<button type="button" data-region-camera-fit="<?=$h(json_encode($faces,JSON_THROW_ON_ERROR))?>"
    data-source-sha256="<?=$h(hash('sha256',cms_visualizer_dataset_bytes($mesh)))?>" hidden>3D → <?=$tr('visualizer_terrain_region_viewport')?></button>
<output data-region-camera-status aria-live="polite" hidden><?=$tr('visualizer_terrain_map_unavailable')?></output>
<?php endif; ?>
<?php if($mesh!==null): ?>
<p><?=$tr('visualizer_terrain_region_detail')?>: <?=$h((string)$mesh['stride'])?> ·
<?=$tr('visualizer_terrain_region_selected')?>: <?=$h((string)$mesh['visible_windows'])?> / <?=$h((string)$mesh['selected_windows'])?> ·
<?=$tr('visualizer_terrain_region_cells')?>: <?=$h((string)$mesh['represented_viewport_cells'])?> / <?=$h((string)$mesh['viewport_cells'])?></p>
<?php endif; ?>
</fieldset>
