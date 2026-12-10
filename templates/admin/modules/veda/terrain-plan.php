<?php
// SPDX-License-Identifier: MIT
// View only; the admitted spatial model supplies all vertices and receipts.
?>
<section class="wide veda-main-view" data-view-panel="ground" id="veda-view-panel-ground" role="tabpanel" aria-labelledby="veda-view-ground" hidden>
    <div data-terrain-plan>
        <h2><?=$vw('view_ground')?></h2>
        <div class="veda-ground-navigation" data-terrain-plan-navigation hidden>
            <div role="group" aria-label="<?=$vw('ground_zoom')?>">
                <button type="button" data-terrain-plan-nav="out" aria-label="<?=$vw('ground_zoom')?> −">−</button>
                <button type="button" data-terrain-plan-nav="in" aria-label="<?=$vw('ground_zoom')?> +">+</button>
            </div>
            <div role="group" aria-label="<?=$vw('ground_pan')?>">
                <?php foreach(['w'=>'← W','n'=>'↑ N','s'=>'↓ S','e'=>'→ E'] as $key=>$symbol): ?>
                <button type="button" data-terrain-plan-nav="<?=$key?>" aria-label="<?=$vw('ground_pan')?> <?=$symbol?>"><?=$symbol?></button>
                <?php endforeach; ?>
            </div>
            <button type="button" data-terrain-plan-nav="reset"><?=$vw('reset')?></button>
        </div>
        <svg class="veda-analysis-plane" data-terrain-plan-svg viewBox="0 0 640 520" role="img" aria-label="<?=$vw('view_ground')?>"></svg>
        <p data-terrain-plan-missing role="status" hidden><?=$vw('surface_unavailable')?></p>
        <p class="veda-plane-caption" data-terrain-height-notice><?=$vw('ground_notice')?></p>
        <p class="veda-plane-caption" data-terrain-plan-summary></p>
    </div>
</section>
