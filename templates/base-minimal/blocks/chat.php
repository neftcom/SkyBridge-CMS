<?php $compact=($block['display_variant']??'')==='compact';$m=$block['data'];$form=$m['form'];$tr=static fn($k)=>cms_mt('ai-chat',$k);
$guest=($m['audience']??'registered')==='guest';$chat=$m['selected']??null;$support=!$guest&&($chat['kind']??'')==='support'; ?>
<section class="cms-block cms-chat" id="block-<?=cms_h($block['id'])?>">
<h2><?=cms_theme_module_feature($block,'title')?></h2>
<?php if($m['notice']!==''): ?><p role="status"><?=cms_theme_module_feature($block,'notice')?></p><?php endif; ?>
<?php if(!$form['allowed']): ?><?php if(!empty($m['login'])): ?><p><a href="<?=cms_h($m['login'])?>"><?=cms_h(cms_t('signin_required'))?></a></p><?php else: ?><p><?=cms_h(cms_t('unavailable'))?></p><?php endif; ?>
<?php else: ?>
<div class="cms-chat-layout <?=$compact?'cms-chat-compact ':''?><?=$guest?'cms-chat-two':'cms-chat-three'?>" data-chat-audience="<?=$guest?'guest':'registered'?>" data-chat-latest="<?=($m['number']??1)===1?'1':'0'?>">
<?php if(!$guest): ?>
<?php if($compact): ?><details class="cms-chat-inbox"<?=$chat?'':' open'?>><summary><?=cms_h($tr('conversations'))?></summary><?php endif; ?>
<nav aria-label="<?=cms_h($tr('conversations'))?>" class="cms-chat-list">
<?php if(!$compact): ?><h3><?=cms_h($tr('conversations'))?></h3><?php endif; ?>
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
</nav><?php if($compact): ?></details><?php endif;endif; ?>
<div class="cms-chat-history" role="region" aria-label="<?=cms_h($tr('history'))?>" tabindex="0">
<?php if(!$chat): ?><p><?=cms_h($tr('choose'))?></p><?php else: ?>
<header class="cms-chat-header"><div><h3><?=cms_h($chat['title']!==''?$chat['title']:$tr($chat['kind']))?></h3>
<?php if($guest): ?><small><?=cms_h($tr('guest_privacy'))?></small><?php endif; ?></div>
<?php if($chat['state']==='active'): ?><a href="<?=cms_h($m['refresh'])?>"><?=cms_h($tr('refresh'))?></a><?php endif; ?></header>
<?php if($chat['state']==='invited'): ?>
<p><?=cms_h($tr('invited'))?></p><form method="post" action="/block-action.php" class="base-form"><?php require __DIR__.'/action-fields.php'; ?>
<input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>">
<button name="act" value="chat_accept"><?=cms_h($tr('accept'))?></button><button name="act" value="chat_decline"><?=cms_h($tr('decline'))?></button>
</form>
<?php else: ?>
<?php if(!$guest&&!$support): ?><details class="cms-chat-tools"><summary><?=cms_h($tr('conversation_tools'))?></summary>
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
<?php if($m['items']): ?><form action="/block-action.php" method="post">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>">
<input type="hidden" name="through" value="<?=cms_h(end($m['items'])['id'])?>"><button name="act" value="chat_read"><?=cms_h($tr('mark_read'))?></button></form><?php endif; ?>
<?php if($chat['kind']==='ai'): ?><details><summary><?=cms_h($tr('clear'))?></summary><form method="post" action="/block-action.php" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>"><label class="cms-check"><input type="checkbox" name="confirm" value="1" required><?=cms_h($tr('confirm_clear'))?></label><button name="act" value="chat_clear"><?=cms_h(cms_t('delete'))?></button></form></details>
<?php else: ?><form method="post" action="/block-action.php"><?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>"><button name="act" value="chat_leave"><?=cms_h($tr('leave'))?></button></form><?php endif; ?>
</details>
<?php elseif($support): ?><div class="cms-chat-tools"><?php if($m['items']): ?><form action="/block-action.php" method="post">
<?php require __DIR__.'/action-fields.php'; ?><input type="hidden" name="chat_id" value="<?=cms_h($chat['chat_id'])?>">
<input type="hidden" name="through" value="<?=cms_h(end($m['items'])['id'])?>"><button name="act" value="support_read"><?=cms_h($tr('mark_read'))?></button></form><?php endif; ?></div><?php else: ?>
<details class="cms-chat-tools"><summary><?=cms_h($tr('clear'))?></summary><form method="post" action="/block-action.php" class="base-form">
<?php require __DIR__.'/action-fields.php'; ?><label class="cms-check"><input type="checkbox" name="confirm" value="1" required><?=cms_h($tr('confirm_clear'))?></label>
<button name="act" value="guest_chat_clear"><?=cms_h(cms_t('delete'))?></button></form></details>
<?php endif; ?>
<?=cms_theme_module_feature($block,'history')?>
<?=cms_theme_module_feature($block,'pagination')?>
<?php endif;endif; ?></div>
<div class="cms-chat-composer" role="region" aria-label="<?=cms_h($tr('compose'))?>">
<?php if($chat&&$chat['state']==='active'): ?><?=cms_theme_module_feature($block,'compose')?><?php else: ?><small><?=cms_h($tr('choose'))?></small><?php endif; ?>
</div></div>
<?php endif; ?></section>
<?php if($form['allowed']): ?><script type="module" src="/templates/<?=cms_h(basename(dirname(__DIR__)))?>/chat.js?v=2"></script><?php endif; ?>
