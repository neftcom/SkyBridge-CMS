<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
$accessView=$act==='access';
$h='cms_h';
$decode=static fn($value)=>html_entity_decode((string)$value,ENT_QUOTES|ENT_HTML5,'UTF-8');
require_once DR.'/templates/base-minimal/components/field-control.php';
$select=static fn($name,$options,$value)=>cms_field_select($name,$options,(string)$value);
$input=static fn($name,$value,$type='text')=>'<input type="'.$h($type).'" name="'.$h($name).'" value="'.$h($value).'" required>';
$revision=sps_admin_settings_revision($Config);
$zones=['default'=>cms_t('settings_server')];
foreach (System::getTimeZones() as $zone) $zones[$zone]=$zone;
?>
<section class="content" aria-labelledby="settings-main-heading">
<h2 id="settings-main-heading" class="panel-sr-only"><?=cms_h(cms_t($accessView?'admin_login_settings':'settings'))?></h2>
<form method="post" action="setting.php" class="settings-fields">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="<?=$accessView?'addaccess':'addsetting'?>"><input type="hidden" name="settings_revision" value="<?=$h($revision)?>">
<div data-admin-workspace="<?=$accessView?'login':'general'?>" data-admin-label="<?=$h(cms_t('section_tabs'))?>">
<?php if(!$accessView): ?><section data-admin-pane="general" data-label="<?=$h(cms_t('settings'))?>" class="settings-grid">
<label><?=cms_h(cms_t('settings_site_title'))?> <?=$input('header',$decode($Config->header))?></label>
<label><?=cms_h(cms_t('settings_slogan'))?> <?=$input('slogan',$decode($Config->slogan))?></label>
<label><?=cms_h(cms_t('settings_timezone'))?> <?=$select('timeZone',$zones,$Config->timeZone)?><small><?=cms_h(cms_t('settings_site_time'))?> <?=$h(date('d.m.Y H:i'))?></small></label>
<label><?=cms_h(cms_t('settings_homepage'))?> <?=$input('indexPage',$Config->indexPage)?></label>
</section><?php else: ?><fieldset data-admin-pane="accounts" data-label="<?=$h(cms_t('accounts'))?>" class="settings-grid"><legend><?=cms_h(cms_t('accounts'))?></legend>
<label><?=cms_h(cms_t('settings_admin_email'))?> <input type="email" name="adminEmail" value="<?=$h($Config->adminEmail)?>" readonly><a href="/account.php?tab=security#account-email"><?=cms_h(cms_t('account_change_email'))?></a></label>
<label><?=cms_h(cms_t('settings_public_accounts'))?> <?=$select('publicAccounts',['1'=>cms_t('settings_allowed'),'0'=>cms_t('settings_disabled')],$Config->publicAccounts)?></label>
<label class="core-inline"><input type="hidden" name="userAvatarUpload" value="0"><input type="checkbox" name="userAvatarUpload" value="1" <?=in_array($Config->userAvatarUpload??0,[1,'1'],true)?'checked':''?>> <?=cms_h(cms_t('account_avatar_allow_upload'))?></label>
<label><?=cms_h(cms_t('settings_registration'))?> <?=$select('registration',['0'=>cms_t('settings_disabled'),'1'=>cms_t('settings_allowed')],$Config->registration)?></label>
</fieldset><fieldset data-admin-pane="password" data-label="<?=$h(cms_t('password'))?>" class="settings-grid"><legend><?=$h(cms_t('password'))?></legend>
<label><?=cms_h(cms_t('settings_password_reset'))?> <?=$select('userNewPassword',['0'=>cms_t('settings_disabled'),'1'=>cms_t('settings_allowed')],$Config->userNewPassword)?><small><?=cms_h(cms_t('settings_mail_help'))?></small></label>
<?php $passwordPolicy=cms_password_policy($Config);$complexities=array_map('cms_t',cms_password_policy_modes()); ?>
<label><?=cms_h(cms_t('password_policy_min'))?> <input type="number" name="userPasswordMin" min="12" max="4096" step="1" value="<?=$h($passwordPolicy['userPasswordMin'])?>" required></label>
<label><?=cms_h(cms_t('password_policy_complexity'))?> <?=$select('userPasswordComplexity',$complexities,$passwordPolicy['userPasswordComplexity'])?><small><?=cms_h(cms_t('password_policy_help'))?></small></label>
</fieldset><fieldset data-admin-pane="login" data-label="<?=$h(cms_t('admin_login_settings'))?>" class="settings-grid"><legend><?=cms_h(cms_t('admin_login_settings'))?></legend>
<label><?=cms_h(cms_t('settings_admin_login'))?> <?=$select('adminLoginMode',['auto'=>cms_t('settings_login_shared'),'hidden'=>cms_t('settings_login_hidden')],$Config->adminLoginMode)?></label>
<label><?=cms_h(cms_t('settings_private_address'))?> <input name="adminLoginSlug" id="admin-login-slug" value="<?=$h($Config->adminLoginSlug)?>" placeholder="login-…">
<small><?=cms_h(cms_t('settings_private_help'))?> <code>php system/cli/admin-login-path.php</code>.</small></label>
<button type="button" onclick="document.getElementById('admin-login-slug').value='login-'+Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('')"><?=cms_h(cms_t('settings_generate_address'))?></button>
<p><?=cms_h(cms_t('settings_current_login'))?> <code><?=$h(cms_login_owner_return($Config))?></code></p>
<label><?=cms_h(cms_t('settings_session'))?> <?=$select('timeAuth',['1800'=>cms_t('settings_session_30'),'10800'=>cms_t('settings_session_3h'),'86400'=>cms_t('settings_session_24h')],$Config->timeAuth)?><small><?=cms_h(cms_t('settings_session_help'))?></small></label>
</fieldset><section data-admin-pane="tokens" data-label="<?=$h(cms_t('settings_tokens'))?>" class="settings-grid">
<label><?=cms_h(cms_t('settings_salt'))?> <input type="password" name="ticketSalt" value="<?=$h($decode($Config->ticketSalt))?>" autocomplete="off"><small><?=cms_h(cms_t('settings_salt_help'))?></small></label>
</section><?php endif; ?>
<?php if(!$accessView): ?><section data-admin-pane="urls" data-label="<?=$h(cms_t('settings_urls'))?>" class="settings-grid">
<label><?=cms_h(cms_t('settings_id_separator'))?> <?=$select('spaceCharacter',['-'=>cms_t('settings_hyphen'),'_'=>cms_t('settings_underscore'),'.'=>cms_t('settings_dot')],$Config->spaceCharacter)?></label>
<label><?=cms_h(cms_t('settings_id_case'))?> <?=$select('idToLowerCase',['0'=>cms_t('settings_preserve_case'),'1'=>cms_t('settings_lower_case')],$Config->idToLowerCase)?></label>
<label><?=cms_h(cms_t('settings_slash'))?> <?=$select('slashRule',['1'=>cms_t('settings_no_slash'),'2'=>cms_t('settings_error404')],$Config->slashRule)?></label>
<label><?=cms_h(cms_t('settings_get'))?> <?=$select('uriRule',['1'=>cms_t('settings_allow'),'2'=>cms_t('settings_deny')],$Config->uriRule)?></label>
<label><?=cms_h(cms_t('settings_gzip'))?> <?=$select('gzip',['0'=>cms_t('settings_disabled'),'1'=>cms_t('enabled')],$Config->gzip)?></label>
<label><?=cms_h(cms_t('settings_protocol'))?> <?=$select('protocol',['https'=>'HTTPS','http'=>'HTTP'],$Config->protocol)?></label>
<label><?=cms_h(cms_t('settings_https_redirect'))?> <?=$select('httpsRule',['0'=>cms_t('settings_server_managed'),'1'=>cms_t('enabled')],$Config->httpsRule)?></label>
<label><?=cms_h(cms_t('settings_www_redirect'))?> <?=$select('wwwRule',['0'=>cms_t('settings_server_managed'),'1'=>cms_t('settings_www_remove')],$Config->wwwRule)?></label>
</section>
<section data-admin-pane="logs" data-label="<?=$h(cms_t('diagnostics'))?>" class="settings-grid">
<label><?=cms_h(cms_t('settings_php_log'))?> <?=$select('errorReporting',['0'=>cms_t('settings_log_normal'),'1'=>cms_t('settings_log_verbose')],$Config->errorReporting)?></label>
</section><?php endif; ?></div>
<div class="page-editor-toolbar"><button type="submit"<?=cms_admin_icon_control('save',cms_t('save'))?>><?=cms_admin_icon('save')?></button></div>
</form></section>
<?php if($accessView): ?>
<section class="content"><h2><?=$h(cms_t('admin_sessions_revoke_all'))?></h2>
<p><?=$h(cms_t('admin_sessions_revoke_help'))?></p>
<form method="post" action="out.php" class="settings-fields">
<?=sps_admin_csrf_input()?><input type="hidden" name="scope" value="all">
<label><?=$h(cms_t('account_current_password'))?> <input type="password" name="current_password" autocomplete="current-password" required></label>
<button type="submit"><?=$h(cms_t('admin_sessions_revoke_all'))?></button>
</form></section><?php endif; ?>

