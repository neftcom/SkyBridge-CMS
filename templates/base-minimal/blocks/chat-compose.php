<?php if($m['send']&&($chat['kind']!=='ai'||$m['ready'])):
$action=$guest?'guest_chat_send':($support?'support_send':'chat_send'); ?>
<form action="/block-action.php" method="post" class="base-form cms-chat-compose-form" data-chat-sending="<?=cms_h($tr('sending'))?>" data-chat-unsaved="<?=cms_h($tr('send_unsaved'))?>" data-chat-uncertain="<?=cms_h($tr('send_uncertain'))?>">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="act" value="<?=$action?>">
<?php if(!$guest): ?><input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>"><?php endif; ?>
<input type="hidden" name="request_key" value="<?=cms_h($m['request_key'])?>">
<details><summary><?=cms_h($tr('compose_options'))?></summary>
<?php if($m['items']): ?><label><?=cms_h($tr('quote'))?><select name="reply_to"><option value="">—</option><?php foreach($m['items'] as $message): ?><option value="<?=cms_h($message['id'])?>"><?=cms_h('#'.$message['id'].' · '.($message['author']??$tr(match($message['kind']){'assistant'=>'ai','guest'=>'guest','duty'=>'duty',default=>'deleted_account'})))?></option><?php endforeach; ?></select></label><?php endif; ?>
<label><?=cms_h(cms_t('ai_language'))?><select name="language"><?php foreach($m['languages'] as $id=>$name): ?><option value="<?=cms_h($id)?>" <?=$id===$m['locale']?'selected':''?>><?=cms_h($name)?></option><?php endforeach; ?></select></label>
<?php if(!$guest&&!$support&&$chat['kind']==='mixed'&&$m['ready']): ?><label class="cms-check"><input name="ask_ai" type="checkbox" value="1"><?=cms_h($tr('ask_ai'))?></label>
<label class="cms-check"><input name="consent" type="checkbox" value="1"><?=cms_h($tr('mixed_consent'))?></label><?php endif; ?></details>
<?php if(!$guest&&!$support&&$chat['kind']==='ai'): ?>
<label class="cms-check"><input name="ai_read_scope[]" type="checkbox" value="structures.catalog"><?=cms_h($tr('ai_read_structures'))?></label>
<label class="cms-check"><input name="ai_read_scope[]" type="checkbox" value="scheduler.metadata"><?=cms_h($tr('ai_read_jobs'))?></label>
<label class="cms-check"><input name="ai_read_scope[]" type="checkbox" value="content.placements.catalog"><?=cms_h($tr('ai_read_placements'))?></label>
<label class="cms-check"><input name="ai_read_scope[]" type="checkbox" value="content.placement.read"><?=cms_h($tr('ai_read_materials'))?></label>
<details><summary><?=cms_h($tr('ai_calculation_ref'))?></summary>
<label class="cms-check"><input name="ai_read_scope[]" type="checkbox" value="calculation.evidence"><?=cms_h($tr('ai_read_calculation'))?></label>
<label><?=cms_h($tr('ai_calculation_ref'))?><textarea name="ai_calculation_ref" rows="3" maxlength="2048" autocomplete="off" spellcheck="false" placeholder='{"operation":"…","operation_version":1,"job_id":"…","revision":1,"position":0,"result_sha256":"…"}'></textarea></label>
</details>
<details><summary><?=cms_h($tr('ai_evidence_ref'))?></summary>
<label class="cms-check"><input name="ai_read_scope[]" type="checkbox" value="evidence.read"><?=cms_h($tr('ai_read_selected_evidence'))?></label>
<?php if(!empty($m['scheduler_evidence'])): ?>
<label><?=cms_h($tr('ai_scheduler_select'))?><select name="ai_scheduler_refs[]" multiple size="6">
<?php foreach($m['scheduler_evidence'] as $candidate): $task=$candidate['task']; ?>
<option value="<?=cms_h(json_encode($candidate['receipt'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))?>"><?=cms_h($task['operation'].' · '.$task['state'].' · '.gmdate('Y-m-d H:i:s',$task['execute_at']).' UTC · r'.$task['revision'].' · '.$task['result_state'].($task['total_items']===null?'':' '.$task['recorded_items'].'/'.$task['total_items']))?></option>
<?php endforeach; ?>
</select></label>
<label><?=cms_h($tr('ai_scheduler_edges'))?><input name="ai_scheduler_edges" maxlength="512" placeholder="1&gt;2,2&gt;3" autocomplete="off"></label>
<p><?=cms_h($tr('ai_scheduler_help'))?></p>
<?php endif; ?>
<?php if(!empty($m['spatial_evidence'])): ?>
<label><?=cms_h($tr('ai_spatial_select'))?><select name="ai_spatial_ref"><option value="">—</option>
<?php foreach($m['spatial_evidence'] as $i=>$candidate): ?>
<option value="<?=cms_h(json_encode($candidate['receipt'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))?>"><?=cms_h('#'.($i+1).' · '.gmdate('Y-m-d H:i:s',$candidate['execute_at']).' UTC · '.($candidate['position']+1).' · '.count($candidate['dataset']['rows']).'/'.$candidate['total'])?></option>
<?php endforeach; ?>
</select></label>
<?php require_once DR.'/system/core/visualizer/table.php';
foreach($m['spatial_evidence'] as $i=>$candidate):
    $preview=$candidate['dataset'];
    array_unshift($preview['columns'],['id'=>'row','label'=>'#','kind'=>'number']);
    foreach($preview['rows'] as $j=>&$point) array_unshift($point,(string)($j+1));unset($point); ?>
<details><summary><?=cms_h('#'.($i+1).' · '.gmdate('Y-m-d H:i:s',$candidate['execute_at']).' UTC')?></summary>
<p><?=cms_h($candidate['units'].' · '.$candidate['precision'])?></p>
<?=cms_visualizer_table(['dataset'=>$preview,'title'=>$tr('ai_spatial_select').' #'.($i+1),'missing_label'=>'—','row_header'=>'row'])['html']?>
</details>
<?php endforeach; ?>
<label><?=cms_h($tr('ai_spatial_rows'))?><input name="ai_spatial_rows" maxlength="128" placeholder="1,3,5" autocomplete="off"></label>
<p><?=cms_h($tr('ai_spatial_help'))?></p>
<?php endif; ?>
<label><?=cms_h($tr('ai_evidence_ref'))?><textarea name="ai_evidence_ref" rows="3" maxlength="2048" autocomplete="off" spellcheck="false"></textarea></label>
</details>
<?php endif; ?>
<?php if($chat['kind']==='ai'): ?><label class="cms-check"><input name="consent" type="checkbox" value="1" required><?=cms_h($tr('consent'))?></label><?php endif; ?>
<div class="cms-chat-input-row"><textarea name="question" rows="2" required aria-label="<?=cms_h(cms_t('message'))?>" placeholder="<?=cms_h(cms_t('message'))?>"></textarea>
<button type="submit" class="cms-chat-send" title="<?=cms_h(cms_t('send'))?>" aria-label="<?=cms_h(cms_t('send'))?>"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5m-6 6 6-6 6 6"/></svg></button></div>
<p class="cms-chat-send-status" role="status" aria-live="polite" hidden></p>
</form>
<?php elseif($chat['kind']==='ai'): ?><p><?=cms_h($tr('not_configured'))?></p><?php else: ?><p><?=cms_h($tr('waiting_peer'))?></p><?php endif; ?>
