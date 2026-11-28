<?php $m=$block['data'];$form=$m['form'];$tr=static fn($k)=>cms_mt('ai-chat',$k); ?>
<section class="cms-block cms-chat" id="block-<?=cms_h($block['id'])?>">
<h2><?=cms_h($m['title'])?></h2>
<?php if($m['notice']!==''): ?><p role="status"><?=cms_h($m['notice'])?></p><?php endif; ?>
<?php if(!$form['allowed']): ?><p><a href="<?=cms_h($m['login'])?>"><?=cms_h(cms_t('signin_required'))?></a></p>
<?php else: ?>
<?php foreach($m['items'] as $turn): ?><article class="cms-chat-turn" lang="<?=cms_h($turn['locale'])?>">
<p class="cms-chat-question cms-preserve"><?=cms_h($turn['question'])?></p>
<?php if($turn['status']==='complete'): ?><p class="cms-chat-answer cms-preserve"><?=cms_h($turn['answer'])?></p>
<?php else: ?><small><?=cms_h($tr($turn['status']==='pending'?'waiting':'failed'))?></small><?php endif; ?></article><?php endforeach; ?>
<?php require __DIR__.'/pagination.php'; ?>
<?php if($m['ready']): ?>
<form method="post" action="/block-action.php" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="act" value="chat_send"><input type="hidden" name="request_key" value="<?=cms_h($m['request_key'])?>">
<label><?=cms_h(cms_t('message'))?><textarea name="question" rows="4" required maxlength="16384"></textarea></label>
<label><?=cms_h(cms_t('ai_language'))?><select name="language"><?php foreach($m['languages'] as $id=>$name): ?><option value="<?=cms_h($id)?>" <?=$id===$m['locale']?'selected':''?>><?=cms_h($name)?></option><?php endforeach; ?></select></label>
<label class="cms-check"><input name="consent" type="checkbox" value="1" required><?=cms_h($tr('consent'))?></label>
<button><?=cms_h(cms_t('send'))?></button></form>
<?php else: ?><p><?=cms_h($tr('not_configured'))?></p><?php endif; ?>
<?php if($m['items']): ?><details><summary><?=cms_h($tr('clear'))?></summary><form method="post" action="/block-action.php" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="act" value="chat_clear"><label class="cms-check"><input type="checkbox" name="confirm" value="1" required><?=cms_h($tr('confirm_clear'))?></label><button><?=cms_h(cms_t('delete'))?></button></form></details><?php endif; ?>
<?php endif; ?></section>
