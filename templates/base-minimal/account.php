<?php
base_minimal_head($Config,$vm['title'],'',null,true);
base_minimal_header($Config,$page);
?>
<main class="base-frame base-main" id="main">
<h1><?=cms_h($vm['title'])?></h1>
<?php if($vm['notice']!==''): ?><p role="<?=$vm['error']?'alert':'status'?>"><?=cms_h($vm['notice'])?></p><?php endif; ?>
<?php if($vm['authorized']): ?>
<p><?=cms_h($vm['login'])?></p><form method="post" action="/account.php">
<input type="hidden" name="act" value="logout"><input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>"><button><?=cms_h(cms_t('logout'))?></button></form>
<?php if($vm['management']!==null) require __DIR__.'/content-management.php'; ?>
<?php if($vm['personal']!==null) require __DIR__.'/personal-files.php'; ?>
<?php else: ?>
<form class="base-form" method="post" action="/account.php" style="max-width:28rem">
<input type="hidden" name="act" value="login"><input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>">
<label><?=cms_h(cms_t('username'))?><input name="login" autocomplete="username" required></label>
<label><?=cms_h(cms_t('password'))?><input type="password" name="password" autocomplete="current-password" required></label>
<?php if($vm['owner_login']??false): ?><label><?=cms_h(cms_t('login_factor_optional'))?><input name="factor_code" autocomplete="one-time-code"></label><?php endif; ?>
<button><?=cms_h(cms_t('login'))?></button><?php if($vm['owner_login']??false): ?><a href="/vid/newpassword.php"><?=cms_h(cms_t('login_recovery'))?></a><?php endif; ?></form>
<?php foreach(['register'=>'account_register','reset'=>'account_reset'] as $purpose=>$label): if(empty($vm[$purpose])) continue; ?>
<details<?=str_starts_with($vm['challenge_action']??'',$purpose.'_')?' open':''?>>
<summary><?=cms_h(cms_t($label))?></summary>
<form class="base-form" method="post" action="/account.php">
<input type="hidden" name="act" value="<?=$purpose?>_request"><input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>">
<label><?=cms_h(cms_t('email'))?><input type="email" name="email" autocomplete="email" maxlength="254" required></label>
<button><?=cms_h(cms_t('account_request_code'))?></button></form>
<form class="base-form" method="post" action="/account.php">
<input type="hidden" name="act" value="<?=$purpose?>_finish"><input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>">
<label><?=cms_h(cms_t('email'))?><input type="email" name="email" autocomplete="email" maxlength="254" required></label>
<label><?=cms_h(cms_t('account_email_code'))?><input name="code" autocomplete="one-time-code" spellcheck="false" maxlength="64" required></label>
<?php if($purpose==='register'): ?><label><?=cms_h(cms_t('username'))?><input name="login" maxlength="35" autocomplete="username" required></label><?php endif; ?>
<label><?=cms_h(cms_t('password'))?><input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="4096" required></label>
<label><?=cms_h(cms_t('confirm_password'))?><input type="password" name="confirm" autocomplete="new-password" minlength="12" maxlength="4096" required></label>
<button><?=cms_h(cms_t($label))?></button></form></details>
<?php endforeach; ?>
<?php endif; ?>
</main>
<?php base_minimal_footer($Config); ?>
