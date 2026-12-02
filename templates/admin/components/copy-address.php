<?php
function cms_admin_copy_address(string $url): void { ?>
<div class="admin-copy-address" data-copy-address>
<input type="url" aria-label="<?=cms_h(cms_t('structure_address'))?>" readonly value="<?=cms_h($url)?>">
<button type="button"<?=cms_admin_icon_control('copy',cms_t('admin_icon_copy'))?> data-copy-url data-success="<?=cms_h(cms_t('admin_copied'))?>" data-failure="<?=cms_h(cms_t('admin_copy_manual'))?>"><?=cms_admin_icon('copy')?></button>
<a<?=cms_admin_icon_control('external',cms_t('site_link'))?> href="<?=cms_h($url)?>" target="_blank" rel="noopener noreferrer"><?=cms_admin_icon('external')?></a>
<span role="status" aria-live="polite" class="admin-copy-status"></span></div>
<?php }