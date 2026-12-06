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
<?php endif; ?>
<?php if($chat['kind']==='ai'): ?><label class="cms-check"><input name="consent" type="checkbox" value="1" required><?=cms_h($tr('consent'))?></label><?php endif; ?>
<div class="cms-chat-input-row"><textarea name="question" rows="2" required aria-label="<?=cms_h(cms_t('message'))?>" placeholder="<?=cms_h(cms_t('message'))?>"></textarea>
<button type="submit" class="cms-chat-send" title="<?=cms_h(cms_t('send'))?>" aria-label="<?=cms_h(cms_t('send'))?>"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5m-6 6 6-6 6 6"/></svg></button></div>
<p class="cms-chat-send-status" role="status" aria-live="polite" hidden></p>
</form>
<?php elseif($chat['kind']==='ai'): ?><p><?=cms_h($tr('not_configured'))?></p><?php else: ?><p><?=cms_h($tr('waiting_peer'))?></p><?php endif; ?>
