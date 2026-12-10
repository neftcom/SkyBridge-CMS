<?php
// SPDX-License-Identifier: MIT
$sectionSolarLabels=['sampled-clear'=>$visualizerWorkspaceLabels['solar_clear'],'sampled-obstructed'=>$visualizerWorkspaceLabels['solar_obstructed'],
    'sampled-contact'=>$visualizerWorkspaceLabels['solar_contact'],'unknown'=>$visualizerWorkspaceLabels['native_metric_unknown']];
?>
<div data-result-panel="section-shadow" id="veda-result-section-shadow" role="tabpanel" aria-labelledby="veda-tab-section-shadow"
    data-section-shadow-results data-unavailable="<?=$vw('section_solar_unavailable')?>" data-limit="<?=$vw('section_solar_dynamic_limit')?>"
    data-stale="<?=$vw('section_solar_dynamic_stale')?>"
    data-cache-reuse="<?=$vw('solar_cache_reuse')?>" data-cache-computed="<?=$vw('solar_cache_computed')?>"
    data-states="<?=htmlspecialchars(json_encode($sectionSolarLabels,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?>">
    <p data-section-shadow-status role="status"><?=$vw('section_solar_unavailable')?></p>
    <div class="table-wrap" data-section-shadow-table hidden>
        <table><thead><tr>
            <th scope="col"><?=$vw('section_solar_distance')?> (m)</th><th scope="col"><?=$vw('native_height')?> (m)</th>
            <th scope="col"><?=$vw('solar_altitude')?> (°)</th><th scope="col"><?=$vw('azimuth')?></th>
            <th scope="col"><?=$vw('section_solar_horizon')?> (°)</th><th scope="col"><?=$vw('solar_clearance')?> (°)</th>
            <th scope="col"><?=$vw('section_solar_peak')?></th><th scope="col"><?=$vw('solar_samples')?></th><th scope="col"><?=$vw('native_state')?></th>
        </tr></thead><tbody data-section-shadow-rows></tbody></table>
    </div>
    <div data-section-shadow-boundaries hidden><h3><?=$vw('section_solar_boundary')?></h3><ul></ul></div>
    <p data-section-shadow-source class="veda-plane-caption"></p>
</div>
