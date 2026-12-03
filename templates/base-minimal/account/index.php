<?php require_once dirname(__DIR__).'/components/field-control.php'; ?>
<?php
base_minimal_head($Config,$vm['title'],'',null,true);
base_minimal_header($Config,$page);
?>
<main class="base-frame base-main" id="main">
<h1><?=cms_h($vm['title'])?></h1>
<?php if($vm['notice']!==''): ?><p role="<?=$vm['error']?'alert':'status'?>"><?=cms_h($vm['notice'])?></p><?php endif; ?>
<?php if($vm['authorized']): ?>
<?php $tabs=['profile'=>'account_profile','preferences'=>'settings','security'=>'account_security'];
if(!$vm['owner']) $tabs+=['structures'=>'account_structures','files'=>'j0524']; ?>
<nav class="base-account-tabs" aria-label="<?=cms_h(cms_t('account'))?>">
<?php foreach($tabs as $key=>$label): ?><a href="<?=cms_h(cms_local_path('/account.php?tab='.$key))?>"<?=$key===$vm['tab']?' aria-current="page"':''?>><?=cms_h(cms_t($label))?></a><?php endforeach; ?>
</nav>
<?php if($vm['profile']!==null&&in_array($vm['tab'],['profile','preferences','security'],true)): $profile=$vm['profile']; ?>
<section class="base-account-card">
<?php if($vm['tab']==='profile'): ?>
<h2><?=cms_h(cms_t('account_profile'))?></h2>
<dl><dt><?=cms_h(cms_t('username'))?></dt><dd><?=cms_h($profile['login'])?></dd>
<dt><?=cms_h(cms_t('email'))?></dt><dd><?=cms_h($profile['email'])?></dd></dl>
<form class="base-form" method="post" action="/account.php?tab=profile">
<?=cms_field_hidden(['act'=>'account_profile','csrf'=>$vm['csrf'],'revision'=>$profile['revision']])?>
<label><?=cms_h(cms_t('account_birthday'))?><input type="date" name="birthday" max="<?=gmdate('Y-m-d')?>" value="<?=cms_h($profile['birthday'])?>"></label>
<label><?=cms_h(cms_t('account_about'))?><textarea name="about" rows="5" maxlength="4096"><?=cms_h($profile['about'])?></textarea></label>
<button><?=cms_h(cms_t('save'))?></button></form>
<?php elseif($vm['tab']==='preferences'): ?>
<h2><?=cms_h(cms_t('settings'))?></h2>
<form class="base-form" method="post" action="/account.php?tab=preferences">
<?=cms_field_hidden(['act'=>'account_preferences','csrf'=>$vm['csrf'],'revision'=>$profile['revision']])?>
<label><?=cms_h(cms_t('language'))?><select name="ui_language" required><?php foreach(cms_ui_languages() as $code=>$name): ?><option value="<?=cms_h($code)?>"<?=($profile['language']?:cms_ui_locale())===$code?' selected':''?>><?=cms_h($name)?></option><?php endforeach; ?></select></label>
<button><?=cms_h(cms_t('save'))?></button></form>
<?php else: ?>
<h2><?=cms_h(cms_t('account_change_password'))?></h2>
<form class="base-form" method="post" action="/account.php?tab=security">
<?=cms_field_hidden(['act'=>'account_password','csrf'=>$vm['csrf'],'revision'=>$profile['revision']])?>
<label><?=cms_h(cms_t('account_current_password'))?><input type="password" name="current_password" autocomplete="current-password" maxlength="4096" required></label>
<label><?=cms_h(cms_t('account_new_password'))?><input type="password" name="new_password" autocomplete="new-password" minlength="12" maxlength="4096" required></label>
<label><?=cms_h(cms_t('confirm_password'))?><input type="password" name="confirm_password" autocomplete="new-password" minlength="12" maxlength="4096" required></label>
<p><?=cms_h(cms_t('account_password_rules'))?></p>
<button><?=cms_h(cms_t('save'))?></button></form>
<?php if($vm['owner']): ?><p><a href="/vid/setting.php?act=factor"><?=cms_h(cms_t('admin_factor'))?></a> · <a href="/vid/newpassword.php"><?=cms_h(cms_t('account_reset'))?></a></p><?php endif; ?>
<?php endif; ?>
</section>
<?php elseif(!$vm['owner']&&$vm['tab']==='structures'): ?>
<section aria-labelledby="account-structures"><h2 id="account-structures"><?=cms_h(cms_t('account_structures'))?></h2>
<?php if(!$vm['structures']): ?><p><?=cms_h(cms_t('account_no_structures'))?></p><?php else: ?>
<ul><?php foreach($vm['structures'] as $structure): ?><li><a href="<?=cms_h($structure['url'])?>"><?=cms_h($structure['title'])?></a></li><?php endforeach; ?></ul>
<?php endif; ?></section>
<?php if($vm['management']!==null) require __DIR__.'/content-management.php'; ?>
<?php elseif(!$vm['owner']&&$vm['tab']==='files'): ?>
<?php if($vm['personal']!==null): require __DIR__.'/personal-files.php';else: ?><p><?=cms_h(cms_t('unavailable'))?></p><?php endif; ?>
<?php endif; ?>
<?php else: ?>
<form class="base-form" method="post" action="/account.php" style="max-width:28rem">
<?=cms_field_hidden(['act'=>'login','csrf'=>$vm['csrf']])?>
<label><?=cms_h(cms_t('j0387'))?><input name="login" autocomplete="username" required></label>
<label><?=cms_h(cms_t('j0386'))?><input type="password" name="password" autocomplete="current-password" required></label>
<?php if($vm['owner_login']??false): ?><label><?=cms_h(cms_t('j0062'))?><input name="factor_code" autocomplete="one-time-code"></label><?php endif; ?>
<button><?=cms_h(cms_t('j0383'))?></button><?php if($vm['owner_login']??false): ?><a href="/vid/newpassword.php"><?=cms_h(cms_t('j0063'))?></a><?php endif; ?></form>
<?php foreach(['register'=>'account_register','reset'=>'account_reset'] as $purpose=>$label): if(empty($vm[$purpose])) continue; ?>
<details id="account-<?=$purpose?>"<?=str_starts_with($vm['challenge_action']??'',$purpose.'_')?' open':''?>>
<summary><?=cms_h(cms_t($label))?></summary>
<form class="base-form" method="post" action="/account.php">
<input type="hidden" name="act" value="<?=$purpose?>_request"><input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>">
<label><?=cms_h(cms_t('j0447'))?><input type="email" name="email" autocomplete="email" maxlength="254" required></label>
<button><?=cms_h(cms_t('j0041'))?></button></form>
<form class="base-form" method="post" action="/account.php">
<input type="hidden" name="act" value="<?=$purpose?>_finish"><input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>">
<label><?=cms_h(cms_t('j0447'))?><input type="email" name="email" autocomplete="email" maxlength="254" required></label>
<label><?=cms_h(cms_t('j0042'))?><input name="code" autocomplete="one-time-code" spellcheck="false" maxlength="64" required></label>
<?php if($purpose==='register'): ?><label><?=cms_h(cms_t('j0387'))?><input name="login" maxlength="35" autocomplete="username" required></label><?php endif; ?>
<label><?=cms_h(cms_t('j0386'))?><input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="4096" required></label>
<label><?=cms_h(cms_t('j0537'))?><input type="password" name="confirm" autocomplete="new-password" minlength="12" maxlength="4096" required></label>
<button><?=cms_h(cms_t($label))?></button></form></details>
<?php endforeach; ?>
<?php endif; ?>
</main>
<?php base_minimal_footer($Config); ?>
