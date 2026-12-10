<?php
// SPDX-License-Identifier: MIT
?>
<div data-result-panel="solar-cells" id="veda-result-solar-cells" role="tabpanel" aria-labelledby="veda-tab-solar-cells">
    <div class="table-wrap"><table><thead>
        <tr data-solar-frame-head hidden><th scope="col">#</th><th scope="col"><?=$vw('native_latitude')?></th><th scope="col"><?=$vw('native_longitude')?></th>
            <th scope="col"><?=$vw('native_state')?></th><th scope="col"><?=$vw('solar_altitude')?> (°)</th><th scope="col"><?=$vw('azimuth')?></th>
            <th scope="col"><?=$vw('solar_incidence_angle')?> (°)</th><th scope="col"><?=$vw('solar_incidence_map')?> (0–1)</th>
            <th scope="col"><?=$vw('solar_factor')?></th><th scope="col"><?=$vw('solar_clearance')?> (°)</th><th scope="col"><?=$vw('solar_samples')?></th></tr>
        <tr data-solar-duration-head hidden><th scope="col">#</th><th scope="col"><?=$vw('native_latitude')?></th><th scope="col"><?=$vw('native_longitude')?></th>
            <th scope="col"><?=$vw('solar_lit')?></th><th scope="col"><?=$vw('solar_dark')?></th><th scope="col"><?=$vw('solar_unknown')?></th><th scope="col">0–1</th></tr>
        </thead><tbody data-solar-cell-rows></tbody></table></div>
    <p data-solar-map-source></p>
    <details data-solar-window-receipts hidden><summary><?=$vw('solar_windows')?> · SHA-256</summary><ul></ul></details>
</div>
