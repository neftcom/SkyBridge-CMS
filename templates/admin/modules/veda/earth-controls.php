<?php
// SPDX-License-Identifier: MIT
// Shared, translated presentation-only camera controls. Never submits a form.
if(!is_callable($earthText??null))throw new InvalidArgumentException('earth_view_labels');
require_once dirname(__DIR__,2).'/components/icons.php';
?>
<div class="veda-earth-controls" data-earth-controls hidden role="group" aria-label="<?=$earthText('earth_view_controls')?>">
    <div class="veda-earth-buttons">
        <?php foreach(['overview','region','local'] as $viewMode): ?>
        <button type="button" class="veda-navigation-icon" data-earth-view="<?=$viewMode?>" disabled aria-label="<?=$earthText('earth_view_'.$viewMode)?>" title="<?=$earthText('earth_view_'.$viewMode)?>"><?=cms_admin_icon(['overview'=>'web','region'=>'map','local'=>'target'][$viewMode])?></button>
        <?php endforeach; ?>
    </div>
    <?php if(empty($earthSharedLayers)): ?><label class="veda-earth-place-toggle"><input type="checkbox" data-earth-places disabled> <?=$earthText('earth_places')?></label>
    <label><input type="checkbox" data-earth-relief disabled> <?=$earthText('scene_terrain')?></label><?php endif; ?>
    <p role="status" data-earth-basemap-missing hidden><?=$earthText('earth_basemap_missing')?></p>
</div>
