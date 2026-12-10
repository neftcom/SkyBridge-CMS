<?php
// SPDX-License-Identifier: MIT
$sectionSolarLabels=['sampled-clear'=>$visualizerWorkspaceLabels['solar_clear'],'sampled-obstructed'=>$visualizerWorkspaceLabels['solar_obstructed'],
    'sampled-contact'=>$visualizerWorkspaceLabels['solar_contact'],'unknown'=>$visualizerWorkspaceLabels['native_metric_unknown']];
?>
<div data-section-shadow-legend hidden>
    <p data-section-shadow-time></p>
    <p class="veda-plane-caption"><?=$vw('section_solar_dynamic_notice')?></p>
    <div class="veda-gradient-legend">
        <?php foreach(['sampled-clear'=>'#c88a16','sampled-obstructed'=>'#465c91','sampled-contact'=>'#a761a5','unknown'=>'#89919c'] as $state=>$color): ?>
            <span><svg width="16" height="16" aria-hidden="true"><circle cx="8" cy="8" r="6" fill="<?=$color?>" stroke="#59636a"/></svg><?=htmlspecialchars($sectionSolarLabels[$state],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></span>
        <?php endforeach; ?>
    </div>
</div>
