<?php $m=$block['data'];$form=$m['form'];$tr=static fn($k)=>cms_mt('ai-chat',$k); ?>
<section class="cms-block cms-chat" id="block-<?=cms_h($block['id'])?>">
<h2><?=cms_h($m['title'])?></h2>
<?php if($m['notice']!==''): ?><p role="status"><?=cms_h($m['notice'])?></p><?php endif; ?>
<?php if(!$form['allowed']): ?><?php if(!empty($m['login'])): ?><p><a href="<?=cms_h($m['login'])?>"><?=cms_h(cms_t('signin_required'))?></a></p><?php endif; ?>
<?php else: $chat=$m['selected']; ?>
<div class="cms-chat-layout"><nav aria-label="<?=cms_h($tr('title'))?>" class="cms-chat-list">
<?php foreach($m['inbox'] as $row): ?>
<a href="<?=cms_h($row['href'])?>" <?=$chat&&$chat['chat_id']===$row['chat_id']?'aria-current="true"':''?>><?=cms_h($row['title']!==''?$row['title']:($row['peer']??$tr($row['kind'])))?>
<small><?=cms_h($tr($row['kind']))?><?=$row['state']==='invited'?' · '.cms_h($tr('invited')):''?><?=$row['unread']?' · '.cms_h($row['unread']):''?></small></a>
<?php endforeach; ?>
<details><summary><?=cms_h($tr('new'))?></summary><form action="/block-action.php" method="post" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="act" value="chat_open">
<label><?=cms_h($tr('mode'))?><select name="kind"><?php foreach($m['kinds'] as $kind): ?><option value="<?=cms_h($kind)?>"><?=cms_h($tr($kind))?></option><?php endforeach; ?></select></label>
<label><?=cms_h(cms_t('title'))?><input name="title"></label>
<label><?=cms_h($tr('peer'))?><input name="peer" autocomplete="off"></label>
<button><?=cms_h($tr('new'))?></button></form></details>
<details><summary><?=cms_h($tr('blocking'))?></summary><form method="post" action="/block-action.php" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?><label><?=cms_h($tr('peer'))?><input name="peer" required autocomplete="off"></label>
<button name="act" value="chat_block"><?=cms_h($tr('block'))?></button><button name="act" value="chat_unblock"><?=cms_h($tr('unblock'))?></button>
</form></details>
</nav><div class="cms-chat-conversation">
<?php if(!$chat): ?><p><?=cms_h($tr('choose'))?></p><?php else: ?>
<h3><?=cms_h($chat['title']!==''?$chat['title']:$tr($chat['kind']))?></h3>
<?php if($chat['state']==='invited'): ?>
<p><?=cms_h($tr('invited'))?></p><form method="post" action="/block-action.php" class="base-form"><?php require __DIR__.'/action-fields.php'; ?>
<input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>">
<button name="act" value="chat_accept"><?=cms_h($tr('accept'))?></button><button name="act" value="chat_decline"><?=cms_h($tr('decline'))?></button>
</form>
<?php else: ?>
<?php if($chat['kind']!=='ai'): ?><details><summary><?=cms_h($tr('participants'))?></summary>
<ul><?php foreach($m['people'] as $person): ?><li><?=cms_h($person['login'])?><?=($person['state']==='invited'?' · '.cms_h($tr('invited')):'')?></li><?php endforeach; ?></ul>
<?php if(in_array($chat['kind'],['group','mixed'],true)&&$chat['role']==='owner'): ?>
<form method="post" action="/block-action.php" class="base-form"><?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>">
<label><?=cms_h($tr('peer'))?><input name="peer" required autocomplete="off"></label>
<button name="act" value="chat_invite"><?=cms_h($tr('invite'))?></button><button name="act" value="chat_remove"><?=cms_h($tr('remove'))?></button></form>
<?php elseif(in_array($chat['kind'],['group','mixed'],true)): ?>
<form method="post" action="/block-action.php"><?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>"><button name="act" value="chat_claim"><?=cms_h($tr('claim'))?></button></form>
<?php endif; ?></details><?php endif; ?>
<form action="/block-action.php" method="post" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="act" value="chat_search"><input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>">
<label><?=cms_h($tr('search_messages'))?><input type="search" name="search_term" required autocomplete="off"></label>
<small><?=cms_h($tr('search_literal'))?></small><button><?=cms_h(cms_t('search'))?></button></form>
<?php foreach($m['items'] as $message): ?>
<article class="cms-chat-turn" id="chat-<?=cms_h($block['id'])?>-<?=cms_h($message['id'])?>" lang="<?=cms_h($message['locale'])?>">
<small><?=cms_h($message['kind']==='assistant'?$tr('ai'):($message['author']??$tr('deleted_account')))?> · <?=cms_h(gmdate('Y-m-d H:i',(int)$message['created_at']))?> UTC</small>
<?php if($message['quote_body']!==null): ?><blockquote class="cms-preserve"><small><?=cms_h($message['quote_kind']==='assistant'?$tr('ai'):($message['quote_author']??$tr('deleted_account')))?></small><p><?=cms_h($message['quote_body'])?></p></blockquote><?php endif; ?>
<p class="<?=$message['kind']==='assistant'?'cms-chat-answer':'cms-chat-question'?> cms-preserve"><?=cms_h($message['body'])?></p>
<?php if(in_array($message['job_status'],['pending','error'],true)): ?><small><?=cms_h($tr($message['job_status']==='pending'?'waiting':'failed'))?></small><?php endif; ?></article>
<?php endforeach; ?>
<?php require __DIR__.'/pagination.php'; ?>
<p><a href="<?=cms_h($m['refresh'])?>"><?=cms_h($tr('refresh'))?></a></p>
<?php if($m['items']): ?><form action="/block-action.php" method="post">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>">
<input type="hidden" name="through" value="<?=cms_h(end($m['items'])['id'])?>"><button name="act" value="chat_read"><?=cms_h($tr('mark_read'))?></button></form><?php endif; ?>
<?php if($m['send']&&($chat['kind']!=='ai'||$m['ready'])): ?>
<form action="/block-action.php" method="post" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="act" value="chat_send"><input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>"><input type="hidden" name="request_key" value="<?=cms_h($m['request_key'])?>">
<label><?=cms_h(cms_t('message'))?><textarea name="question" rows="4" required></textarea></label>
<?php if($m['items']): ?><label><?=cms_h($tr('quote'))?><select name="reply_to"><option value="">—</option><?php foreach($m['items'] as $message): ?><option value="<?=cms_h($message['id'])?>"><?=cms_h('#'.$message['id'].' · '.($message['author']??$tr($message['kind']==='assistant'?'ai':'deleted_account')))?></option><?php endforeach; ?></select></label><?php endif; ?>
<label><?=cms_h(cms_t('ai_language'))?><select name="language"><?php foreach($m['languages'] as $id=>$name): ?><option value="<?=cms_h($id)?>" <?=$id===$m['locale']?'selected':''?>><?=cms_h($name)?></option><?php endforeach; ?></select></label>
<?php if($chat['kind']==='mixed'&&$m['ready']): ?><label class="cms-check"><input name="ask_ai" type="checkbox" value="1"><?=cms_h($tr('ask_ai'))?></label>
<label class="cms-check"><input name="consent" type="checkbox" value="1"><?=cms_h($tr('mixed_consent'))?></label>
<?php elseif($chat['kind']==='ai'): ?><label class="cms-check"><input name="consent" type="checkbox" value="1" required><?=cms_h($tr('consent'))?></label><?php endif; ?>
<button><?=cms_h(cms_t('send'))?></button></form>
<?php elseif($chat['kind']==='ai'): ?><p><?=cms_h($tr('not_configured'))?></p><?php else: ?><p><?=cms_h($tr('waiting_peer'))?></p><?php endif; ?>
<?php if($chat['kind']==='ai'): ?><details><summary><?=cms_h($tr('clear'))?></summary><form method="post" action="/block-action.php" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>"><label class="cms-check"><input type="checkbox" name="confirm" value="1" required><?=cms_h($tr('confirm_clear'))?></label><button name="act" value="chat_clear"><?=cms_h(cms_t('delete'))?></button></form></details>
<?php else: ?><form method="post" action="/block-action.php"><?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>"><button name="act" value="chat_leave"><?=cms_h($tr('leave'))?></button></form><?php endif; ?>
<?php endif;endif; ?></div></div>
<?php endif; ?></section>
