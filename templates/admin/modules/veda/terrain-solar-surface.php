<?php
// SPDX-License-Identifier: MIT
// Shared legend for the Earth surface, local 3D terrain and metric plan.
?>
<div class="wide veda-solar-surface-status" data-native-solar-surface-status hidden
    data-frame-label="<?=$vw('solar_shadow_map')?>" data-duration-label="<?=$vw('solar_duration_map')?>">
    <p data-solar-surface-time></p>
    <p class="veda-plane-caption"><?=$vw('solar_surface_notice')?></p>
    <div class="veda-gradient-legend" data-solar-surface-frame>
        <?php foreach(['solar_clear'=>'#ffe29a','solar_obstructed'=>'#465c91','solar_back_facing'=>'#59636a','solar_contact'=>'#a761a5','native_metric_unknown'=>'#aeb8bf'] as $key=>$color): ?>
        <span><svg width="16" height="16" aria-hidden="true"><rect width="15" height="15" fill="<?=$color?>" stroke="#59636a"/></svg><?=$vw($key)?></span>
        <?php endforeach; ?>
    </div>
    <p class="veda-plane-caption" data-solar-surface-duration hidden><?=$vw('solar_lit_fraction')?></p>
    <div class="veda-gradient-legend"><?php foreach(['#59636a','#9d9968','#d7b85c','#f0c657','#ffe29a'] as $color): ?>
        <svg width="24" height="14" aria-hidden="true"><rect width="24" height="14" fill="<?=$color?>"/></svg>
        <?php endforeach; ?><span>0 → 1</span></div>
</div>
