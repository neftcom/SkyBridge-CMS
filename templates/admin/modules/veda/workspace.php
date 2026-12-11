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
require_once dirname(__DIR__,2).'/components/icons.php';
$siteSky=($siteSkyFallback??'')!=='';
$hasAstrology=isset($visualizerWorkspaceLabels['astrology_layer']);
if($hasAstrology)require_once dirname(__DIR__,4).'/system/core/locale.php';
$unifiedScene=($visualizerInitialView??null)==='unified';
$hasLocalHud=$unifiedScene&&isset($visualizerWorkspaceLabels['local_hud'],$visualizerWorkspaceLabels['local_hud_help'],$visualizerWorkspaceLabels['cardinal_labels']);
$terrainMarkup=is_string($visualizerTerrainMarkup??null)?$visualizerTerrainMarkup:'';
$sectionMarkup=is_string($visualizerSectionMarkup??null)?$visualizerSectionMarkup:'';
$sectionBearing=$visualizerSectionBearing??null;$sectionDigest=$visualizerSectionDigest??null;
$hasSectionOverlay=$sectionMarkup!==''&&is_int($sectionBearing)&&$sectionBearing>=0&&$sectionBearing<180&&
    $sectionBearing%5===0&&is_string($sectionDigest)&&preg_match('/^[a-f0-9]{64}$/D',$sectionDigest);
$hasGround=!empty($visualizerGroundAvailable);
$hasNativeMetrics=$hasGround&&!empty($visualizerNativeMetricsAvailable);
$hasSolar=$hasNativeMetrics&&!empty($visualizerSolarAvailable);
$hasSectionSolar=$hasSectionOverlay&&!empty($visualizerSectionSolarAvailable);
$views=['sphere'=>'view_sphere','horizontal'=>'view_horizontal','meridian'=>'view_meridian','vertical'=>'view_vertical','custom'=>'view_custom_plane']
    +($hasGround?['ground'=>'view_ground']:[]) +($hasNativeMetrics?['gradients'=>'gradient_map_title']:[])+($hasSolar?['solar'=>'solar_analysis']:[])+($sectionMarkup!==''?['terrain'=>'section_title']:[]);
$viewIcons=['sphere'=>'web','horizontal'=>'plane-horizontal','meridian'=>'plane-meridian','vertical'=>'plane-vertical',
    'custom'=>'plane-oblique','ground'=>'map','gradients'=>'gradient','solar'=>'sun','terrain'=>'profile'];
$tabs=['plane'=>'plane_components']+($hasAstrology?['layers'=>'observation_parameters','positions'=>'result_positions','aspects'=>'aspects','houses'=>'house_layer']:[])
    +['chart'=>'result_chart','samples'=>'result_samples']+($hasGround?['ground'=>'ground_face']:[])
    +($hasNativeMetrics?['native-metrics'=>'native_metrics']:[])+($hasSolar?['solar-cells'=>'gradient_cell']:[])
    +($terrainMarkup!==''?['terrain'=>'scene_terrain']:[])+($hasSectionOverlay?['section-rays'=>'section_directions']:[])+($hasSectionSolar?['section-shadow'=>'section_solar_dynamic']:[])+['info'=>'visualization_info'];
$planeViews='horizontal meridian vertical custom';
$resultViews=['layers'=>'sphere','positions'=>'sphere','aspects'=>'sphere '.$planeViews,'houses'=>'sphere',
    'plane'=>$planeViews,'chart'=>'sphere '.$planeViews,
    'samples'=>'sphere '.$planeViews,'terrain'=>($sectionMarkup!==''?'terrain':'sphere').($hasGround?' ground':''),'ground'=>'ground','native-metrics'=>'ground gradients','solar-cells'=>'solar sphere ground','section-rays'=>'terrain','section-shadow'=>'terrain','info'=>implode(' ',array_keys($views))];
?>
<div class="cms-observation-workspace" data-workspace-build="<?=defined('BUILD_ID')?(int)BUILD_ID:0?>" data-visualizer-workspace <?=$siteSky?'data-site-sky':''?>
    <?php if($hasAstrology): ?>data-zodiac-labels="<?=cms_h(json_encode(array_map(static fn($n)=>cms_t('zodiac_sign_'.$n),range(1,12)),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))?>"<?php endif; ?> <?=$hasAstrology?'data-astrology-layer':''?>
    data-observer-label="<?=$vw('observer_marker')?>"
    data-initial-view="<?=$unifiedScene?'unified':'both'?>"
    data-mode-topocentric="<?=$vw('mode_topocentric')?>" data-mode-geocentric="<?=$vw('mode_geocentric')?>">
    <?php if(!isset($visualizerObserverSettings)): ?><header><h1><?=$vw('title')?></h1></header><?php endif; ?>
    <div class="workspace">
        <section class="wide veda-shared-time">
            <?php if(!empty($visualizerSiteCalendar)): ?>
            <div class="veda-calendar">
                <label><?=$vw('time_date')?> <input type="date" data-sky-date min="1600-01-01" max="2400-12-31"></label>
                <button type="button" data-sky-today><?=$vw('time_today')?></button>
            </div>
            <?php endif; ?>
            <div class="time">
                <button type="button" class="veda-navigation-icon" data-sky-step="-1" aria-label="<?=$vw('previous')?>" title="<?=$vw('previous')?>"><?=cms_admin_icon('step-back')?></button>
                <label for="time-cursor">UTC</label><input id="time-cursor" type="range" min="0" max="0" value="0" step="1" data-sky-time>
                <button type="button" class="veda-navigation-icon" data-sky-step="1" aria-label="<?=$vw('next')?>" title="<?=$vw('next')?>"><?=cms_admin_icon('step-forward')?></button>
                <button type="button" class="veda-navigation-icon" data-sky-play data-play-label="<?=$vw('play')?>" data-pause-label="<?=$vw('pause')?>" aria-label="<?=$vw('play')?>" title="<?=$vw('play')?>" aria-pressed="false"><span data-play-icon><?=cms_admin_icon('play')?></span><span data-pause-icon><?=cms_admin_icon('pause')?></span></button>
                <output data-sky-clock aria-live="polite"></output>
            </div>
        </section>
        <div class="wide veda-view-frame">
        <nav class="veda-view-tablist" data-view-tabs role="tablist" aria-orientation="vertical" aria-label="<?=$vw('scene_view')?>" hidden>
            <?php foreach($views as $key=>$label): ?><button type="button" id="veda-view-<?=$key?>" role="tab" class="veda-navigation-icon" title="<?=$vw($label)?>" aria-label="<?=$vw($label)?>" data-view-tab="<?=$key?>" aria-controls="veda-view-panel-<?=in_array($key,['sphere','terrain','ground','gradients','solar'],true)?$key:'plane'?>" aria-selected="false" tabindex="-1"><?=cms_admin_icon($viewIcons[$key])?></button><?php endforeach; ?>
        </nav>
        <div class="veda-view-body">
        <div class="veda-scene-tools" data-scene-tools>
            <?php require __DIR__.'/scene-controls.php';echo $visualizerMethodMenu??'', $visualizerObserverSettings??''; ?>
        </div>
        <section class="wide veda-main-view" data-view-panel="sphere" id="veda-view-panel-sphere" role="tabpanel" aria-labelledby="veda-view-sphere">
        <div class="veda-sphere-layout" data-spatial-layout="<?=$unifiedScene?'unified':'both'?>">
        <section class="wide" data-spatial-panel="earth">
            <?php if($unifiedScene): ?><div class="panel-head"></div><?php else: ?>
            <div class="panel-head"><h2><?=$vw('earth')?></h2><button type="button" data-camera-reset="cesium"><?=$vw('reset')?></button></div>
            <?php endif; ?>
            <output class="veda-observer-point" data-earth-observer-coordinates hidden></output>
            <?php if($unifiedScene): ?><div class="veda-camera-field"><?php endif; ?>
            <?php if($siteSky)echo $siteSkyFallback; ?>
            <div class="pane" id="globe" data-renderer="cesium"></div>
            <?php if($unifiedScene): ?>
                <?php if($hasLocalHud): ?>
                <div class="veda-local-hud" data-local-hud hidden
                    data-cardinals="<?=$vw('cardinal_labels')?>" data-azimuth="<?=$vw('azimuth')?>" data-altitude="<?=$vw('altitude')?>"
                    data-tropical="<?=$vw('zodiac_tropical')?>" data-lahiri="<?=$vw('zodiac_lahiri')?>">
                    <svg viewBox="-20 -20 640 640" role="group" aria-label="<?=$vw('local_hud')?>"></svg>
                </div>
                <?php endif; ?>
                <?php echo $visualizerPositionButton??'';$cameraText=$vw;require __DIR__.'/camera-overlay.php'; ?>
                <?php $earthText=$vw;$earthPreview=false;require __DIR__.'/earth-info.php';unset($earthText,$earthPreview); ?>
            </div><?php endif; ?>
            <?php if($hasLocalHud): ?>
            <output class="veda-hud-selection" data-local-hud-vertical hidden></output>
            <output class="veda-hud-selection" data-local-hud-selection hidden aria-live="polite"></output>
            <?php endif; ?>
            <?php if(!$unifiedScene): $earthText=$vw;$earthPreview=false;require __DIR__.'/earth-info.php';unset($earthText,$earthPreview);endif; ?>
        </section>
        <?php if(!$unifiedScene): ?>
        <section class="wide local-observation" data-spatial-panel="local">
            <div class="panel-head"><h2><?=$vw('sky')?></h2><button type="button" data-camera-reset="three"><?=$vw('reset')?></button></div>
            <div class="pane" id="local" data-renderer="three"></div>
        </section>
        <?php endif; ?>
        </div></section>
        <section class="wide veda-main-view" data-view-panel="plane" id="veda-view-panel-plane" role="tabpanel" aria-labelledby="veda-view-horizontal" hidden>
            <h2 data-plane-title></h2>
            <div class="veda-custom-plane-settings" data-custom-plane-settings hidden>
                <label><?=$vw('plane_azimuth')?> <input type="range" min="0" max="359" step="1" value="45" data-plane-azimuth></label>
                <input type="number" min="0" max="359" step="1" value="45" inputmode="numeric" data-plane-azimuth-exact aria-label="<?=$vw('plane_azimuth')?>">
                <output data-plane-azimuth-value></output>
                <div class="veda-plane-presets" role="group" aria-label="<?=$vw('plane_azimuth')?>">
                    <?php foreach([0,90,180,270] as $bearing): ?><button type="button" data-plane-preset="<?=$bearing?>" aria-label="<?=$vw('plane_azimuth')?> <?=$bearing?>°"><?=$bearing?>°</button><?php endforeach; ?>
                    <?php if($hasSectionOverlay): ?><button type="button" data-plane-section-bearing="<?=$sectionBearing?>"><?=$vw('section_title')?> · <?=$sectionBearing?>°</button><?php endif; ?>
                </div>
                <small><?=$vw('custom_plane_notice')?></small>
            </div>
            <div class="veda-diagram-scroll" data-diagram-scroll><svg class="veda-analysis-plane" data-plane-svg viewBox="0 0 520 520" role="group"></svg></div>
            <p class="veda-plane-caption"><?=$vw('plane_notice')?></p>
        </section>
        <?php if($hasGround)require __DIR__.'/terrain-plan.php'; ?>
        <?php if($hasNativeMetrics)require __DIR__.'/terrain-gradient-map.php'; ?>
        <?php if($hasSolar)require __DIR__.'/terrain-solar.php'; ?>
        <?php if($sectionMarkup!==''): ?><section class="wide veda-main-view" data-view-panel="terrain" id="veda-view-panel-terrain" role="tabpanel" aria-labelledby="veda-view-terrain" hidden>
            <?php if($hasSectionOverlay): ?>
            <div data-section-overlay data-section-bearing="<?=$sectionBearing?>" data-section-digest="<?=$sectionDigest?>" hidden>
                <h2><?=$vw('section_overlay')?></h2>
                <div class="veda-diagram-scroll" data-diagram-scroll><svg class="veda-analysis-plane" data-section-overlay-svg viewBox="0 0 640 440" role="group" aria-label="<?=$vw('section_overlay')?>"></svg></div>
                <p class="veda-plane-caption"><?=$vw('section_overlay_notice')?></p>
                <?php if($hasSectionSolar)require __DIR__.'/section-solar-timeline-legend.php'; ?>
            </div>
            <p data-section-overlay-missing hidden role="status"><?=$vw('section_overlay_unavailable')?></p>
            <?php endif; ?>
            <details open data-section-profile><summary><?=$vw('section_profile')?></summary><?=$sectionMarkup?></details>
        </section><?php endif; ?>
        <?php if($unifiedScene): ?>
        <div class="veda-diagram-dock" data-diagram-controls hidden>
            <input type="range" min="0" max="5" step="1" value="0" data-diagram-zoom aria-label="<?=$vw('camera_zoom')?>" title="<?=$vw('camera_zoom')?>">
        </div>
        <?php endif; ?>
        </div></div>
        <section class="wide veda-result-tabs" data-veda-result-tabs>
            <div class="veda-result-tablist" data-result-tablist role="tablist" aria-label="<?=$vw('result_tabs')?>" hidden>
                <?php foreach($tabs as $tab=>$label): ?><button type="button" role="tab" id="veda-tab-<?=$tab?>" aria-controls="veda-result-<?=$tab?>" data-result-tab="<?=$tab?>" data-result-views="<?=$resultViews[$tab]?>" aria-selected="false" tabindex="-1"><?=$vw($label)?></button><?php endforeach; ?>
            </div>
            <?php if($hasAstrology): ?>
            <div data-result-panel="layers" id="veda-result-layers" role="tabpanel" aria-labelledby="veda-tab-layers">
                <div class="veda-astrology-controls">
                    <select data-astrology-zodiac aria-label="<?=$vw('astrology_layer')?>"><option value="lahiri"><?=$vw('zodiac_lahiri')?></option><option value="tropical"><?=$vw('zodiac_tropical')?></option></select>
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
            <div data-result-panel="plane" id="veda-result-plane" role="tabpanel" aria-labelledby="veda-tab-plane">
                <p><?=$vw('plane_notice')?></p>
                <div class="table-wrap"><table><thead><tr>
                    <th scope="col"><?=$vw('body')?></th><th scope="col" data-plane-x></th><th scope="col" data-plane-y></th><th scope="col" data-plane-normal></th>
                </tr></thead><tbody data-plane-data></tbody></table></div>
            </div>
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
            <?php if($hasGround): ?><div data-result-panel="ground" id="veda-result-ground" role="tabpanel" aria-labelledby="veda-tab-ground">
                <label><?=$vw('ground_face')?> <select data-terrain-plan-face disabled><option value="">—</option></select></label>
                <div class="table-wrap"><table><thead><tr><th scope="col">#</th><th scope="col">E (m)</th><th scope="col">N (m)</th><th scope="col">U (m)</th></tr></thead><tbody data-terrain-plan-vertices></tbody></table></div>
            </div><?php endif; ?>
            <?php if($hasNativeMetrics)require __DIR__.'/terrain-metrics.php'; ?>
            <?php if($hasSolar)require __DIR__.'/terrain-solar-results.php'; ?>
            <?php if($hasSectionOverlay): ?><div data-result-panel="section-rays" id="veda-result-section-rays" role="tabpanel" aria-labelledby="veda-tab-section-rays">
                <p><?=$vw('section_overlay_notice')?></p>
                <div class="table-wrap"><table><thead><tr><th scope="col"><?=$vw('body')?></th>
                    <th scope="col">A</th><th scope="col">U</th><th scope="col">R</th></tr></thead><tbody data-section-rays-data></tbody></table></div>
            </div><?php endif; ?>
            <?php if($hasSectionSolar)require __DIR__.'/section-solar-timeline-results.php'; ?>
            <div data-result-panel="info" id="veda-result-info" role="tabpanel" aria-labelledby="veda-tab-info">
    <p data-sky-source></p><p><?=$vw('notice')?></p>
        <p data-sky-reference hidden data-equator="<?=isset($visualizerWorkspaceLabels['reference_equator'])?$vw('reference_equator'):'δ = 0°'?>"
            data-ecliptic="<?=isset($visualizerWorkspaceLabels['reference_ecliptic'])?$vw('reference_ecliptic'):'β = 0°'?>"
            data-zodiac="<?=$vw('reference_longitude')?>"></p>
        <p data-sky-surface hidden data-label="<?=isset($visualizerWorkspaceLabels['surface'])?$vw('surface'):'DEM'?>"
            data-unavailable="<?=$vw('surface_unavailable')?>" data-complete="<?=$vw('surface_complete')?>" data-partial="<?=$vw('surface_partial')?>"></p>
                <p><?=$vw('earth_view_help')?></p>
                <?php if($hasLocalHud): ?><p><?=$vw('local_hud_help')?></p><?php endif; ?>
                <code data-earth-basemap-diagnostic hidden></code>
                <p><?=$vw('scene_layer_help')?></p>
                <?php if($hasAstrology): ?><p><?=$vw('astrology_note')?></p><?php endif; ?>
            </div>
        </section>
        <?php if(!empty($visualizerDetailAvailable)&&$hasGround)require __DIR__.'/terrain-detail.php'; ?>
        <?php if(!empty($visualizerEvidenceAvailable))require __DIR__.'/terrain-evidence.php'; ?>
        <?php if($hasSolar)require __DIR__.'/terrain-solar-surface.php'; ?>
    </div>
</div>
