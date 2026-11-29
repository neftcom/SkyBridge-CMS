<?php
$label=static fn($kind,$author)=>match($kind) {
    'assistant'=>$tr('ai'),'guest'=>$tr('guest'),'duty'=>$tr('duty'),default=>$author??$tr('deleted_account')
};
foreach($m['items'] as $message):
    $mine=$guest?$message['kind']==='guest':($support?$message['kind']==='duty':
        ($message['kind']==='user'&&(int)($message['sender_id']??0)===(int)$m['actor']));
?>
<article class="cms-chat-turn <?=$mine?'cms-chat-mine':'cms-chat-other'?>" id="chat-<?=cms_h($block['id'])?>-<?=cms_h($message['id'])?>" lang="<?=cms_h($message['locale'])?>">
<small><?=cms_h($label($message['kind'],$message['author']??null))?> · <?=cms_h(gmdate('Y-m-d H:i',(int)$message['created_at']))?> UTC</small>
<div class="cms-chat-bubble">
<?php if(($message['quote_body']??null)!==null): ?><blockquote class="cms-preserve"><small><?=cms_h($label($message['quote_kind'],$message['quote_author']??null))?></small><p><?=cms_h($message['quote_body'])?></p></blockquote><?php endif; ?>
<p class="cms-preserve"><?=cms_h($message['body'])?></p>
</div><?php if(in_array($message['job_status']??null,['pending','error'],true)): ?><small><?=cms_h($tr($message['job_status']==='pending'?'waiting':'failed'))?></small><?php endif; ?>
</article><?php endforeach; ?>
