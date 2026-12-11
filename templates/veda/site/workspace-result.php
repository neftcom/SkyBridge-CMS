<?php
// SPDX-License-Identifier: MIT
// Already authorized results, placed first in the persistent visualizer.
if(!defined('DR')||$result===null){http_response_code(404);return;}
$siteSkyFallback='';
if($visualizerTimeline!==null){
    ob_start(); ?>
<details data-visualizer-fallback open><summary><?=$t('fallback')?></summary>
<?php require DR.'/templates/admin/components/visualizer-timeline.php'; ?>
</details>
    <?php $siteSkyFallback=ob_get_clean();
}
?>
<?php if($result['model']===null): ?>
<div class="veda-view-fallback"><div class="veda-scene-tools" data-scene-tools><?=$visualizerMethodMenu??''?><?=$visualizerObserverSettings??''?></div><?=$visualizerPositionButton??''?></div>
<?php endif; ?>
<?php $visualizerSectionMarkup='';$visualizerSectionBearing=$visualizerSectionDigest=null;ob_start(); ?>
<?php if(($result['solar_analysis_mode']??'off')!=='off'&&!isset($result['model']['native_terrain_solar'])): ?><p role="status"><?=$t('solar_analysis_limit')?></p><?php endif; ?>
<?php if(!empty($result['section_solar_dynamic'])&&!isset($result['model']['section_solar_timeline'])): ?><p role="status"><?=$t('section_solar_unavailable')?></p><?php endif; ?>
<?php if($result!==null): ?>
<?php if($reviewed===null): ?><p role="status"><?=$t('terrain_missing')?></p>
<?php else: $source=$reviewed['source'];$solar=$reviewed['solar'];$seconds=cms_visualizer_sky_daylight($solar); ?>
<div class="veda-observer-summary">
<p><?=$t('height_terrain')?>: <?=$h($source['surface_height_m'])?> m · <?=$tr('visualizer_sky_height_m')?>: <?=$h($reviewed['input']['observer']['height_m'])?> m</p>
<?php foreach($source['region_sources']??[$source] as $entry): ?>
<p><?=$h($entry['id'])?> · <?=$h($entry['attribution'])?> · <?=$h($entry['license'])?> · SHA-256 <?=$h($entry['dataset_sha256'])?></p>
<?php endforeach; ?>
<?php if(isset($source['region_sha256'])): ?>
<p><?=$tr('visualizer_terrain_region_windows')?>: <?=$h((string)count($source['region_windows']))?> · SHA-256 <?=$h($source['region_sha256'])?></p>
<?php endif; ?>
<?php $coverage=$reviewed['terrain_coverage']; ?>
<p><?=$tr('visualizer_sky_terrain_samples')?>: <strong><?=$h((string)$coverage['available_samples'])?> / <?=$h((string)$coverage['requested_samples'])?></strong> · <?=$tr($coverage['state']==='sampled-complete'?'visualizer_sky_terrain_complete':'visualizer_sky_terrain_partial')?></p>
<p><?=$t('daylight')?>: <strong><?=$seconds===null?$t('daylight_unknown'):$h(sprintf('%02d:%02d',intdiv($seconds,3600),intdiv($seconds%3600,60)))?></strong></p>
<p><?=$t('daylight_notice')?></p>
<?php if($reviewed['terrain']!==null): ?><p><?=$t('shadow_notice')?></p><?php endif; ?>
<?php if($solar!==null&&$solar['events']): ?><ul>
<?php foreach($solar['events'] as $event): ?><li><?=$t($event['kind']==='appearance'?'sun_appearance':'sun_disappearance')?>: <?=$h(gmdate('Y-m-d H:i:s',$event['from_epoch']))?> – <?=$h(gmdate('H:i:s',$event['to_epoch']))?> UTC</li><?php endforeach; ?>
</ul><?php endif; ?>
<?php if($reviewed['terrain']===null): ?><p><?=$tr('visualizer_terrain_map_unavailable')?></p><?php endif; ?>
</div>
<?php endif; ?>
<?php if($sectionResult!==null)require __DIR__.'/workspace-section.php'; ?>
<?php endif; ?>
<?php $visualizerTerrainMarkup=ob_get_clean();$visualizerSiteCalendar=true;
$visualizerAstrologyAllowed=$result['astrology_allowed']??true;
require DR.'/templates/admin/modules/veda/spatial-result.php'; ?>
<?php if($actor['owner']&&($vedaEvidence!==null||$vedaEvidenceError))require __DIR__.'/workspace-evidence-preview.php'; ?>
<?php if($actor['owner']&&$result['rendererUnavailable']):
$rendererStatus=veda_renderer_status(DR); ?>
<p data-observer-renderer-status="<?=$h($rendererStatus==='ready'?'model-unavailable':$rendererStatus)?>">
<small>3D · <?=$h($rendererStatus==='ready'?'model-unavailable':$rendererStatus)?></small></p>
<?php endif; ?>
<?php if($result['model']===null)echo $siteSkyFallback; ?>
<?php if(($result['height_mode']??null)==='ellipsoid'): ?><p role="status" data-observer-reference-height><?=$t('height_ellipsoid_help')?></p><?php endif; ?>
<div data-veda-terrain-fallback <?=$result['model']!==null?'hidden':''?>><?php if($result['model']===null)echo $visualizerSectionMarkup,$visualizerTerrainMarkup;unset($visualizerSectionMarkup,$visualizerTerrainMarkup,$visualizerSectionBearing,$visualizerSectionDigest); ?></div>
