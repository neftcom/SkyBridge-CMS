<?php
// SPDX-License-Identifier: MIT
// Included in the existing owner CSRF POST form.
?>
<fieldset>
<legend><?=$rt('visualizer_terrain_region_viewport')?></legend>
<p><?=$rt('visualizer_terrain_region_viewport_help')?></p>
<input type="hidden" name="region_viewport" value="<?=$rh($regionFields['region_viewport'])?>">
<div class="cms-region-ground-navigator" data-region-ground-navigator hidden>
<svg viewBox="0 0 100 100" preserveAspectRatio="none" width="300" height="140" role="img"
    aria-label="<?=$rt('visualizer_terrain_region_viewport')?>">
<rect x="0.5" y="0.5" width="99" height="99" fill="none" stroke="currentColor"/>
<rect data-region-ground-box fill="currentColor" fill-opacity="0.18" stroke="currentColor" vector-effect="non-scaling-stroke"/>
</svg>
<output data-region-ground-size aria-live="polite"></output>
</div>
<link rel="stylesheet" href="/templates/admin/assets/core/visualizer.css">
<script type="module" src="/templates/admin/assets/core/terrain-region-selection.js"></script>
<div class="cms-visualizer-toolbar">
<?php foreach(['zoom-in'=>['+','visualizer_zoom_in'],'zoom-out'=>['−','visualizer_zoom_out'],
    'left'=>['←','visualizer_left'],'right'=>['→','visualizer_right'],'up'=>['↑','visualizer_up'],
    'down'=>['↓','visualizer_down'],'reset'=>['↺','visualizer_reset']] as $action=>[$symbol,$key]): ?>
<button name="region_navigation" value="<?=$rh($action)?>" aria-label="<?=$rt($key)?>" title="<?=$rt($key)?>"><?=$rh($symbol)?></button>
<?php endforeach; ?>
</div>
</fieldset>
<details <?=$regionFields['region_profile_mode']!==''?'open':''?>>
<summary><?=$rt('visualizer_terrain_route')?> / <?=$rt('visualizer_terrain_cross')?></summary>
<label><?=$rt('visualizer_demo_kind')?> <select name="region_profile_mode">
<option value="" <?=$regionFields['region_profile_mode']===''?'selected':''?>>—</option>
<?php foreach(['route'=>'visualizer_terrain_route','cross'=>'visualizer_terrain_cross'] as $mode=>$label): ?>
<option value="<?=$rh($mode)?>" <?=$regionFields['region_profile_mode']===$mode?'selected':''?>><?=$rt($label)?></option>
<?php endforeach; ?>
</select></label>
<label><?=$rt('visualizer_terrain_waypoints')?><textarea name="terrain_waypoints" rows="5" maxlength="4096" placeholder="0,0&#10;0,0.01"><?=$rh($regionFields['terrain_waypoints'])?></textarea></label>
<div class="settings-grid">
<?php foreach(['step'=>['visualizer_terrain_step','1','500000','any'],'half_width'=>['visualizer_terrain_half_width','1','50000','any'],
    'side'=>['visualizer_terrain_side','1','128','1'],'section'=>['visualizer_terrain_section','1','32','1']] as $key=>[$label,$min,$max,$step]): ?>
<label><?=$rt($label)?> <input type="number" step="<?=$rh($step)?>" min="<?=$rh($min)?>" max="<?=$rh($max)?>"
 name="terrain_<?=$rh($key)?>" value="<?=$rh($regionFields['terrain_'.$key])?>"></label>
<?php endforeach; ?>
</div>
</details>

<label><?=$rt('visualizer_terrain_region_metric_map')?>
<select name="region_surface_metric">
<option value="" <?=$regionFields['region_surface_metric']===''?'selected':''?>>—</option>
<?php foreach(['slope'=>'visualizer_terrain_region_slope_map','aspect'=>'visualizer_terrain_region_aspect_map',
    'solar-incidence'=>'visualizer_terrain_solar_incidence_map','solar-shadow'=>'visualizer_terrain_solar_shadow_map',
    'solar-duration'=>'visualizer_terrain_solar_duration_map'] as $metric=>$label): ?>
<option value="<?=$rh($metric)?>" <?=$regionFields['region_surface_metric']===$metric?'selected':''?>><?=$rt($label)?></option>
<?php endforeach; ?>
</select></label>
<p><?=$rt('visualizer_terrain_region_metric_limit')?></p>
<details <?=cms_visualizer_region_metric_solar($regionFields['region_surface_metric'])?'open':''?>>
<summary><?=$rt('visualizer_terrain_solar_inputs')?></summary>
<label><?=$rt('visualizer_terrain_solar_start_or_instant')?> <input type="text" name="region_solar_utc" maxlength="20"
    value="<?=$rh($regionFields['region_solar_utc'])?>" placeholder="2026-06-21T12:00:00Z" autocomplete="off"></label>
<label><?=$rt('visualizer_terrain_solar_end')?> <input type="text" name="region_solar_end" maxlength="20"
    value="<?=$rh($regionFields['region_solar_end'])?>" placeholder="2026-06-22T00:00:00Z" autocomplete="off"></label>
<label><?=$rt('visualizer_terrain_solar_step')?> <input type="number" name="region_solar_step" min="60" max="3600" step="1"
    value="<?=$rh($regionFields['region_solar_step'])?>"></label>
<p><?=$rt('visualizer_terrain_solar_duration_limits')?></p>
<label><?=$rt('visualizer_terrain_solar_distances')?> <input type="text" name="region_solar_distances" maxlength="512"
    value="<?=$rh($regionFields['region_solar_distances'])?>" placeholder="10,25,50,100,250,500" autocomplete="off"></label>
<p><?=$rt('visualizer_terrain_solar_limits')?></p>
</details>
