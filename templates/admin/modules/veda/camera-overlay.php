<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__,2).'/components/icons.php';
?>
<div class="veda-camera-overlay" data-earth-controls hidden role="group" aria-label="<?=$cameraText('earth_view_controls')?>">
    <div class="veda-camera-presets">
        <button type="button" class="veda-navigation-icon" data-earth-view="overview" aria-label="<?=$cameraText('camera_overview')?>" title="<?=$cameraText('camera_overview')?>" disabled><?=cms_admin_icon('web')?></button>
        <?php if(!empty($previewCamera)): ?>
        <button type="button" class="veda-navigation-icon" data-earth-view="region" aria-label="<?=$cameraText('earth_view_region')?>" title="<?=$cameraText('earth_view_region')?>" disabled><?=cms_admin_icon('map')?></button>
        <?php endif; ?>
        <button type="button" class="veda-navigation-icon" data-earth-view="local" aria-label="<?=$cameraText('camera_position')?>" title="<?=$cameraText('camera_position')?>" disabled><?=cms_admin_icon('pin')?></button>
    </div>
    <div class="veda-camera-zoom" role="group" aria-label="<?=$cameraText('camera_zoom')?>">
        <button type="button" class="veda-navigation-icon" data-earth-zoom-step="-1" aria-label="<?=$cameraText('camera_zoom')?> −" title="<?=$cameraText('camera_zoom')?> −" disabled><?=cms_admin_icon('minus')?></button>
        <input type="range" min="0" max="1000" step="1" value="0" data-earth-zoom aria-label="<?=$cameraText('camera_zoom')?>" title="<?=$cameraText('camera_zoom')?>" disabled>
        <button type="button" class="veda-navigation-icon" data-earth-zoom-step="1" aria-label="<?=$cameraText('camera_zoom')?> +" title="<?=$cameraText('camera_zoom')?> +" disabled><?=cms_admin_icon('plus')?></button>
    </div>
    <p role="status" data-earth-basemap-missing hidden><?=$cameraText('earth_basemap_missing')?></p>
</div>
