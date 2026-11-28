<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once DR.'/modules/contact-inbox/form.php';
$channels=[];$token='';
if (HTTPS&&Module::enabled('contact-inbox')) {
    try {
        $channels=sps_contact_channels(sps_contact_public_settings());
        if ($channels) $token=cms_form_csrf_issue('contact:'.$page->uid);
    } catch(Throwable) {$channels=[];}
}
?>
<section class="base-contact"><h2><?=cms_h(cms_mt('contact-inbox','feedback'))?></h2>
<?php if(!$channels): ?><p><?=cms_h(cms_mt('contact-inbox','no_channels'))?></p><?php else: ?>
<form action="/modules/contact-inbox/send.php" method="post" class="base-form">
<input type="hidden" name="page_uid" value="<?=cms_h($page->uid)?>">
<input type="hidden" name="csrf" value="<?=cms_h($token)?>">
<?php $fields=cms_contact_form_fields($channels);require DR.'/templates/components/typed-form-fields.php'; ?>
<button><?=cms_h(cms_mt('contact-inbox','send'))?></button></form>
<?php endif; ?></section>
