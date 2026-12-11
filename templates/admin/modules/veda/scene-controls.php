<?php
// SPDX-License-Identifier: MIT
// Shared presentation controls; no form submission or calculation input.
if(!is_callable($vw??null))throw new InvalidArgumentException('visualizer_scene_labels');
require_once dirname(__DIR__,2).'/components/icons.php';
?>
<section class="wide veda-scene-controls" data-spatial-controls hidden>
    <details class="veda-view-options" data-display-menu>
    <summary class="veda-navigation-icon" aria-label="<?=$vw('scene_layers')?>" title="<?=$vw('scene_layers')?>"><?=cms_admin_icon('layers')?></summary>
    <fieldset class="veda-scene-layers veda-popup-panel" data-layer-toolbar>
        <legend class="veda-visually-hidden"><?=$vw('scene_layers')?></legend>
        <?php if(($visualizerInitialView??null)!=='unified'): ?>
        <label><input type="checkbox" data-spatial-panel-toggle="earth" checked> <?=$vw('scene_global')?></label>
        <label><input type="checkbox" data-spatial-panel-toggle="local" checked> <?=$vw('sky')?></label>
        <?php endif; ?>
        <label><input type="checkbox" data-earth-globe checked> <?=$vw('scene_planet')?></label>
        <?php if(($visualizerInitialView??null)==='unified'): ?>
        <label><input type="checkbox" data-sky-grid checked> <?=$vw('view_sphere')?></label>
        <?php if(!empty($hasLocalHud)): ?><label><input type="checkbox" data-local-hud-toggle checked> <?=$vw('local_hud')?></label><?php endif; ?>
        <?php endif; ?>
        <label><input type="checkbox" data-earth-places disabled> <?=$vw('earth_places')?></label>
        <?php if(isset($visualizerWorkspaceLabels['solar_display'])): ?>
        <label><input type="checkbox" data-solar-display> <?=$vw('solar_display')?></label>
        <?php endif; ?>
        <?php if(!empty($hasAstrology)): ?>
        <label><input type="checkbox" data-astrology-toggle checked> <?=$vw('astrology_layer')?></label>
        <?php endif; ?>
        <?php foreach(['bodies'=>'scene_bodies','tracks'=>'scene_tracks','horizon'=>'scene_horizon','equator'=>'reference_equator','ecliptic'=>'reference_ecliptic','terrain'=>'scene_terrain'] as $layer=>$label): ?>
        <label><input type="checkbox" data-spatial-layer="<?=$layer?>" checked> <?=$vw($label)?></label>
        <?php endforeach; ?>
        <?php if(!empty($hasSolar)): ?>
        <label title="<?=$vw('solar_surface_notice')?>"><input type="checkbox" data-solar-surface disabled> <?=$vw('solar_surface_layer')?></label>
        <?php endif; ?>
        <?php if(!empty($hasGround)): ?>
        <label hidden><input type="checkbox" data-terrain-contours checked disabled> <?=$vw('ground_contours')?></label>
        <?php endif; ?>
        <?php if(!empty($hasNativeMetrics)): ?>
        <label hidden><input type="checkbox" data-native-gradient-arrows checked disabled> <?=$vw('gradient_arrows')?></label>
        <?php endif; ?>
        <label hidden><input type="checkbox" data-plane-rays> <?=$vw('plane_rays')?></label>
        <?php if(!empty($hasSectionSolar)): ?>
        <label hidden><input type="checkbox" data-section-shadow-toggle checked disabled> <?=$vw('section_solar_dynamic')?></label>
        <?php endif; ?>
        <?php if(!empty($hasSectionOverlay)): ?>
        <label hidden><input type="checkbox" data-section-ray-toggle checked> <?=$vw('plane_rays')?></label>
        <?php endif; ?>
        <?php if(!empty($hasAstrology)): ?>
        <label><input type="checkbox" data-zodiac-toggle checked> <?=$vw('zodiac_ring')?></label>
        <label><input type="checkbox" data-aspect-toggle checked> <?=$vw('aspects')?></label>
        <label><input type="checkbox" data-house-toggle checked> <?=$vw('house_layer')?></label>
        <?php endif; ?>
    </fieldset>
    <p role="status" data-earth-places-missing hidden><?=$vw('scene_places_unavailable')?></p>
    </details>
    <?php if(($visualizerInitialView??null)!=='unified'): ?>
    <details class="veda-view-options" data-map-menu>
        <summary class="veda-navigation-icon" aria-label="<?=$vw('earth_view_controls')?>" title="<?=$vw('earth_view_controls')?>"><?=cms_admin_icon('map')?></summary>
        <?php $earthText=$vw;$earthSharedLayers=true;require __DIR__.'/earth-controls.php';unset($earthText,$earthSharedLayers); ?>
    </details>
    <?php endif; ?>
</section>
