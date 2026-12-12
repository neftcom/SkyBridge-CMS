<?php
// SPDX-License-Identifier: MIT
// Shared presentation of an already authorized observer model; no request
// handling or admin navigation. Both site and administration use it.
if(!defined('DR')||!is_array($result??null)){http_response_code(404);return;}
?>
<?php if($result['rendererUnavailable']): ?><p role="status"><?=$t('renderer_unavailable')?></p><?php endif; ?>
<?php if($result['model']!==null):
require_once dirname(__DIR__,4).'/system/core/visualizer/dataset.php';
$workspace=$result['model'];
$visualizerGroundAvailable=($workspace['observation']['terrain_surface']['faces']??0)>0;
$visualizerNativeMetricsAvailable=is_array($workspace['native_terrain_metrics']??null);
$visualizerSolarAvailable=is_array($workspace['native_terrain_solar']??null);
$visualizerDetailAvailable=is_array($workspace['terrain_detail']??null);
$visualizerEvidenceAvailable=is_array($workspace['terrain_evidence']??null);
$visualizerSectionSolarAvailable=is_array($workspace['section_solar_timeline']??null);
// A single native Earth-fixed scene. ENU remains numerical analysis data.
$visualizerInitialView='unified';
$visualizerWorkspaceLabels=['title'=>cms_mt('veda','title'),'notice'=>cms_mt('veda','direction_notice'),
    'earth'=>cms_mt('veda','earth'),'sky'=>cms_mt('veda','local'),'play'=>cms_mt('veda','play'),'pause'=>cms_mt('veda','pause'),
    'sample'=>cms_mt('veda','sample'),'body'=>cms_mt('veda','body'),
    'astrology_layer'=>cms_mt('veda','astrology_layer'),'astrology_note'=>cms_mt('veda','astrology_note'),
    'astrology_unavailable'=>cms_mt('veda','astrology_unavailable'),'zodiac_tropical'=>cms_mt('veda','zodiac_tropical'),
    'zodiac_lahiri'=>cms_mt('veda','zodiac_lahiri'),'zodiac_ring_unavailable'=>cms_mt('veda','zodiac_ring_unavailable'),'aspects'=>cms_mt('veda','aspects'),'azimuth'=>cms_mt('veda','sample_azimuth'),
    'distance'=>cms_mt('veda',($workspace['observation']['mode']??null)==='geocentric'?'sample_distance_geocentric_km':'sample_distance_topocentric_km'),
    'zodiac_ring'=>cms_mt('veda','zodiac_ring'),'house_layer'=>cms_mt('veda','house_layer'),'whole_sign_houses'=>cms_mt('veda','whole_sign_houses'),
    'equal_houses'=>cms_mt('veda','equal_houses'),'houses_unavailable'=>cms_mt('veda','houses_unavailable'),
    'reference_equator'=>cms_mt('veda','equator'),'reference_ecliptic'=>cms_mt('veda','ecliptic'),'reference_longitude'=>cms_mt('veda','longitude_grid'),
    'surface'=>cms_t('visualizer_terrain_mesh'),'surface_unavailable'=>cms_t('visualizer_terrain_map_unavailable'),
    'surface_complete'=>cms_t('visualizer_sky_terrain_complete'),'surface_partial'=>cms_t('visualizer_sky_terrain_partial'),
    'mode_topocentric'=>cms_t('visualizer_sky_topocentric'),'mode_geocentric'=>cms_t('visualizer_sky_geocentric'),
    'visualization_info'=>cms_mt('veda','visualization_info'),
    'local_hud'=>cms_mt('veda','local_hud'),'local_hud_help'=>cms_mt('veda','local_hud_help'),
    'cardinal_labels'=>cms_t('visualizer_sky_cardinals'),
    'earth_view_controls'=>cms_mt('veda','earth_view_controls'),'earth_view_overview'=>cms_mt('veda','earth_view_overview'),
    'earth_view_region'=>cms_mt('veda','earth_view_region'),'earth_view_local'=>cms_mt('veda','earth_view_local'),
    'earth_view_help'=>cms_mt('veda','earth_view_help'),'earth_basemap_missing'=>cms_mt('veda','earth_basemap_missing'),
    'earth_places'=>cms_mt('veda','earth_places'),'observer_marker'=>cms_mt('veda','observer_marker'),
    'result_tabs'=>cms_mt('veda','result_tabs'),'result_positions'=>cms_mt('veda','result_positions'),
    'observation_parameters'=>cms_mt('veda','observation_parameters'),
    'result_chart'=>cms_mt('veda','result_chart'),'result_samples'=>cms_mt('veda','result_samples'),
    'ground_contours'=>cms_mt('veda','ground_contours'),'ground_zoom'=>cms_mt('veda','ground_zoom'),'ground_pan'=>cms_mt('veda','ground_pan'),
    'gradient_map_title'=>cms_mt('veda','gradient_map_title'),'gradient_map_notice'=>cms_mt('veda','gradient_map_notice'),
    'gradient_cell'=>cms_mt('veda','gradient_cell'),'gradient_arrows'=>cms_mt('veda','gradient_arrows'),
    'native_metrics'=>cms_mt('veda','native_metrics'),'native_metrics_notice'=>cms_mt('veda','native_metrics_notice'),
    'native_slope'=>cms_mt('veda','native_slope'),'native_aspect'=>cms_mt('veda','native_aspect'),
    'native_metric_limit'=>cms_t('visualizer_terrain_region_metric_limit'),'native_metric_flat'=>cms_t('visualizer_terrain_region_metric_flat'),
    'native_metric_unknown'=>cms_t('visualizer_terrain_region_metric_unknown'),'native_latitude'=>cms_t('visualizer_sky_latitude'),
    'native_longitude'=>cms_t('visualizer_sky_longitude'),'native_height'=>cms_t('visualizer_terrain_height'),
    'native_state'=>cms_t('visualizer_terrain_state'),
    'view_ground'=>cms_mt('veda','view_ground'),'ground_notice'=>cms_mt('veda','ground_notice'),'ground_face'=>cms_mt('veda','ground_face'),
    'view_sphere'=>cms_mt('veda','view_sphere'),'view_horizontal'=>cms_mt('veda','view_horizontal'),
    'view_meridian'=>cms_mt('veda','view_meridian'),'view_vertical'=>cms_mt('veda','view_vertical'),
    'plane_components'=>cms_mt('veda','plane_components'),'plane_notice'=>cms_mt('veda','plane_notice'),
    'view_custom_plane'=>cms_mt('veda','view_custom_plane'),'plane_azimuth'=>cms_mt('veda','plane_azimuth'),
    'custom_plane_notice'=>cms_mt('veda','custom_plane_notice'),'plane_rays'=>cms_mt('veda','plane_rays'),
    'section_title'=>cms_mt('veda','section_title'),
    'section_overlay'=>cms_mt('veda','section_overlay'),'section_overlay_notice'=>cms_mt('veda','section_overlay_notice'),
    'section_overlay_unavailable'=>cms_mt('veda','section_overlay_unavailable'),'section_profile'=>cms_mt('veda','section_profile'),
    'section_directions'=>cms_mt('veda','section_directions'),
    'section_solar_dynamic'=>cms_mt('veda','section_solar_dynamic'),'section_solar_dynamic_limit'=>cms_mt('veda','section_solar_dynamic_limit'),
    'section_solar_dynamic_notice'=>cms_mt('veda','section_solar_dynamic_notice'),'section_solar_dynamic_stale'=>cms_mt('veda','observation_stale'),
    'section_solar_unavailable'=>cms_mt('veda','section_solar_unavailable'),'section_solar_boundary'=>cms_mt('veda','section_solar_boundary'),
    'section_solar_distance'=>cms_t('visualizer_terrain_distance'),'section_solar_horizon'=>cms_mt('veda','section_solar_horizon'),
    'section_solar_peak'=>cms_t('visualizer_terrain_solar_peak'),
    'scene_global'=>cms_mt('veda','scene_global'),'scene_planet'=>cms_mt('veda','scene_planet'),
    'scene_places_unavailable'=>cms_mt('veda','scene_places_unavailable'),
    'scene_view'=>cms_mt('veda','scene_view'),'scene_both'=>cms_mt('veda','scene_both'),'scene_layers'=>cms_mt('veda','scene_layers'),
    'scene_bodies'=>cms_mt('veda','scene_bodies'),'scene_tracks'=>cms_mt('veda','scene_tracks'),'scene_horizon'=>cms_mt('veda','scene_horizon'),
    'scene_terrain'=>cms_mt('veda','scene_terrain'),'scene_layer_help'=>cms_mt('veda','scene_layer_help'),
    'terrain_evidence'=>cms_t('ai_selected_evidence'),'terrain_evidence_help'=>cms_mt('veda','terrain_evidence_help'),
    'terrain_evidence_rows'=>cms_mt('veda','terrain_evidence_rows'),'terrain_evidence_unavailable'=>cms_mt('veda','terrain_evidence_unavailable'),
    'terrain_evidence_preview'=>cms_t('visualizer_preview'),'terrain_evidence_add'=>cms_mt('veda','terrain_evidence_add'),
    'terrain_detail'=>cms_t('visualizer_terrain_region_detail'),'terrain_detail_native'=>cms_mt('veda','terrain_detail_native'),
    'terrain_detail_overview'=>cms_mt('veda','terrain_detail_overview'),'terrain_detail_refine'=>cms_mt('veda','terrain_detail_refine'),
    'terrain_detail_help'=>cms_mt('veda','terrain_detail_help'),'terrain_detail_budget'=>cms_mt('veda','terrain_detail_budget'),
    'terrain_detail_stale'=>cms_mt('veda','observation_stale'),'terrain_detail_unavailable'=>cms_t('visualizer_terrain_map_unavailable'),
    'terrain_detail_cells'=>cms_t('visualizer_terrain_region_cells'),'terrain_detail_busy'=>cms_mt('veda','observation_calculating'),
    'terrain_map_fit'=>cms_mt('veda','terrain_map_fit'),'terrain_map_cells'=>cms_mt('veda','terrain_map_cells'),
    'solar_display'=>cms_mt('veda','solar_display'),
    'solar_surface_layer'=>cms_mt('veda','solar_surface_layer'),'solar_surface_notice'=>cms_mt('veda','solar_surface_notice'),
    'solar_analysis'=>cms_mt('veda','solar_analysis'),'solar_analysis_limit'=>cms_mt('veda','solar_analysis_limit'),
    'solar_incidence_angle'=>cms_mt('veda','solar_incidence_angle'),'solar_clearance'=>cms_mt('veda','section_solar_clearance'),
    'solar_shadow_map'=>cms_t('visualizer_terrain_solar_shadow_map'),
    'solar_duration_map'=>cms_t('visualizer_terrain_solar_duration_map'),
    'solar_shadow_help'=>cms_t('visualizer_terrain_solar_shadow_help'),
    'solar_duration_help'=>cms_t('visualizer_terrain_solar_duration_help'),
    'solar_bins'=>cms_mt('veda','solar_analysis_bins'),'solar_windows'=>cms_t('visualizer_terrain_region_windows'),
    'solar_cache_reuse'=>cms_mt('veda','solar_cache_reuse'),'solar_cache_computed'=>cms_mt('veda','solar_cache_computed'),
    'solar_clear'=>cms_t('visualizer_terrain_solar_clear'),'solar_obstructed'=>cms_t('visualizer_terrain_solar_obstructed'),
    'solar_back_facing'=>cms_t('visualizer_terrain_solar_back_facing'),'solar_contact'=>cms_t('visualizer_terrain_solar_contact'),
    'solar_lit_fraction'=>cms_t('visualizer_terrain_solar_lit_fraction'),
    'solar_distances'=>cms_t('visualizer_terrain_solar_distances'),
    'solar_altitude'=>cms_t('visualizer_terrain_solar_altitude'),
    'solar_incidence_map'=>cms_t('visualizer_terrain_solar_incidence_map'),
    'solar_factor'=>cms_t('visualizer_terrain_solar_factor'),
    'solar_samples'=>cms_t('visualizer_sky_terrain_samples'),
    'solar_lit'=>cms_t('visualizer_terrain_solar_lit_seconds'),
    'solar_dark'=>cms_t('visualizer_terrain_solar_dark_seconds'),
    'solar_unknown'=>cms_t('visualizer_terrain_solar_unknown_seconds'),
    'camera_overview'=>cms_mt('veda','camera_overview'),'camera_position'=>cms_mt('veda','camera_position'),
    'camera_zoom'=>cms_mt('veda','camera_zoom'),'time_date'=>cms_mt('veda','time_date'),'time_today'=>cms_mt('veda','time_today'),
    'reset'=>cms_t('visualizer_reset'),'previous'=>cms_t('previous'),'next'=>cms_t('next'),
    'altitude_chart'=>cms_t('visualizer_sky_altitude'),'altitude'=>cms_t('visualizer_sky_altitude')];
if(isset($visualizerAstrologyAllowed)&&!$visualizerAstrologyAllowed)unset($visualizerWorkspaceLabels['astrology_layer']);
?>
<?php if(!isset($visualizerObserverSettings)): ?>
<link rel="stylesheet" href="/templates/admin/modules/veda/workspace.css?build=<?=defined('BUILD_ID')?(int)BUILD_ID:0?>">
<link rel="stylesheet" href="/templates/admin/modules/veda/viewport-controls.css?build=<?=defined('BUILD_ID')?(int)BUILD_ID:0?>">
<?php endif; ?>
<link rel="stylesheet" href="/templates/admin/modules/veda/local-hud.css?build=<?=defined('BUILD_ID')?(int)BUILD_ID:0?>">
<link rel="stylesheet" href="/vendor/spatial-renderers/assets/cesiumjs/Build/Cesium/Widgets/widgets.css">
<p data-visualizer-status role="status" data-orbit="<?=$t('orbit_sphere')?>" data-failure="<?=$t('renderer_unavailable')?>"><?=$t('loading')?></p>
<?php require __DIR__.'/workspace.php'; ?>
<template data-visualizer-model><?=cms_visualizer_template_json($workspace)?></template>
<script type="module" src="/templates/admin/modules/veda/owner.js?build=<?=defined('BUILD_ID')?(int)BUILD_ID:0?>"></script>
<?php endif; ?>
