<?php
// SPDX-License-Identifier: MIT
// The authorized result is provided with the current observation model.
?>
<div data-result-panel="native-metrics" id="veda-result-native-metrics" role="tabpanel" aria-labelledby="veda-tab-native-metrics">
    <div data-native-terrain-metrics data-limit="<?=$vw('native_metric_limit')?>" data-unknown="<?=$vw('native_metric_unknown')?>" data-flat="<?=$vw('native_metric_flat')?>">
        <p><?=$vw('native_metrics_notice')?></p>
        <p role="status" data-native-metrics-status><?=$vw('native_metric_unknown')?></p>
        <div class="table-wrap" data-native-metrics-table hidden><table><thead><tr>
            <th scope="col">R/C</th><th scope="col"><?=$vw('native_latitude')?></th><th scope="col"><?=$vw('native_longitude')?></th>
            <th scope="col"><?=$vw('native_height')?></th><th scope="col"><?=$vw('native_slope')?></th><th scope="col"><?=$vw('native_aspect')?></th><th scope="col"><?=$vw('native_state')?></th>
        </tr></thead><tbody data-native-metrics-rows></tbody></table></div>
        <p class="veda-plane-caption" data-native-metrics-source></p>
    </div>
</div>
