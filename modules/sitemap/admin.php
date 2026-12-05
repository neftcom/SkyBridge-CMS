<?php
// The module owns its XML endpoint and HTML block; public address inclusion
// is a shared core policy, not a second settings store.
if (!defined('DR')||($status??'')!=='admin'||!Module::enabled('sitemap')) {http_response_code(403);return;}
require_once __DIR__.'/sitemap.php';
require_once DR.'/templates/admin/components/copy-address.php';
$db=cms_db();
$origins=array_values(array_unique([cms_primary_origin(),...$db->query('SELECT origin FROM core_site_hosts ORDER BY origin')->fetchAll(PDO::FETCH_COLUMN)]));
$report=null;$failure=false;
if (($_GET['check']??null)==='1') {
    try {
        $read=static fn(PDO $db)=>cms_sitemap_report(cms_public_address_rows(),cms_current_origin().cms_local_path('/sitemap.xml'));
        $report=$db->inTransaction()?$read($db):cms_transaction($db,$read);
    } catch(Throwable $e) {$failure=true;error_log('CMS: sitemap review unavailable: '.get_class($e));}
}
?>
<section class="content">
<p><?=cms_h(cms_mt('sitemap','description'))?></p>
<nav class="panel-subtabs"><a href="<?=cms_h(sps_admin_module_url('sitemap'))?>" <?=($_GET['check']??null)!=='1'?'aria-current="page"':''?>><?=cms_h(cms_t('settings'))?></a><a href="<?=cms_h(sps_admin_module_url('sitemap').'&check=1')?>" <?=($_GET['check']??null)==='1'?'aria-current="page"':''?>><?=cms_h(cms_t('settings_check'))?></a></nav>
<?php if($failure): ?><p role="alert"><?=cms_h(cms_mt('sitemap','check_unavailable'))?></p><?php endif; ?>
<?php if($report!==null): ?>
<h3><?=cms_h(cms_current_origin())?></h3>
<div class="core-grid">
<p><strong><?=$report['total']?></strong> · <?=cms_h(cms_mt('sitemap','url_count'))?></p>
<p><strong><?=$report['children']?></strong> · <?=cms_h(cms_mt('sitemap','child_count'))?></p>
<p><strong><?=$report['parts']?></strong> · <?=cms_h(cms_mt('sitemap','part_count'))?></p>
<p><strong><?=$report['bytes']?></strong> · <?=cms_h(cms_mt('sitemap','document_bytes'))?></p>
</div>
<p><?=cms_h(cms_mt('sitemap','xml_result'))?>: <?=cms_h($report['xml']==='ok'?cms_t('yes'):($report['xml']==='error'?cms_t('no'):cms_mt('sitemap','check_unavailable')))?></p>
<p><a href="<?=cms_h(cms_current_origin().cms_local_path('/sitemap.xml'))?>"><?=cms_h(cms_mt('sitemap','open_document'))?></a></p>
<?php endif; ?>
<p><?=cms_h(cms_mt('sitemap','check_help'))?></p>
<?php foreach($origins as $origin): ?><div class="admin-address-row"><strong><?=cms_h($origin)?></strong><?php cms_admin_copy_address($origin.'/sitemap.xml'); ?></div><?php endforeach; ?>
<p><?=cms_h(cms_t('public_addresses_help'))?></p>
<p><a href="core.php?view=public_addresses"><?=cms_h(cms_t('public_addresses'))?></a> · <a href="core.php?view=blocks"><?=cms_h(cms_t('blocks'))?></a></p>
</section>
