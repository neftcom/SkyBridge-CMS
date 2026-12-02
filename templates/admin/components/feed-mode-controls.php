<?php require_once dirname(__DIR__,2).'/base-minimal/components/field-control.php'; ?>
<?php foreach($feedControls as $format=>$control): ?>
<label><?=cms_h($control['label'])?><?php if($control['blocked']): ?><span role="status"><?=cms_h(cms_t('blocked'))?></span><?php else: ?><?=cms_field_select($feedName.'['.$format.']',$control['options'],$control['mode'])?><?php endif; ?></label>
<?php endforeach; ?>
