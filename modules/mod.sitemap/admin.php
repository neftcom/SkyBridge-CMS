<?php
// The module owns its XML endpoint and HTML block; public address inclusion
// is a shared core policy, not a second settings store.
if (!defined('DR')||($status??'')!=='admin'||!Module::enabled('mod.sitemap')) {http_response_code(403);return;}
require_once DR.'/system/core/admin-discovery.php';
require_once DR.'/templates/admin/components/copy-address.php';
$origins=cms_admin_discovery_model(cms_db(),'public_addresses')['origins'];
?>
<section class="content">
<p><?=cms_h(cms_mt('mod.sitemap','description'))?></p>
<?php foreach($origins as $origin): ?><div class="admin-address-row"><strong><?=cms_h($origin)?></strong><?php cms_admin_copy_address($origin.'/sitemap.xml'); ?></div><?php endforeach; ?>
<p><?=cms_h(cms_t('public_addresses_help'))?></p>
<p><a href="core.php?view=public_addresses"><?=cms_h(cms_t('public_addresses'))?></a> · <a href="core.php?view=blocks"><?=cms_h(cms_t('blocks'))?></a></p>
</section>
