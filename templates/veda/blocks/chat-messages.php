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
<?php if(!$guest&&($chat['kind']??null)==='ai'&&$message['kind']==='assistant'): foreach($message['blocks']??[] as $card): if(($card['origin']??null)!==($m['origin']??null)||!in_array($card['kind']??null,['references','details'],true))continue; ?>
<section class="cms-chat-card" aria-label="<?=cms_h($tr('reference_block'))?>">
<strong><?=cms_h($tr(match($card['source']){'search.evidence'=>'reference_search','public_addresses.page'=>'reference_catalog','content.placement.read'=>'reference_details'}))?></strong>
<small><?=cms_h($tr('reference_snapshot'))?></small>
<?php if($card['kind']==='references'): ?>
<ul><?php foreach($card['items'] as $item): ?><li><a href="<?=cms_h($item['url'])?>"><?=cms_h($item['title'])?></a></li><?php endforeach; ?></ul>
<?php else: foreach($card['items'] as $item): ?>
<div class="cms-chat-detail"><a href="<?=cms_h($item['url'])?>"><?=cms_h($item['title'])?></a>
<?php if($item['summary']!==''): ?><p class="cms-preserve"><?=cms_h($item['summary'])?></p><?php endif; ?>
<?php if($item['fields']): ?><dl><?php foreach($item['fields'] as $field): ?><dt><?=cms_h($field['label'])?></dt><dd class="cms-preserve"><?=cms_h($field['value'])?></dd><?php endforeach; ?></dl><?php endif; ?></div>
<?php endforeach;endif; ?>
<?php if($card['partial']): ?><small><?=cms_h($tr('reference_partial'))?></small><?php endif; ?>
</section><?php endforeach;endif; ?>
</div><?php if(in_array($message['job_status']??null,['pending','error'],true)): ?><small><?=cms_h($tr($message['job_status']==='pending'?'waiting':'failed'))?></small><?php endif; ?>
</article><?php endforeach; ?>
