<?php
// SPDX-License-Identifier: MIT
// Credits remain accessible outside the canvas; routine technical notes
// need not take space in the primary observation view.
if(!is_callable($earthText??null))throw new InvalidArgumentException('earth_view_labels');
?>
<details class="veda-visualization-info" data-earth-info>
    <summary><?=$earthText('visualization_info')?></summary>
    <div class="veda-earth-credit" data-earth-credit hidden></div>
    <?php if(!empty($earthPreview)): ?>
    <p data-observer-location-caption><?=$earthText('observation_grid')?></p>
    <p><?=$earthText('observation_waiting')?></p>
    <?php endif; ?>
    <p><?=$earthText('earth_view_help')?></p>
    <code data-earth-basemap-diagnostic hidden></code>
</details>
