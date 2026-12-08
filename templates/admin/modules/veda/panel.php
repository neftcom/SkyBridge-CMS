<?php
// SPDX-License-Identifier: MIT
if(!defined('DR')){http_response_code(404);exit;}
?>
<section class="content cms-observation-module">
<h2><?=$t('title')?></h2><p><?=$t('description')?></p>
<?php if($error!==''): ?><p role="alert"><?=$ct($error)?></p><?php endif; ?>
<form method="post" action="<?=$h($url)?>" class="settings-fields" autocomplete="off">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="preview">
<input type="hidden" name="sky_mode" value="topocentric-geometric">
<label><?=$ct('visualizer_sky_start')?> <input type="datetime-local" name="sky_start" required value="<?=$h($fields['sky_start'])?>"></label>
<div class="settings-grid">
<?php foreach(['latitude'=>['-90','90'],'longitude'=>['-180','180'],'height_m'=>['-10000','100000']] as $key=>[$min,$max]): ?>
<label><?=$ct('visualizer_sky_'.$key)?> <input type="number" step="any" min="<?=$min?>" max="<?=$max?>" name="sky_<?=$key?>" value="<?=$h($fields['sky_'.$key])?>" required></label>
<?php endforeach; ?>
<?php foreach(['hours'=>['2','6','12','24'],'minutes'=>['10','15','30','60']] as $key=>$choices): ?>
<label><?=$ct('visualizer_sky_'.$key)?> <select name="sky_<?=$key?>"><?php foreach($choices as $value): ?>
<option value="<?=$value?>" <?=$fields['sky_'.$key]===$value?'selected':''?>><?=$value?></option><?php endforeach; ?></select></label>
<?php endforeach; ?>
</div>
<fieldset><legend><?=$ct('visualizer_sky_bodies')?></legend>
<?php foreach($names as $body=>$name): ?><label><input type="checkbox" name="sky_bodies[]" value="<?=$h($body)?>" <?=in_array($body,$fields['sky_bodies'],true)?'checked':''?>> <?=$h($name)?></label><?php endforeach; ?>
</fieldset>
<details <?=$fields['sky_terrain_sha256']!==''?'open':''?>><summary><?=$ct('visualizer_terrain_map')?></summary>
<label><?=$ct('visualizer_sky_terrain_digest')?> <input name="sky_terrain_sha256" maxlength="64" pattern="[a-f0-9]{64}" value="<?=$h($fields['sky_terrain_sha256'])?>"></label>
<label><?=$ct('visualizer_sky_terrain_radius')?> <select name="sky_terrain_radius"><?php foreach(['1000','5000','10000','20000'] as $v): ?><option value="<?=$v?>" <?=$fields['sky_terrain_radius']===$v?'selected':''?>><?=$v?></option><?php endforeach; ?></select></label>
<input type="hidden" name="sky_map_catalogue" value="<?=$h($maps['sha256'])?>">
<label><?=$ct('visualizer_terrain_map_source')?> <select name="sky_map_source"><option value="">—</option><?php foreach($maps['sources'] as $source): ?><option value="<?=$h($source['id'])?>" <?=$fields['sky_map_source']===$source['id']?'selected':''?>><?=$h($source['id'].' — '.$source['provider'].' / '.$source['revision'])?></option><?php endforeach; ?></select></label>
<?php if(!$maps['sources']): ?><p><?=$ct('visualizer_terrain_map_unavailable')?></p><?php endif; ?>
</details>
<details <?=$cutFields['cut_mode']!==''?'open':''?>>
<summary><?=$ct('visualizer_terrain_route')?> / <?=$ct('visualizer_terrain_cross')?></summary>
<label><?=$ct('visualizer_demo_kind')?> <select name="cut_mode"><option value="">—</option><?php foreach(['route'=>'visualizer_terrain_route','cross'=>'visualizer_terrain_cross'] as $mode=>$label): ?><option value="<?=$mode?>" <?=$cutFields['cut_mode']===$mode?'selected':''?>><?=$ct($label)?></option><?php endforeach; ?></select></label>
<label><?=$ct('visualizer_sky_terrain_digest')?> <input name="cut_sha256" maxlength="64" pattern="[a-f0-9]{64}" value="<?=$h($cutFields['cut_sha256'])?>"></label>
<p><?=$ct('visualizer_terrain_waypoints')?> — <?=$ct('visualizer_terrain_origin')?>: <?=$h($fields['sky_latitude'])?>, <?=$h($fields['sky_longitude'])?></p>
<div class="settings-grid"><?php foreach(['latitude'=>['visualizer_sky_latitude','-90','90','any'],'longitude'=>['visualizer_sky_longitude','-180','180','any'],'step'=>['visualizer_terrain_step','1','500000','any'],'width'=>['visualizer_terrain_half_width','1','50000','any'],'samples'=>['visualizer_terrain_side','1','128','1'],'index'=>['visualizer_terrain_section','1','32','1']] as $key=>[$label,$min,$max,$step]): ?>
<label><?=$ct($label)?> <input type="number" step="<?=$step?>" min="<?=$min?>" max="<?=$max?>" name="cut_<?=$key?>" value="<?=$h($cutFields['cut_'.$key])?>"></label><?php endforeach; ?></div>
</details>
<button><?=$ct('visualizer_preview')?></button>
</form>
<?php if($result!==null): ?>
<?php if($result['rendererUnavailable']): ?><p role="status"><?=$t('renderer_unavailable')?></p><?php endif; ?>
<?php if($result['surfaceUnavailable']): ?><p role="status"><?=$ct('visualizer_terrain_map_unavailable')?></p><?php endif; ?>
<?php if($result['model']!==null):
$workspace=$result['model'];
$visualizerWorkspaceLabels=['title'=>cms_mt('veda','title'),'notice'=>cms_mt('veda','direction_notice'),
    'earth'=>cms_mt('veda','earth'),'sky'=>cms_mt('veda','local'),'play'=>cms_mt('veda','play'),'pause'=>cms_mt('veda','pause'),
    'sample'=>cms_mt('veda','sample'),'body'=>cms_mt('veda','body'),'azimuth'=>cms_t('visualizer_azimuth'),'distance'=>cms_t('visualizer_terrain_distance'),
    'reference_equator'=>cms_mt('veda','equator'),'reference_ecliptic'=>cms_mt('veda','ecliptic'),'reference_longitude'=>cms_mt('veda','longitude_grid'),
    'surface'=>cms_t('visualizer_terrain_mesh'),'surface_unavailable'=>cms_t('visualizer_terrain_map_unavailable'),
    'surface_complete'=>cms_t('visualizer_sky_terrain_complete'),'surface_partial'=>cms_t('visualizer_sky_terrain_partial'),
    'mode_topocentric'=>cms_t('visualizer_sky_topocentric'),'mode_geocentric'=>cms_t('visualizer_sky_geocentric'),
    'reset'=>cms_t('visualizer_reset'),'previous'=>cms_t('previous'),'next'=>cms_t('next'),
    'altitude_chart'=>cms_t('visualizer_sky_altitude'),'altitude'=>cms_t('visualizer_sky_altitude')];
?>
<link rel="stylesheet" href="/templates/admin/modules/veda/workspace.css">
<link rel="stylesheet" href="/modules/veda/assets/cesiumjs/Build/Cesium/Widgets/widgets.css">
<p data-visualizer-status role="status" data-failure="<?=$t('renderer_unavailable')?>"><?=$t('loading')?></p>
<?php require __DIR__.'/workspace.php'; ?>
<template data-visualizer-model><?=$h(json_encode($workspace,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?></template>
<script type="module" src="/templates/admin/modules/veda/owner.js"></script>
<?php endif; ?>
<?php if($result['mapUnavailable']): ?><p role="status"><?=$ct('visualizer_terrain_map_unavailable')?></p><?php endif; ?>
<?php if($result['map']!==null): $map=$result['map']; ?>
<p><?=$h($map['attribution'])?> · <?=$h($map['license'])?></p>
<?php $visualizerModel=$map['browser'];unset($visualizerSave);require DR.'/templates/admin/components/visualizer-panel.php'; ?>
<?php endif; ?>
<?php endif; ?>
<?php if($cutError): ?><p role="status"><?=$ct('visualizer_terrain_map_unavailable')?></p><?php endif; ?>
<?php if($cut!==null): ?>
<h3><?=$ct('visualizer_terrain_route')?> / <?=$ct('visualizer_terrain_cross')?></h3>
<p><?=$ct('visualizer_terrain_state')?>: <?=$h($cut['state'])?> · SHA-256 <?=$h($cut['dataset']['sha256'])?></p>
<?php if($cut['map']!==null): $cutMap=$cut['map']; ?>
<p><?=$h($cutMap['attribution'])?> · <?=$h($cutMap['license'])?></p>
<?php if($cutMap['pair']!==null): $visualizerPair=$cutMap['pair'];require DR.'/templates/admin/components/visualizer-linked.php';
elseif($cutMap['browser']!==null): $visualizerModel=$cutMap['browser'];unset($visualizerSave);require DR.'/templates/admin/components/visualizer-panel.php'; endif; ?>
<?php elseif($cut['browser']!==null): $visualizerModel=$cut['browser'];unset($visualizerSave);require DR.'/templates/admin/components/visualizer-panel.php'; endif; ?>
<?php if($cut['profile']!==null): ?><details><summary><?=$ct('visualizer_terrain_samples')?></summary><?=$cut['profile']['table']?></details><?php endif; ?>
<?php endif; ?>
<?php if($visualizerTimeline!==null): ?>
<details data-visualizer-fallback open><summary><?=$t('fallback')?></summary>
<?php require DR.'/templates/admin/components/visualizer-timeline.php'; ?>
</details>
<?php endif; ?>
</section>
