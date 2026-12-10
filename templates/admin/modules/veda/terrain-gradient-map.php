<?php
// SPDX-License-Identifier: MIT
// Diagram of the already admitted native metric cells, never raw DEM bytes.
?>
<section class="wide veda-main-view" data-view-panel="gradients" id="veda-view-panel-gradients" role="tabpanel" aria-labelledby="veda-view-gradients" hidden>
    <div data-native-gradient-map data-limit="<?=$vw('native_metric_limit')?>" data-unknown="<?=$vw('native_metric_unknown')?>" data-flat="<?=$vw('native_metric_flat')?>" data-slope="<?=$vw('native_slope')?>" data-aspect="<?=$vw('native_aspect')?>">
        <h2><?=$vw('gradient_map_title')?></h2>
        <p class="veda-plane-caption"><?=$vw('gradient_map_notice')?></p>
        <p role="status" data-gradient-status><?=$vw('native_metric_unknown')?></p>
        <div class="veda-gradient-scroll" data-gradient-scroll hidden><svg role="img" aria-label="<?=$vw('gradient_map_title')?>"></svg></div>
        <div class="veda-gradient-legend" data-gradient-legend hidden>
            <?php foreach(['0°','>0–<5°','5–<15°','15–<30°','30–<45°','45–90°'] as $i=>$band): ?>
            <span><i data-gradient-band="<?=$i?>" aria-hidden="true"></i><?=htmlspecialchars($band,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></span>
            <?php endforeach; ?><span>× <?=$vw('native_metric_unknown')?></span><span>• <?=$vw('native_metric_flat')?></span>
        </div>
        <label><?=$vw('gradient_cell')?> <select data-gradient-chooser disabled><option value="">—</option></select></label>
        <p class="veda-plane-caption" data-gradient-detail aria-live="polite"></p>
    </div>
</section>
