<?php
// SPDX-License-Identifier: MIT
$profile=$regionalProfile['profile'];$metrics=$regionalProfile['metrics'];
?>
<section>
<h3><?=$rt($regionalProfile['section_count']===null?'visualizer_terrain_route':'visualizer_terrain_cross')?></h3>
<p><?=$rt('visualizer_terrain_state')?>: <?=$rh($regionalProfile['state'])?> —
<?=$rt('visualizer_sky_terrain_samples')?>: <?=$rh($metrics['available_samples'].' / '.$metrics['total_samples'])?>.</p>
<?php if($regionalProfile['section_count']!==null): ?>
<p><?=$rt('visualizer_terrain_section')?>: <?=$rh(($regionalProfile['section_index']+1).' / '.$regionalProfile['section_count'])?> —
<?=$rt('visualizer_terrain_station')?>: <?=$rh($regionalProfile['station_m'])?> m.</p>
<?php endif; ?>
<dl>
<dt><?=$rt('visualizer_terrain_region_minmax')?></dt>
<dd><?=$rh($metrics['minimum_height_m']??'—')?> / <?=$rh($metrics['maximum_height_m']??'—')?></dd>
<dt><?=$rt('visualizer_terrain_region_ascent_descent')?></dt>
<dd><?=$rh($metrics['sampled_ascent_m'])?> / <?=$rh($metrics['sampled_descent_m'])?></dd>
<dt><?=$rt('visualizer_terrain_region_sampled_distance')?></dt>
<dd><?=$rh($metrics['adjacent_sample_distance_m'])?></dd>
<dt><?=$rt('visualizer_terrain_region_grade')?></dt>
<dd><?=$rh($metrics['maximum_ascent_grade_percent']??'—')?> / <?=$rh($metrics['maximum_descent_grade_percent']??'—')?></dd>
<dt><?=$rt('visualizer_terrain_region_slope')?></dt>
<dd><?=$rh($metrics['steepest_slope_degrees']??'—')?><?php if($metrics['steepest_from_sample_index']!==null): ?>
 (<?=$rh((string)($metrics['steepest_from_sample_index']+1))?> → <?=$rh((string)($metrics['steepest_to_sample_index']+1))?>)
<?php endif; ?></dd>
</dl>
<details><summary><?=$rt('visualizer_terrain_samples')?></summary><?=$profile['table']?></details>
<p>SHA-256: <?=$rh($regionalProfile['result_sha256'])?></p>
<?php $evidenceViewKind='profile';require __DIR__.'/admin-terrain-region-evidence.php'; ?>
</section>
