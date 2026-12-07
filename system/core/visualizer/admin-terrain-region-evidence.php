<?php
// SPDX-License-Identifier: MIT
// Shared explicit preview and save controls. The independently signed-in
// public account is the destination; the admin session is not that account.
$destination=cms_visualizer_region_evidence_destination(cms_db());
$isSurface=$evidenceViewKind==='surface';$prefix=$isSurface?'region_surface':'region';
$identity=$isSurface?cms_visualizer_region_surface_identity($regionModel):cms_visualizer_region_profile_identity($regionModel);
$total=$isSurface?count($regionalMetric['result']['cells']):count($regionalProfile['samples']);
$active=$regionEvidenceKind===$evidenceViewKind;
$e=$active?$regionEvidence:null;$rows=$active?$regionEvidenceRows:'';
?>
<fieldset>
<legend><?=$rt('ai_selected_evidence')?></legend>
<p><?=$rt($isSurface?(cms_visualizer_region_metric_solar($regionalMetric['metric'])?
    'visualizer_terrain_solar_evidence_help':'visualizer_terrain_region_cell_evidence_help'):
    'visualizer_terrain_region_evidence_help')?></p>
<input form="cms-region-form" type="hidden" name="<?=$rh($prefix.'_evidence_expected')?>" value="<?=$rh($identity)?>">
<label><?=$rt($isSurface?'visualizer_terrain_region_cell_evidence_rows':'visualizer_terrain_region_evidence_rows')?>
<input form="cms-region-form" type="text" name="<?=$rh($prefix.'_evidence_rows')?>" maxlength="160" placeholder="1,3,5"
 value="<?=$rh($rows)?>" data-region-evidence-rows="<?=$rh($evidenceViewKind)?>" data-total="<?=$rh((string)$total)?>" autocomplete="off"></label>
<button form="cms-region-form" name="<?=$rh($prefix.'_export')?>" value="preview"><?=$rt('visualizer_preview')?></button>
<?php if($e!==null): ?>
<label><?=$rt('workspace_text')?><textarea rows="12" readonly spellcheck="false"><?=$rh($e['text'])?></textarea></label>
<?php if($e['receipt']!==null): ?>
<p role="status"><?=$rh($e['name'])?></p>
<p><?=$rt('ai_selected_file_help')?></p>
<label><?=$rt('ai_selected_receipt')?><textarea rows="5" readonly><?=$rh(json_encode($e['receipt'],
    JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))?></textarea></label>
<?php elseif($destination!==null): ?>
<input form="cms-region-form" type="hidden" name="<?=$rh($prefix.'_evidence_packet')?>" value="<?=$rh($e['packet_sha256'])?>">
<input form="cms-region-form" type="hidden" name="<?=$rh($prefix.'_evidence_actor')?>" value="<?=$rh((string)$destination['actor'])?>">
<button form="cms-region-form" name="<?=$rh($prefix.'_export')?>" value="save"><?=$rt('visualizer_terrain_region_evidence_save')?>: <?=$rh($destination['login'])?></button>
<?php else: ?>
<p><?=$rt('visualizer_terrain_region_evidence_account')?></p>
<?php endif; ?>
<?php endif; ?>
</fieldset>
<script type="module" src="/templates/admin/assets/core/terrain-region-selection.js"></script>
