<?php
// SPDX-License-Identifier: MIT
?>
<details class="wide veda-terrain-detail" data-terrain-detail hidden
    data-native="<?=$vw('terrain_detail_native')?>" data-overview="<?=$vw('terrain_detail_overview')?>"
    data-budget="<?=$vw('terrain_detail_budget')?>" data-stale="<?=$vw('terrain_detail_stale')?>"
    data-unavailable="<?=$vw('terrain_detail_unavailable')?>" data-busy="<?=$vw('terrain_detail_busy')?>"
    data-cells="<?=$vw('terrain_detail_cells')?>">
    <summary><?=$vw('terrain_detail')?> · <output data-terrain-detail-summary></output></summary>
    <p class="veda-plane-caption"><?=$vw('terrain_detail_help')?></p>
    <p role="status" data-terrain-detail-status></p>
    <div data-terrain-detail-navigation></div>
    <button type="button" data-terrain-detail-refine><?=$vw('terrain_detail_refine')?></button>
    <label data-terrain-density-control hidden><?=$vw('terrain_detail')?> <select data-terrain-map-density-choice>
        <option value="fit"><?=$vw('terrain_map_fit')?></option><option value="cells"><?=$vw('terrain_map_cells')?></option>
    </select></label>
</details>
