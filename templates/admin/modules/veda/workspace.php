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
$hasAstrology=isset($visualizerWorkspaceLabels['astrology_layer']);
$terrainMarkup=is_string($visualizerTerrainMarkup??null)?$visualizerTerrainMarkup:'';
$tabs=($hasAstrology?['layers'=>'scene_layers','positions'=>'result_positions','aspects'=>'aspects','houses'=>'house_layer']:[])
    +['chart'=>'result_chart','samples'=>'result_samples']+($terrainMarkup!==''?['terrain'=>'scene_terrain']:[])+['info'=>'visualization_info'];
?>
<div class="cms-observation-workspace" data-visualizer-workspace
    data-observer-label="<?=$vw('observer_marker')?>"
    data-initial-view="<?=($visualizerInitialView??null)==='earth'?'earth':'both'?>"
    data-mode-topocentric="<?=$vw('mode_topocentric')?>" data-mode-geocentric="<?=$vw('mode_geocentric')?>">
    <header><h1><?=$vw('title')?></h1></header>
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
            <output class="veda-observer-point" data-earth-observer-coordinates hidden></output>
            <div class="pane" id="globe" data-renderer="cesium"></div>
            <?php $earthText=$vw;$earthPreview=false;require __DIR__.'/earth-info.php';unset($earthText,$earthPreview); ?>
        </section>
        <section class="wide veda-result-tabs" data-veda-result-tabs <?=$hasAstrology?'data-astrology-layer':''?>>
            <div class="veda-result-tablist" data-result-tablist role="tablist" aria-label="<?=$vw('result_tabs')?>" hidden>
                <?php foreach($tabs as $tab=>$label): ?><button type="button" role="tab" id="veda-tab-<?=$tab?>" aria-controls="veda-result-<?=$tab?>" data-result-tab="<?=$tab?>" aria-selected="false" tabindex="-1"><?=$vw($label)?></button><?php endforeach; ?>
            </div>
            <?php if($hasAstrology): ?>
            <div data-result-panel="layers" id="veda-result-layers" role="tabpanel" aria-labelledby="veda-tab-layers">
                <div class="veda-astrology-controls">
                    <label><input type="checkbox" data-astrology-toggle checked> <?=$vw('astrology_layer')?></label>
                    <select data-astrology-zodiac aria-label="<?=$vw('astrology_layer')?>"><option value="lahiri"><?=$vw('zodiac_lahiri')?></option><option value="tropical"><?=$vw('zodiac_tropical')?></option></select>
                    <label><input type="checkbox" data-zodiac-toggle checked> <?=$vw('zodiac_ring')?></label>
                    <label><input type="checkbox" data-aspect-toggle <?=($visualizerInitialView??null)==='earth'?'':'checked'?>> <?=$vw('aspects')?></label>
                    <label><input type="checkbox" data-house-toggle checked> <?=$vw('house_layer')?></label>
                    <select data-house-system aria-label="<?=$vw('house_layer')?>"><option value="equal"><?=$vw('equal_houses')?></option><option value="whole-sign"><?=$vw('whole_sign_houses')?></option></select>
                </div>
                <p data-astrology-status role="status" hidden><?=$vw('astrology_unavailable')?></p>
                <p data-zodiac-status role="status" hidden><?=$vw('zodiac_ring_unavailable')?></p>
                <p data-house-status role="status" hidden><?=$vw('houses_unavailable')?></p>
            </div>
            <div data-result-panel="positions" id="veda-result-positions" role="tabpanel" aria-labelledby="veda-tab-positions"><ul data-astrology-positions></ul></div>
            <div data-result-panel="aspects" id="veda-result-aspects" role="tabpanel" aria-labelledby="veda-tab-aspects"><ul data-astrology-aspects></ul></div>
            <div data-result-panel="houses" id="veda-result-houses" role="tabpanel" aria-labelledby="veda-tab-houses"><ul data-house-positions></ul></div>
            <?php endif; ?>
            <div data-result-panel="chart" id="veda-result-chart" role="tabpanel" aria-labelledby="veda-tab-chart">
                <div data-sky-legend></div>
                <h2><?=$vw('altitude_chart')?></h2><div class="pane" id="chart" data-renderer="chart"></div>
            </div>
            <div data-result-panel="samples" id="veda-result-samples" role="tabpanel" aria-labelledby="veda-tab-samples">
                <div class="table-wrap"><table><thead><tr>
                    <th scope="col"><?=$vw('body')?></th><th scope="col"><?=$vw('altitude')?></th>
                    <th scope="col"><?=$vw('azimuth')?></th><th scope="col"><?=$vw('distance')?></th>
                </tr></thead><tbody data-sky-samples></tbody></table></div>
            </div>
            <?php if($terrainMarkup!==''): ?><div data-result-panel="terrain" id="veda-result-terrain" role="tabpanel" aria-labelledby="veda-tab-terrain"><?=$terrainMarkup?></div><?php endif; ?>
            <div data-result-panel="info" id="veda-result-info" role="tabpanel" aria-labelledby="veda-tab-info">
    <p data-sky-source></p><p><?=$vw('notice')?></p>
        <p data-sky-reference hidden data-equator="<?=isset($visualizerWorkspaceLabels['reference_equator'])?$vw('reference_equator'):'δ = 0°'?>"
            data-ecliptic="<?=isset($visualizerWorkspaceLabels['reference_ecliptic'])?$vw('reference_ecliptic'):'β = 0°'?>"
            data-zodiac="<?=$vw('reference_longitude')?>"></p>
        <p data-sky-surface hidden data-label="<?=isset($visualizerWorkspaceLabels['surface'])?$vw('surface'):'DEM'?>"
            data-unavailable="<?=$vw('surface_unavailable')?>" data-complete="<?=$vw('surface_complete')?>" data-partial="<?=$vw('surface_partial')?>"></p>
                <?php if($hasAstrology): ?><p><?=$vw('astrology_note')?></p><?php endif; ?>
            </div>
        </section>
    </div>
</div>
