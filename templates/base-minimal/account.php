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
<?php endif; ?>
</main>
<?php base_minimal_footer($Config); ?>
