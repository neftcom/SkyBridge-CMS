<?php
// Each submission carries one explicit intent; replay of the same form
// uses the same durable request ID even if the socket reply was lost.
?>
<form method="post" action="<?=cms_h(sps_update_centre_url($cataloguePage,$historyPage))?>" class="core-field-form">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="request_id" value="<?=cms_h(bin2hex(random_bytes(16)))?>">
<input type="hidden" name="offer_sha256" value="<?=cms_h($row['offer_sha256'])?>">
<?php if($prepare): ?>
<input type="hidden" name="family" value="<?=cms_h($row['family'])?>">
<input type="hidden" name="component" value="<?=cms_h($row['component'])?>">
<?php else: ?>
<input type="hidden" name="package_operation" value="<?=cms_h($row['operation'])?>">
<?php endif; ?>
<label><?=$t('password')?> <input type="password" name="password" autocomplete="current-password" required></label>
<button name="operation" value="<?=$prepare?'package-prepare':'package-apply'?>"><?=$t($prepare?'up_vendor_prepare_action':'mt_apply')?></button>
</form>
