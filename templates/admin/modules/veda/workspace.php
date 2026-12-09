<?php
// SPDX-License-Identifier: MIT
// Reusable workspace markup. Trusted caller supplies translated labels.
// No vendor script, source selector, public route or permission grant here.
if(!is_array($visualizerWorkspaceLabels??null))throw new InvalidArgumentException('visualizer_workspace_labels');
$vw=static function(string $key)use($visualizerWorkspaceLabels):string {
    $text=$visualizerWorkspaceLabels[$key]??null;
    if(!is_string($text)||$text==='')throw new InvalidArgumentException('visualizer_workspace_label');
    return htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
};
?>
<div class="cms-observation-workspace" data-visualizer-workspace
    data-initial-view="<?=($visualizerInitialView??null)==='earth'?'earth':'both'?>"
    data-mode-topocentric="<?=$vw('mode_topocentric')?>" data-mode-geocentric="<?=$vw('mode_geocentric')?>">
    <header><h1><?=$vw('title')?></h1><p data-sky-source></p><p><?=$vw('notice')?></p>
        <p data-sky-reference hidden data-equator="<?=isset($visualizerWorkspaceLabels['reference_equator'])?$vw('reference_equator'):'δ = 0°'?>"
            data-ecliptic="<?=isset($visualizerWorkspaceLabels['reference_ecliptic'])?$vw('reference_ecliptic'):'β = 0°'?>"
            data-zodiac="<?=$vw('reference_longitude')?>"></p>
        <p data-sky-surface hidden data-label="<?=isset($visualizerWorkspaceLabels['surface'])?$vw('surface'):'DEM'?>"
            data-unavailable="<?=$vw('surface_unavailable')?>" data-complete="<?=$vw('surface_complete')?>" data-partial="<?=$vw('surface_partial')?>"></p></header>
    <div class="workspace" data-spatial-layout="both">
        <?php require __DIR__.'/scene-controls.php'; ?>
        <section class="wide veda-shared-time">
            <div class="time">
                <button type="button" data-sky-step="-1" aria-label="<?=$vw('previous')?>">−</button>
                <label for="time-cursor">UTC</label><input id="time-cursor" type="range" min="0" max="0" value="0" step="1" data-sky-time>
                <button type="button" data-sky-step="1" aria-label="<?=$vw('next')?>">+</button>
                <button type="button" data-sky-play data-play-label="<?=$vw('play')?>" data-pause-label="<?=$vw('pause')?>" aria-pressed="false"><?=$vw('play')?></button>
                <output data-sky-clock aria-live="polite"></output>
            </div>
        </section>
        <section class="wide local-observation" data-spatial-panel="local">
            <div class="panel-head"><h2><?=$vw('sky')?></h2><button type="button" data-camera-reset="three"><?=$vw('reset')?></button></div>
            <div class="pane" id="local" data-renderer="three"></div>
        </section>
        <section class="wide" data-spatial-panel="earth">
            <div class="panel-head"><h2><?=$vw('earth')?></h2><button type="button" data-camera-reset="cesium"><?=$vw('reset')?></button></div>
            <?php $earthText=$vw;require __DIR__.'/earth-controls.php';unset($earthText); ?>
            <div class="pane" id="globe" data-renderer="cesium"></div>
            <?php $earthText=$vw;$earthPreview=false;require __DIR__.'/earth-info.php';unset($earthText,$earthPreview); ?>
        </section>
            <?php if(isset($visualizerWorkspaceLabels['astrology_layer'])): ?>
            <section class="wide" data-astrology-layer>
                <div class="panel-head"><label><input type="checkbox" data-astrology-toggle checked> <?=$vw('astrology_layer')?></label>
                    <select data-astrology-zodiac aria-label="<?=$vw('astrology_layer')?>"><option value="lahiri"><?=$vw('zodiac_lahiri')?></option><option value="tropical"><?=$vw('zodiac_tropical')?></option></select></div>
                <div class="panel-head"><label><input type="checkbox" data-zodiac-toggle checked> <?=$vw('zodiac_ring')?></label>
                    <label><input type="checkbox" data-aspect-toggle checked> <?=$vw('aspects')?></label></div>
                <p><?=$vw('astrology_note')?></p><p data-astrology-status role="status" hidden><?=$vw('astrology_unavailable')?></p>
                <p data-zodiac-status role="status" hidden><?=$vw('zodiac_ring_unavailable')?></p>
                <ul data-astrology-positions></ul><h3><?=$vw('aspects')?></h3><ul data-astrology-aspects></ul>
                <label><input type="checkbox" data-house-toggle checked> <?=$vw('house_layer')?></label>
                <select data-house-system aria-label="<?=$vw('house_layer')?>"><option value="equal"><?=$vw('equal_houses')?></option><option value="whole-sign"><?=$vw('whole_sign_houses')?></option></select>
                <p data-house-status role="status" hidden><?=$vw('houses_unavailable')?></p><ul data-house-positions></ul>
            </section>
            <?php endif; ?>
        <section class="wide">
            <div data-sky-legend></div>
            <h2><?=$vw('altitude_chart')?></h2><div class="pane" id="chart" data-renderer="chart"></div>
        </section>
        <section class="wide">
            <h2><?=$vw('sample')?></h2>
            <div class="table-wrap"><table><thead><tr>
                <th scope="col"><?=$vw('body')?></th><th scope="col"><?=$vw('altitude')?></th>
                <th scope="col"><?=$vw('azimuth')?></th><th scope="col"><?=$vw('distance')?></th>
            </tr></thead><tbody data-sky-samples></tbody></table></div>
        </section>
    </div>
</div>
