<?php
// SPDX-License-Identifier: MIT
// Shared, translated presentation-only camera controls. Never submits a form.
if(!is_callable($earthText??null))throw new InvalidArgumentException('earth_view_labels');
?>
<div class="veda-earth-controls" data-earth-controls hidden role="group" aria-label="<?=$earthText('earth_view_controls')?>">
    <div class="veda-earth-buttons">
        <?php foreach(['overview','region','local'] as $viewMode): ?>
        <button type="button" data-earth-view="<?=$viewMode?>" disabled><?=$earthText('earth_view_'.$viewMode)?></button>
        <?php endforeach; ?>
    </div>
    <?php if(empty($earthSharedLayers)): ?><label class="veda-earth-place-toggle"><input type="checkbox" data-earth-places disabled> <?=$earthText('earth_places')?></label><?php endif; ?>
    <p role="status" data-earth-basemap-missing hidden><?=$earthText('earth_basemap_missing')?></p>
</div>
