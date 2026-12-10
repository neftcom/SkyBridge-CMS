<?php
// SPDX-License-Identifier: MIT
?>
<details class="wide veda-terrain-evidence" data-terrain-evidence hidden
    data-unavailable="<?=$vw('terrain_evidence_unavailable')?>">
    <summary><?=$vw('terrain_evidence')?></summary>
    <p><?=$vw('terrain_evidence_help')?></p>
    <label><?=$vw('terrain_evidence')?>
        <select data-evidence-kind form="veda-observer-form" name="veda_evidence_kind" disabled>
            <option value="metrics"><?=$vw('native_metrics')?></option>
            <option value="solar-frame"><?=$vw('solar_shadow_map')?></option>
            <option value="solar-duration"><?=$vw('solar_duration_map')?></option>
            <option value="section"><?=$vw('section_solar_dynamic')?></option>
        </select>
    </label>
    <input type="hidden" data-evidence-epoch form="veda-observer-form" name="veda_evidence_epoch">
    <input type="hidden" data-evidence-expected form="veda-observer-form" name="veda_evidence_expected">
    <p data-evidence-context></p>
    <label><?=$vw('terrain_evidence_rows')?>
        <input type="text" data-evidence-rows form="veda-observer-form" name="veda_evidence_rows" maxlength="160" placeholder="1,3,5" autocomplete="off">
    </label>
    <button type="button" data-evidence-add disabled><?=$vw('terrain_evidence_add')?></button>
    <button form="veda-observer-form" name="veda_evidence_action" value="preview" data-evidence-submit disabled><?=$vw('terrain_evidence_preview')?></button>
    <p role="status" data-evidence-status></p>
</details>
