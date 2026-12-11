<?php
// SPDX-License-Identifier: MIT
// Keep attribution visible without a separate information disclosure.
// Technical notes for the calculated scene are in its existing result tab.
if(!is_callable($earthText??null))throw new InvalidArgumentException('earth_view_labels');
?>
<div class="veda-map-attribution" data-earth-info>
    <div class="veda-earth-credit" data-earth-credit hidden></div>
    <?php if(!empty($earthPreview)): ?>
    <span data-observer-location-caption><?=$earthText(($rendererStatus??null)==='ready'?'view_sphere':'observation_grid')?></span>
    <code data-earth-basemap-diagnostic hidden></code>
    <?php endif; ?>
</div>
