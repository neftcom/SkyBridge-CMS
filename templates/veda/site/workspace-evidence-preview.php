<?php
// SPDX-License-Identifier: MIT
if(!defined('DR')||empty($actor['owner'])){http_response_code(404);return;}
?>
<details open class="veda-evidence-preview" data-veda-evidence-preview>
<summary><?=$tr('ai_selected_evidence')?> · <?=$tr('visualizer_preview')?></summary>
<?php if($vedaEvidenceError): ?><p role="status"><?=$t('terrain_evidence_unavailable')?></p>
<?php elseif($vedaEvidence!==null): ?>
<p><?=$t('terrain_evidence_help')?></p>
<label><?=$tr('workspace_text')?><textarea rows="12" readonly spellcheck="false"><?=$h($vedaEvidence['text'])?></textarea></label>
<?php if($vedaEvidence['receipt']!==null): ?>
<p role="status"><?=$h($vedaEvidence['name'])?></p><p><?=$tr('ai_selected_file_help')?></p>
<label><?=$tr('ai_selected_receipt')?><textarea rows="6" readonly spellcheck="false"><?=$h(json_encode($vedaEvidence['receipt'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))?></textarea></label>
<?php elseif($vedaEvidence['confirmation']!==null): ?>
<input type="hidden" form="veda-observer-form" name="veda_evidence_confirm" value="<?=$h(json_encode($vedaEvidence['confirmation'],JSON_THROW_ON_ERROR))?>">
<button form="veda-observer-form" name="veda_evidence_action" value="save"><?=$tr('visualizer_terrain_region_evidence_save')?>: <?=$h($vedaEvidence['destination'])?></button>
<?php else: ?><p><?=$tr('visualizer_terrain_region_evidence_account')?></p><?php endif; ?>
<?php endif; ?>
</details>
