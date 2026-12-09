<?php
// SPDX-License-Identifier: MIT
// Site-only view of the same reviewed section; no extra calculation grant.
if(!defined('DR')||$sectionResult===null||$reviewed===null){http_response_code(404);return;}
$solar=$reviewed['section_solar'];
$stateLabels=[
    'sampled-clear'=>cms_t('visualizer_terrain_solar_clear'),
    'sampled-obstructed'=>cms_t('visualizer_terrain_solar_obstructed'),
    'sampled-contact'=>cms_t('visualizer_terrain_solar_contact'),
    'unknown'=>cms_t('visualizer_terrain_region_metric_unknown')];
$chart=$sectionResult['chart'];
if($solar!==null) {
    $labels=['title'=>cms_mt('veda','section_solar_heading'),
        'description'=>cms_mt('veda','section_solar_notice'),
        'distance'=>cms_t('visualizer_terrain_distance'),'height'=>cms_t('visualizer_terrain_height')]+$stateLabels;
    $chart=cms_visualizer_sky_section_solar_chart($solar,$labels)??$chart;
}
?>
<section data-section-solar data-section-epoch="<?=$solar===null?'':$h((string)$solar['utc'])?>">
<h3><?=$t('section_title')?> <?=$h($fields['sky_section'])?>° / <?=$h((string)((int)$fields['sky_section']+180))?>°</h3>
<?php if($solar===null): ?><p role="status"><?=$t('section_solar_unavailable')?></p>
<?php else: ?>
<p><strong><?=$t('section_solar_heading')?></strong> · <?=$h(gmdate('Y-m-d H:i:s',$solar['utc']))?> UTC</p>
<p><?=$t('section_solar_notice')?></p>
<?php endif; ?>
<p data-section-stale hidden role="status"><?=$t('section_solar_stale')?></p>
<button type="submit" form="veda-observer-form"><?=$t('section_solar_recalculate')?></button>
<?php if($chart!==null):
    ob_start(); ?>
    <h3><?=$t('section_title')?> <?=$h($fields['sky_section'])?>° / <?=$h((string)((int)$fields['sky_section']+180))?>°</h3>
    <?php if($solar!==null): ?>
    <p><?=$h(gmdate('Y-m-d H:i:s',$solar['utc']))?> UTC</p>
    <p data-section-view-stale hidden role="status"><?=$t('section_solar_stale')?></p>
    <?php endif; ?>
    <?php $scene=$chart['scene'];$visualizerModel=cms_visualizer_browser_model($scene,array_column($scene['layers'],'id'));
    unset($visualizerSave);require DR.'/templates/admin/components/visualizer-panel.php';
    $visualizerSectionMarkup=ob_get_clean();
    // Bind the overlay to the same admitted section and calculated bearing,
    // never to an edited input field or to a different viewport's geometry.
    $sectionDigest=hash('sha256',cms_visualizer_dataset_bytes($reviewed['section']));
    if(($result['model']['observation']['section_sha256']??null)===$sectionDigest){
        $visualizerSectionBearing=(int)$fields['sky_section'];
        $visualizerSectionDigest=$sectionDigest;
    }
    endif; ?>
<?php if($solar!==null): ?>
<div class="table-wrap">
<table><caption><?=$t('section_solar_heading')?></caption><thead><tr>
<th scope="col"><?=$tr('visualizer_terrain_distance')?></th><th scope="col"><?=$tr('visualizer_terrain_height')?></th>
<th scope="col"><?=$tr('visualizer_terrain_solar_altitude')?> (°)</th>
<th scope="col"><?=$t('section_solar_horizon')?> (°)</th><th scope="col"><?=$t('section_solar_clearance')?> (°)</th>
<th scope="col"><?=$tr('visualizer_terrain_solar_peak')?></th><th scope="col"><?=$tr('visualizer_terrain_state')?></th>
</tr></thead><tbody>
<?php foreach($solar['rows'] as $row): ?><tr>
<th scope="row"><?=$h($row['distance_m'])?></th>
<?php foreach(['height_m','solar_altitude_degrees','maximum_sampled_altitude_degrees','sampled_clearance_degrees','peak_distance_m'] as $key): ?>
<td><?=$row[$key]===null?'—':$h(sprintf('%.6H',(float)$row[$key]))?></td><?php endforeach; ?>
<td><?=$h($stateLabels[$row['solar_state']])?></td></tr><?php endforeach; ?>
</tbody></table>
</div>
<?php if($solar['boundaries']): ?><h4><?=$t('section_solar_boundary')?></h4><ul>
<?php foreach($solar['boundaries'] as $b): ?><li><?=$h($b['from_m'])?> – <?=$h($b['to_m'])?> m:
<?=$h($stateLabels[$b['from_state']])?> → <?=$h($stateLabels[$b['to_state']])?></li><?php endforeach; ?>
</ul><?php endif; ?>
<p>SHA-256 <?=$h($solar['result_sha256'])?></p>
<?php endif; ?>
<details><summary><?=$tr('visualizer_terrain_samples')?></summary><?=$sectionResult['table']?></details>
</section>
