<?php $input=$m['form_input']??null; ?>
<section class="cms-block<?=($block['display_variant']??null)==='compact'?' cms-density-compact':''?>" id="block-<?=cms_h($block['id'])?>" data-content-view="form">
<h2><?=cms_h($m['title'])?></h2>
<?php if(!empty($m['notice'])): ?><p role="status"><?=cms_h($m['notice'])?></p><?php endif; ?>
<?php if($input===null): ?>
<?php if(!empty($m['login'])): ?><p><a href="<?=cms_h($m['login'])?>"><?=cms_h(cms_t('signin_required'))?></a></p>
<?php else: ?><p><?=cms_h(cms_t('unavailable'))?></p><?php endif; ?>
<?php else: ?>
<form action="/block-action.php" method="post" class="base-form">
<input type="hidden" name="act" value="form_submit">
<input type="hidden" name="block_id" value="<?=cms_h($input['id'])?>">
<input type="hidden" name="block_revision" value="<?=cms_h($input['revision'])?>">
<input type="hidden" name="type_revision" value="<?=cms_h($input['schema'])?>">
<input type="hidden" name="csrf" value="<?=cms_h($input['csrf'])?>">
<input type="hidden" name="ui_language" value="<?=cms_h($input['lang'])?>">
<?php if($input['checks']!==''): ?><details><summary><?=cms_h(cms_t('form_checks'))?></summary><p class="cms-preserve"><?=cms_h($input['checks'])?></p></details><?php endif; ?>
<?php $fields=$input['fields'];require dirname(__DIR__,2).'/components/typed-form-fields.php'; ?>
<?php if(!empty($input['public_links'])): ?><nav aria-label="<?=cms_h(cms_t('contact_public_tab'))?>"><?php foreach($input['public_links'] as $key=>$href): ?><a href="<?=cms_h($href)?>"><?=cms_h($input['channels'][$key])?></a> <?php endforeach; ?></nav><?php endif; ?>
<?php if($input['channels']): ?>
<label><?=cms_h(cms_t('form_channel'))?><select name="delivery_channel" required>
<?php foreach($input['channels'] as $channel=>$label): ?><option value="<?=cms_h($channel)?>"><?=cms_h($label)?></option><?php endforeach; ?>
</select></label>
<label><input type="checkbox" name="delivery_consent" value="1" required> <?=cms_h(cms_t('form_delivery_consent'))?></label>
<?php endif; ?>
<input type="hidden" name="complete" value="1">
<button type="submit"><?=cms_h(cms_t('send'))?></button>
</form>
<?php endif; ?>
</section>
