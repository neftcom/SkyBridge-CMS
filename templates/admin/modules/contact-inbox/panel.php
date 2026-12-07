<?php
if(!defined('DR')||($status??'')!=='admin') {http_response_code(403);return;}
$t=static fn(string $key): string=>cms_mt('contact-inbox',$key);
?>
<div class="content">
<?php if($message!==''): ?><p role="status"><?=$h($message)?></p><?php endif; ?>
<?php if(in_array($view,['cfg','public-contacts'],true)): require __DIR__.'/settings.php'; ?>
<?php else: ?>
<?php if(!$page['total']): ?><p><?=$h($t('empty_inbox'))?></p><?php else: ?>
<nav aria-label="<?=$h($t('title'))?>">
<?php if($page['number']>1): ?><a href="<?=$h($base.'&p='.($page['number']-1))?>"><?=$h(cms_t('previous'))?></a> <?php endif; ?>
<span><?=$h($page['number'])?> / <?=$h($page['pages'])?> · <?=$h($page['total'])?></span>
<?php if($page['number']<$page['pages']): ?> <a href="<?=$h($base.'&p='.($page['number']+1))?>"><?=$h(cms_t('next'))?></a><?php endif; ?>
</nav>
<?php foreach($page['items'] as $item): $id=$item['id'];$r=$item['record'];
if($r===null): ?><p role="alert"><?=$h(sprintf($t('read_failed'),$id))?></p><?php continue;endif;
$actionUrl=$base.'&p='.$page['number'];
$hidden=$csrf.'<input type="hidden" name="id" value="'.$h($id).'"><input type="hidden" name="delivery_revision" value="'.$h($item['revision']).'">';
?>
<section><pre><?=$h($r['body'])?></pre>
<?php $verified=($item['intake_phase']??null)==='accepted';if(!$verified): ?><p role="alert"><?=$h($t('intake_unverified'))?></p><?php endif; ?>
<?php foreach($r['targets'] as $key=>$target):
$blocked=$target['state']!=='sent'&&!sps_contact_recipient_allowed($cfg,$key,$target['to']); ?>
<p><?=$h($labels[$key])?> · <?=$h($target['to'])?> · <?=$h($states[$target['state']])?></p>
<?php if($blocked): ?><p role="status"><?=$h($t('recipient_revoked'))?></p><?php endif; ?>
<?php if($verified&&$target['state']==='sending'): ?><form method="post" action="<?=$h($actionUrl)?>"><?=$hidden?><input type="hidden" name="channel" value="<?=$h($key)?>">
<p><?=$h(sprintf($t('reconcile_part'),1+$target['next']))?></p>
<button name="action" value="found"><?=$h($t('received'))?></button> <button name="action" value="missing"><?=$h($t('resend_missing'))?></button>
</form><?php endif; endforeach; ?>
<form method="post" action="<?=$h($actionUrl)?>"><?=$hidden?><?php if($verified): ?><button name="action" value="retry"><?=$h($t('retry_undelivered'))?></button> <?php endif; ?><button name="handled" value="<?=$h($id)?>"><?=$h($t('delete_handled'))?></button></form>
</section>
<?php endforeach;endif;endif; ?>
</div>
