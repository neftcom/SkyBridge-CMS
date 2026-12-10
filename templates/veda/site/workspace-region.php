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
<div data-region-navigation-controls>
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
</div>
<?php if($mesh!==null&&$mesh['faces']&&isset($result['model']['observation']['terrain_surface']['source_sha256'])):
    $faces=array_map(static fn($f)=>[$mesh['node_indices'][$f['a']],$mesh['node_indices'][$f['b']],$mesh['node_indices'][$f['c']]],$mesh['faces']);
    $viewportPayload=veda_workspace_viewport_payload($reviewed,$result);
    // The camera is not a physical input. Echo only bounded state for the same reviewed plan and ENU origin.
    $cameraContext=hash('sha256',json_encode([$n['plan_sha256'],$reviewed['input']['observer']],JSON_THROW_ON_ERROR));
    $cameraRaw=$_POST['region_camera_state']??'';$cameraState='';
    if(is_string($cameraRaw)&&strlen($cameraRaw)<=512){
        $cameraDecoded=json_decode($cameraRaw,true,8);
        if(is_array($cameraDecoded)&&($cameraDecoded['context']??null)===$cameraContext)$cameraState=$cameraRaw;
    } ?>
<input type="hidden" name="region_camera_state" value="<?=$h($cameraState)?>">
<input type="hidden" name="region_camera_mode_present" value="1">
<label hidden><input type="checkbox" name="region_camera_auto" value="1" data-region-camera-auto
    <?=(($_POST['region_camera_mode_present']??null)!=='1'||($_POST['region_camera_auto']??null)==='1')?'checked':''?>> <?=$tr('content_auto')?> · 3D</label>
<button type="button" data-region-camera-fit="<?=$h(json_encode($faces,JSON_THROW_ON_ERROR))?>"
    data-viewport-physical="<?=$h($viewportPayload['physical']??'')?>" data-camera-context="<?=$h($cameraContext)?>" data-source-sha256="<?=$h(hash('sha256',cms_visualizer_dataset_bytes($mesh)))?>" hidden>3D → <?=$tr('visualizer_terrain_region_viewport')?></button>
<output data-region-camera-status aria-live="polite" hidden><?=$tr('visualizer_terrain_map_unavailable')?></output>
<?php endif; ?>
<?php if($mesh!==null): ?>
<p><?=$tr('visualizer_terrain_region_detail')?>: <span data-viewport-detail="0"><?=$h((string)$mesh['stride'])?></span> ·
<?=$tr('visualizer_terrain_region_selected')?>: <span data-viewport-detail="1"><?=$h((string)$mesh['visible_windows'])?></span> / <span data-viewport-detail="2"><?=$h((string)$mesh['selected_windows'])?></span> ·
<?=$tr('visualizer_terrain_region_cells')?>: <span data-viewport-detail="3"><?=$h((string)$mesh['represented_viewport_cells'])?></span> / <span data-viewport-detail="4"><?=$h((string)$mesh['viewport_cells'])?></span></p>
<?php endif; ?>
</fieldset>
