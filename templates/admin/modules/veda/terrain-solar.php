<?php
// SPDX-License-Identifier: MIT
// Authorized native solar result; colours show samples, not continuous light.
$solarStateLabels=['sampled-clear'=>$visualizerWorkspaceLabels['solar_clear'],'sampled-obstructed'=>$visualizerWorkspaceLabels['solar_obstructed'],
    'back-facing'=>$visualizerWorkspaceLabels['solar_back_facing'],'sampled-contact'=>$visualizerWorkspaceLabels['solar_contact'],
    'unknown'=>$visualizerWorkspaceLabels['native_metric_unknown']];
?>
<section class="wide veda-main-view" data-view-panel="solar" id="veda-view-panel-solar" role="tabpanel" aria-labelledby="veda-view-solar" hidden>
    <div data-native-solar-map data-unknown="<?=$vw('native_metric_unknown')?>" data-limit="<?=$vw('solar_analysis_limit')?>"
        data-frame-notice="<?=$vw('solar_shadow_help')?>" data-duration-notice="<?=$vw('solar_duration_help')?>"
        data-bins="<?=$vw('solar_bins')?>" data-distances="<?=$vw('solar_distances')?>" data-windows="<?=$vw('solar_windows')?>"
        data-cache-reuse="<?=$vw('solar_cache_reuse')?>" data-cache-computed="<?=$vw('solar_cache_computed')?>"
        data-states="<?=htmlspecialchars(json_encode($solarStateLabels,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?>">
        <label><?=$vw('solar_analysis')?> <select data-solar-map-mode disabled><option value="frames"><?=$vw('solar_shadow_map')?></option><option value="duration"><?=$vw('solar_duration_map')?></option></select></label>
        <p class="veda-plane-caption" data-solar-map-notice></p>
        <p data-solar-status role="status"><?=$vw('native_metric_unknown')?></p>
        <div class="veda-gradient-scroll" data-solar-map-scroll hidden><svg role="img" aria-label="<?=$vw('solar_analysis')?>"></svg></div>
        <div data-solar-map-legend hidden>
            <div class="veda-gradient-legend" data-solar-frame-legend>
                <?php foreach(['sampled-clear'=>'#ffe29a','sampled-obstructed'=>'#465c91','back-facing'=>'#59636a','sampled-contact'=>'#a761a5','unknown'=>'#aeb8bf'] as $state=>$color): ?>
                <span><svg width="16" height="16" aria-hidden="true"><rect width="15" height="15" fill="<?=$color?>" stroke="#59636a"/></svg><?=htmlspecialchars($solarStateLabels[$state],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></span>
                <?php endforeach; ?>
            </div>
            <p data-solar-duration-legend hidden><?=$vw('solar_lit_fraction')?></p>
            <div class="veda-gradient-legend"><?php foreach(['#59636a','#9d9968','#d7b85c','#f0c657','#ffe29a'] as $color): ?>
                <svg width="24" height="14" aria-hidden="true"><rect width="24" height="14" fill="<?=$color?>"/></svg>
                <?php endforeach; ?><span>0 → 1</span></div>
        </div>
    </div>
</section>
