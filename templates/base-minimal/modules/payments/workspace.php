<?php
$m=$block['data'];$form=$m['form'];$h='cms_h';$t=static fn(string $k): string=>cms_h(cms_mt('payments',$k,$k));
?>
<p><?=$t('help')?></p>
<?php if(!$form['allowed']): ?><p><?=$t('denied')?></p>
<?php else: ?>
<?php if(!$m['items']): ?><p><?=$t('empty')?></p><?php endif; ?>
<?php foreach($m['items'] as $row): ?>
<article><h3><?=$h($row['title'])?></h3>
<p><strong><?=$h($row['price'].' '.$row['currency'])?></strong> · <?=$t('mode.'.$row['access_mode'])?></p>
<p><?=$t('duration_seconds')?>: <?=$h($row['duration_seconds'])?> · <?=$t('units')?>: <?=$h($row['units'])?></p>
<?php if($m['view']==='catalog'): ?>
<form method="post" action="/block-action.php" class="base-form">
<?php require dirname(__DIR__,2).'/blocks/action-fields.php'; ?>
<input type="hidden" name="act" value="payments_create">
<?php foreach(['service_id','revision','quote_sha256','request_key'] as $key): ?><input type="hidden" name="<?=$h($key)?>" value="<?=$h($row[$key])?>"><?php endforeach; ?>
<label class="cms-check"><input type="checkbox" name="confirm" value="1" required><?=$t('confirm_order')?></label><button><?=$t('create_order')?></button>
</form>
<?php else: ?>
<p><?=$h($row['order_id'])?> · <?=$t('state.'.$row['state'])?> · <?=$h(gmdate('Y-m-d H:i:s',(int)$row['created_at']))?> UTC</p>
<?php if($row['state']==='unpaid'): ?><form method="post" action="/block-action.php" class="base-form">
<?php require dirname(__DIR__,2).'/blocks/action-fields.php'; ?>
<input type="hidden" name="act" value="payments_cancel"><input type="hidden" name="order_id" value="<?=$h($row['order_id'])?>">
<label class="cms-check"><input type="checkbox" name="confirm" value="1" required><?=$t('cancel_order')?></label><button><?=$t('cancel_order')?></button></form><?php endif; ?>
<?php endif; ?>
</article>
<?php endforeach; endif; ?>
