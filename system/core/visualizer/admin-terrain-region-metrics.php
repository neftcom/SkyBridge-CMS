<?php
// SPDX-License-Identifier: MIT
$metric=$regionalMetric['metric'];$result=$regionalMetric['result'];
$solar=cms_visualizer_region_metric_solar($metric);$shadow=$metric==='solar-shadow';$duration=$metric==='solar-duration';
$solarState=static fn(string $state):string=>match($state) {
    'sampled-clear'=>'visualizer_terrain_solar_clear','sampled-obstructed'=>'visualizer_terrain_solar_obstructed',
    'back-facing'=>'visualizer_terrain_solar_back_facing','sampled-contact'=>'visualizer_terrain_solar_contact',
    default=>'visualizer_terrain_region_metric_unknown'
};
$utcText=static fn(int $epoch):string=>gmdate('Y-m-d\TH:i:s\Z',$epoch);
?>
<section data-region-metric>
<h3><?=$rt(match($metric){'aspect'=>'visualizer_terrain_region_aspect_map','solar-incidence'=>'visualizer_terrain_solar_incidence_map',
    'solar-shadow'=>'visualizer_terrain_solar_shadow_map','solar-duration'=>'visualizer_terrain_solar_duration_map',default=>'visualizer_terrain_region_slope_map'})?></h3>
<?php if($result===null): ?>
<p role="status"><?=$rt($regionalMetric['state']==='provider-unavailable'?'visualizer_terrain_solar_unavailable':
    ($duration?'visualizer_terrain_solar_duration_limits':($solar?'visualizer_terrain_solar_limits':'visualizer_terrain_region_metric_limit')))?></p>
<?php else: ?>
<p><?=$rt('visualizer_terrain_state')?>: <?=$rh($regionalMetric['state'])?> —
<?=$rt('visualizer_terrain_region_cells')?>: <?=$rh($result['available_cells'].' / '.$result['total_cells'])?>.</p>
<?php if($duration): ?>
<p><?=$rt('visualizer_terrain_solar_period')?>: <?=$rh($utcText($result['start_utc']))?> — <?=$rh($utcText($result['end_utc_exclusive']))?>.</p>
<p><?=$rt('visualizer_terrain_solar_step')?>: <?=$rh((string)$result['step_seconds'])?> —
<?=$rt('visualizer_terrain_solar_known_bins')?>: <?=$rh($result['known_cell_bins'].' / '.$result['total_cell_bins'])?>.</p>
<p><?=$rt('visualizer_terrain_solar_distances')?>: <?=$rh(implode(', ',$regionalMetric['solar_request']['distances_m']))?>.</p>
<p><?=$rt('visualizer_terrain_solar_duration_help')?></p>
<p><?=$rt('visualizer_terrain_solar_lit_fraction')?></p>
<?php elseif($solar): ?>
<p><?=$rt('visualizer_terrain_solar_utc')?>: <?=$rh(gmdate('Y-m-d\TH:i:s\Z',$result['utc']))?>.</p>
<p><?=$rt($shadow?'visualizer_terrain_solar_shadow_help':'visualizer_terrain_solar_incidence_help')?></p>
<?php if($shadow): ?>
<p><?=$rt('visualizer_terrain_solar_distances')?>: <?=$rh(implode(', ',$regionalMetric['solar_request']['distances_m']))?>.</p>
<p><?=$rt('visualizer_terrain_solar_clear')?>: <?=$rh((string)$result['sampled_clear_cells'])?> —
<?=$rt('visualizer_terrain_solar_obstructed')?>: <?=$rh((string)$result['sampled_obstructed_cells'])?> —
<?=$rt('visualizer_terrain_solar_back_facing')?>: <?=$rh((string)$result['back_facing_cells'])?> —
<?=$rt('visualizer_terrain_region_metric_unknown')?> / <?=$rt('visualizer_terrain_solar_contact')?>: <?=$rh((string)$result['unknown_cells'])?>.</p>
<?php endif; ?>
<?php else: ?>
<p><?=$rt('visualizer_terrain_region_metric_slope_range')?>:
<?=$rh($result['minimum_slope_degrees']??'—')?> / <?=$rh($result['maximum_slope_degrees']??'—')?>°.</p>
<?php endif; ?>
<?php if($regionalMetric['map_state']!=='reviewed-map'): ?>
<p><?=$rt('visualizer_terrain_region_metric_grid')?></p>
<?php else: ?>
<p><?=$rt('visualizer_terrain_region_metric_omitted')?>: <?=$rh((string)$regionalMetric['omitted_map_cells'])?>.</p>
<?php endif; ?>
<?php
$legend=cms_visualizer_region_metric_palette($metric);
$legend[]= [cms_t('visualizer_terrain_region_metric_unknown'),'#b9bec5'];
if($metric==='aspect') $legend[]=[cms_t('visualizer_terrain_region_metric_flat'),'#e8e8e8'];
?>
<div class="cms-visualizer-metric-legend">
<?php foreach($legend as [$caption,$color]): ?>
<span><svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><rect width="16" height="16" fill="<?=$rh($color)?>"/></svg> <?=$rh($shadow&&str_starts_with($caption,'visualizer_')?cms_t($caption):$caption)?></span>
<?php endforeach; ?>
</div>
<?php $visualizerModel=$regionalMetric['browser'];unset($visualizerSave);require DR.'/templates/admin/components/visualizer-panel.php'; ?>
<details><summary><?=$rt('visualizer_terrain_samples')?></summary>
<table><thead><tr><th scope="col">#</th><th scope="col"><?=$rt('visualizer_terrain_region_index')?></th>
<th scope="col"><?=$rt('visualizer_sky_latitude')?></th><th scope="col"><?=$rt('visualizer_sky_longitude')?></th>
<th scope="col"><?=$rt('visualizer_terrain_height')?></th><th scope="col"><?=$rt('visualizer_terrain_region_slope_map')?> (°)</th>
<th scope="col"><?=$rt('visualizer_terrain_region_aspect_map')?> (°)</th>
<?php if($duration): ?>
<th scope="col"><?=$rt('visualizer_terrain_solar_lit_seconds')?></th>
<th scope="col"><?=$rt('visualizer_terrain_solar_dark_seconds')?></th>
<th scope="col"><?=$rt('visualizer_terrain_solar_unknown_seconds')?></th>
<?php elseif($solar): ?>
<th scope="col"><?=$rt('visualizer_terrain_solar_altitude')?> (°)</th><th scope="col"><?=$rt('visualizer_terrain_solar_factor')?></th>
<?php if($shadow): ?><th scope="col"><?=$rt('visualizer_terrain_solar_shadow_map')?></th>
<th scope="col"><?=$rt('visualizer_terrain_solar_peak')?></th><?php endif; ?>
<?php endif; ?><th scope="col"><?=$rt('visualizer_terrain_state')?></th></tr></thead><tbody>
<?php foreach($result['cells'] as $i=>$c): ?>
<tr><th scope="row"><?=$rh((string)($i+1))?></th><td><?=$rh($c['row'].', '.$c['column'])?></td>
<td><?=$rh($c['center']['latitude'])?></td><td><?=$rh($c['center']['longitude'])?></td>
<td><?=$rh($c['center_height_m']??'—')?></td><td><?=$rh($c['slope_degrees']??'—')?></td>
<td><?=$rh($c['aspect_degrees']??'—')?></td>
<?php if($duration): ?>
<td><?=$rh((string)$c['sampled_lit_bin_seconds'])?></td>
<td><?=$rh((string)$c['sampled_dark_bin_seconds'])?></td>
<td><?=$rh((string)$c['unknown_bin_seconds'])?></td>
<?php elseif($solar): ?>
<td><?=$rh($c['solar_altitude_degrees']??'—')?></td>
<td><?=$rh(($shadow?$c['sampled_direct_factor']:$c['unoccluded_projected_factor'])??'—')?></td>
<?php if($shadow): ?>
<td><?=$rt($solarState($c['shadow_state']))?></td>
<td><?=$rh($c['peak_distance_m']??'—')?> / <?=$rh(implode(', ',$c['peak_window_indices']))?></td>
<?php endif; ?>
<?php endif; ?><td><?=$rh($c['state'])?></td></tr>
<?php endforeach; ?>
</tbody></table>
</details>
<?php if($duration): ?>
<details data-region-solar-timeline open>
<summary><?=$rt('visualizer_terrain_solar_timeline')?></summary>
<div class="cms-visualizer-time-controls" data-region-solar-time-controls hidden>
<label><?=$rt('visualizer_terrain_solar_sample_time')?>
<input type="range" min="0" max="<?=$rh((string)(count($result['time_bins'])-1))?>" value="0" step="1" data-region-solar-time>
</label><output data-region-solar-time-output aria-live="polite"></output>
</div>
<table><thead><tr><th scope="col"><?=$rt('visualizer_terrain_region_cell_evidence_rows')?></th>
<th scope="col"><?=$rt('visualizer_terrain_solar_altitude')?> (°)</th>
<th scope="col"><?=$rt('visualizer_terrain_solar_factor')?></th>
<th scope="col"><?=$rt('visualizer_terrain_solar_shadow_map')?></th></tr></thead>
<?php foreach($result['time_bins'] as $i=>$bin): ?>
<tbody data-region-solar-bin="<?=$rh((string)$i)?>" data-sample-time="<?=$rh($utcText($bin['sample_utc']))?>">
<tr><th colspan="4" scope="rowgroup"><?=$rh($utcText($bin['sample_utc']))?> (<?=$rh($utcText($bin['start_utc']))?> — <?=$rh($utcText($bin['end_utc_exclusive']))?>)</th></tr>
<?php foreach($result['cells'] as $j=>$cell): $sample=$cell['samples'][$i]; ?>
<tr><th scope="row"><?=$rh((string)($j+1))?></th><td><?=$rh($sample['solar_altitude_degrees']??'—')?></td>
<td><?=$rh($sample['sampled_direct_factor']??'—')?></td><td><?=$rt($solarState($sample['shadow_state']))?></td></tr>
<?php endforeach; ?>
</tbody>
<?php endforeach; ?>
</table>
</details>
<?php endif; ?>
<p>SHA-256: <?=$rh($regionalMetric['result_sha256'])?></p>
<?php $evidenceViewKind='surface';require __DIR__.'/admin-terrain-region-evidence.php'; ?>
<?php endif; ?>
</section>
