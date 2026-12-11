<?php require_once dirname(__DIR__).'/components/field-control.php';require_once dirname(__DIR__,3).'/system/core/password-policy.php';$passwordPolicy=cms_password_policy($Config); ?>
<?php
base_minimal_head($Config,$vm['title'],'',null,true);
$shell=$vm['shell_surfaces']??[];$currentLabel=null;
base_minimal_header($Config,$page,$currentLabel,null,$shell);
base_minimal_surface_layout_start($shell);
?>
<main class="base-frame base-main base-account-main" id="main">
<h1><?=cms_h($vm['title'])?></h1>
<?php if($vm['notice']!==''): ?><p role="<?=$vm['error']?'alert':'status'?>"><?=cms_h($vm['notice'])?></p><?php endif; ?>
<?php if($vm['authorized']): ?>
<?php $tabs=['profile'=>'account_profile','preferences'=>'settings','security'=>'account_security','chat'=>'chat'];
if(!$vm['owner']) $tabs+=['structures'=>'account_structures','files'=>'j0524','projects'=>'project_groups','native'=>'native_devices']; ?>
<nav class="sps-tabs base-account-tabs" aria-label="<?=cms_h(cms_t('account'))?>">
<?php foreach($tabs as $key=>$label): ?><a href="<?=cms_h(cms_ui_path('/account.php?tab='.$key))?>"<?=$key===$vm['tab']?' aria-current="page"':''?>><?=cms_h(cms_t($label))?></a><?php endforeach; ?>
<?php foreach($vm['module_tabs']??[] as $entry): ?><a data-account-module="<?=cms_h($entry['module'])?>" href="<?=cms_h($entry['href'])?>"<?=($vm['module_id']??null)===$entry['module']?' aria-current="page"':''?>><?=cms_h($entry['title'])?></a><?php endforeach; ?>
</nav>
<?php if($vm['profile']!==null&&in_array($vm['tab'],['profile','preferences','security'],true)): $profile=$vm['profile']; ?>
<section class="base-account-card" aria-label="<?=cms_h(cms_t($tabs[$vm['tab']]))?>">
<?php if($vm['tab']==='profile'): ?>
<div class="base-account-avatar-row">
<img class="base-account-avatar" src="/account.php?avatar=1&amp;r=<?=$profile['revision']?>" alt="<?=cms_h(cms_t('account_avatar'))?>">
<div>
<?php if($vm['avatar_upload']): ?><form class="base-form base-account-form" method="post" action="<?=cms_h(cms_ui_path('/account.php?tab=profile'))?>" enctype="multipart/form-data">
<?=cms_field_hidden(['act'=>'account_avatar','csrf'=>$vm['csrf'],'revision'=>$profile['revision']])?>
<label><?=cms_h(cms_t('account_avatar'))?><input type="file" name="avatar" accept="image/png,image/jpeg,image/webp,image/gif" required></label>
<button><?=cms_h(cms_t('account_avatar_save'))?></button></form>
<?php else: ?><p class="base-account-note"><?=cms_h(cms_t('upload_disabled'))?></p><?php endif; ?>
<?php if($profile['has_avatar']): ?><form method="post" action="<?=cms_h(cms_ui_path('/account.php?tab=profile'))?>" class="base-account-avatar-remove"><?=cms_field_hidden(['act'=>'account_avatar_remove','csrf'=>$vm['csrf'],'revision'=>$profile['revision']])?><button><?=cms_h(cms_t('account_avatar_remove'))?></button></form><?php endif; ?>
</div></div>
<dl class="base-account-facts"><dt><?=cms_h(cms_t('username'))?></dt><dd><?=cms_h($profile['login'])?></dd>
<dt><?=cms_h(cms_t('email'))?></dt><dd><?=cms_h($profile['email'])?> <a href="<?=cms_h(cms_ui_path('/account.php?tab=security#account-email'))?>"><?=cms_h(cms_t('account_change_email'))?></a></dd>
<dt><?=cms_h(cms_t('account_registered_at'))?></dt><dd><?=cms_h($profile['created'])?></dd></dl>
<form class="base-form base-account-form" method="post" action="<?=cms_h(cms_ui_path('/account.php?tab=profile'))?>">
<?=cms_field_hidden(['act'=>'account_profile','csrf'=>$vm['csrf'],'revision'=>$profile['revision']])?>
<div class="base-account-fields">
<?php foreach(cms_account_profile_fields() as $key=>[$label,$max]): ?>
<label><?=cms_h(cms_t($label))?><input name="<?=cms_h($key)?>" type="<?=match($key){'website'=>'url','phone'=>'tel',default=>'text'}?>" maxlength="<?=$max?>" value="<?=cms_h($profile['fields'][$key])?>"<?php if($key==='website'): ?> placeholder="https://example.com" autocomplete="url"<?php elseif($key==='first_name'): ?> autocomplete="given-name"<?php elseif($key==='last_name'): ?> autocomplete="family-name"<?php elseif($key==='organization'): ?> autocomplete="organization"<?php elseif($key==='city'): ?> autocomplete="address-level2"<?php elseif($key==='phone'): ?> autocomplete="tel" placeholder="+31 6 12345678"<?php elseif($key==='telegram'): ?> placeholder="@username"<?php elseif($key==='max_contact'): ?> placeholder="https://max.ru/…"<?php endif; ?>></label>
<?php endforeach; ?>
<label><?=cms_h(cms_t('account_gender'))?><select name="gender"><?php foreach([''=>'account_gender_unspecified','male'=>'account_gender_male','female'=>'account_gender_female'] as $value=>$label): ?><option value="<?=cms_h($value)?>"<?=$profile['gender']===$value?' selected':''?>><?=cms_h(cms_t($label))?></option><?php endforeach; ?></select></label>
<label><?=cms_h(cms_t('account_birthday'))?><input type="date" name="birthday" max="<?=gmdate('Y-m-d')?>" value="<?=cms_h($profile['birthday'])?>" autocomplete="bday"></label>
<label class="base-account-wide"><?=cms_h(cms_t('account_about'))?><textarea name="about" rows="4" maxlength="4096"><?=cms_h($profile['about'])?></textarea></label>
</div>
<p class="base-account-note"><?=cms_h(cms_t('account_profile_private'))?></p>
<button><?=cms_h(cms_t('save'))?></button></form>
<?php if(!$vm['owner']) {require __DIR__.'/profile-sections.php';base_minimal_object_surfaces($vm['profile_surfaces']??[],'profile');} ?>
<?php elseif($vm['tab']==='preferences'): ?>
<form class="base-form base-account-form" method="post" action="<?=cms_h(cms_ui_path('/account.php?tab=preferences'))?>">
<?=cms_field_hidden(['act'=>'account_preferences','csrf'=>$vm['csrf'],'revision'=>$profile['revision']])?>
<div class="base-account-fields">
<label><?=cms_h(cms_t('language'))?><select name="ui_language" required><?php foreach(cms_ui_languages() as $code=>$name): ?><option value="<?=cms_h($code)?>"<?=($profile['language']?:cms_ui_locale())===$code?' selected':''?>><?=cms_h($name)?></option><?php endforeach; ?></select></label>
<label><?=cms_h(cms_t('settings_timezone'))?><select name="timezone" required><?php foreach(cms_account_timezones() as $zone): ?><option value="<?=cms_h($zone)?>"<?=$profile['timezone']===$zone?' selected':''?>><?=cms_h($zone)?></option><?php endforeach; ?></select></label>
</div><p class="base-account-note"><?=cms_h(cms_t('account_timezone_help'))?></p>
<fieldset class="base-account-appearance" data-appearance-controls>
<legend><?=cms_h(cms_t('account_appearance'))?></legend>
<div class="base-account-fields">
<label><?=cms_h(cms_t('account_color_scheme'))?><select name="ui_theme"><?php foreach(['light'=>'account_theme_light','dark'=>'account_theme_dark','system'=>'account_theme_system'] as $value=>$label): ?><option value="<?=$value?>"<?=$profile['appearance']['ui_theme']===$value?' selected':''?>><?=cms_h(cms_t($label))?></option><?php endforeach; ?></select></label>
<label><?=cms_h(cms_t('account_text_scale'))?><select name="ui_scale"><?php foreach(cms_account_appearance_values()['ui_scale'] as $value): ?><option value="<?=$value?>"<?=$profile['appearance']['ui_scale']===$value?' selected':''?>><?=$value?>%</option><?php endforeach; ?></select></label>
<label class="base-account-wide"><span><?=cms_h(cms_t('account_density'))?> <output for="account-density"><?=cms_h($profile['appearance']['ui_density'])?>%</output></span><input id="account-density" type="range" name="ui_density" min="0" max="100" step="5" value="<?=cms_h($profile['appearance']['ui_density'])?>"><span class="base-density-labels"><small><?=cms_h(cms_t('account_density_compact'))?></small><small><?=cms_h(cms_t('account_density_spacious'))?></small></span></label>
</div>
<p class="base-account-note"><?=cms_h(cms_t('account_appearance_help'))?></p>
</fieldset>
<button><?=cms_h(cms_t('save'))?></button></form>
<script src="/templates/<?=cms_h(basename(dirname(__DIR__)))?>/account-appearance.js?v=1" defer></script>
<?php if($vm['creations']): ?><div class="base-account-create" aria-label="<?=cms_h(cms_t('account_create_material'))?>">
<?php foreach($vm['creations'] as $creation): ?><a class="base-account-create-link" href="<?=cms_h($creation['href'])?>"><strong><?=cms_h(cms_t($creation['label']))?></strong><small><?=cms_h($creation['title'])?></small></a><?php endforeach; ?>
</div><?php endif; ?>
<?php else: ?>
<div class="base-account-security">
<section id="account-email" class="base-account-section">
<h2><?=cms_h(cms_t('account_change_email'))?></h2>
<p><?=cms_h(cms_t('verified_email'))?>: <strong><?=cms_h($profile['email'])?></strong></p>
<p class="base-account-note"><?=cms_h(cms_t('account_email_help'))?></p>
<form class="base-form base-account-form" method="post" action="<?=cms_h(cms_ui_path('/account.php?tab=security'))?>">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'revision'=>$profile['revision']])?>
<label><?=cms_h(cms_t('account_new_email'))?><input type="email" name="new_email" maxlength="254" autocomplete="email" value="<?=cms_h($vm['email_pending']??'')?>" required></label>
<label><?=cms_h(cms_t('account_current_password'))?><input type="password" name="current_password" maxlength="4096" autocomplete="current-password" required></label>
<label><?=cms_h(cms_t('account_email_code'))?><input name="code" maxlength="64" autocomplete="one-time-code" spellcheck="false"></label>
<div class="base-account-actions"><button type="submit" name="act" value="account_email_request"><?=cms_h(cms_t('account_request_code'))?></button><button type="submit" name="act" value="account_email_finish"><?=cms_h(cms_t('account_confirm_email'))?></button></div>
</form>
</section>
<section class="base-account-section">
<h2><?=cms_h(cms_t('account_change_password'))?></h2>
<form class="base-form base-account-form" method="post" action="<?=cms_h(cms_ui_path('/account.php?tab=security'))?>">
<?=cms_field_hidden(['act'=>'account_password','csrf'=>$vm['csrf'],'revision'=>$profile['revision']])?>
<label><?=cms_h(cms_t('account_current_password'))?><input type="password" name="current_password" autocomplete="current-password" maxlength="4096" required></label>
<label><?=cms_h(cms_t('account_new_password'))?><input type="password" name="new_password" autocomplete="new-password" minlength="<?=!empty($vm['owner'])?12:$passwordPolicy['userPasswordMin']?>" maxlength="4096" required></label>
<label><?=cms_h(cms_t('confirm_password'))?><input type="password" name="confirm_password" autocomplete="new-password" minlength="<?=!empty($vm['owner'])?12:$passwordPolicy['userPasswordMin']?>" maxlength="4096" required></label>
<p class="base-account-note"><?=cms_h((!empty($vm['owner'])?cms_t('account_password_rules'):cms_password_policy_hint($passwordPolicy)))?></p>
<button><?=cms_h(cms_t('save'))?></button></form>
<?php if($vm['owner']): ?><p><a href="<?=cms_h(cms_ui_path('/vid/setting.php?act=factor'))?>"><?=cms_h(cms_t('admin_factor'))?></a> · <a href="<?=cms_h(cms_ui_path('/vid/newpassword.php'))?>"><?=cms_h(cms_t('account_reset'))?></a></p><?php endif; ?>
</section></div>
<?php endif; ?>
</section>
<?php elseif(isset($vm['module_block'])): cms_theme_render_block(dirname(__DIR__),$vm['module_block']+['account_module'=>$vm['module_id']]); ?>
<?php elseif($vm['tab']==='native'&&!$vm['owner']): ?>
<section class="base-account-card" aria-label="<?=cms_h(cms_t('native_devices'))?>">
<h2><?=cms_h(cms_t('native_devices'))?></h2>
<p><?=cms_h(cms_t('native_device_help'))?></p>
<form class="base-form base-account-form" method="post" action="<?=cms_h(cms_ui_path('/account.php?tab=native'))?>">
<?=cms_field_hidden(['act'=>'native_review','csrf'=>$vm['csrf']])?>
<label><?=cms_h(cms_t('native_code'))?><input type="text" name="user_code" maxlength="9" placeholder="ABCD-EFGH" autocomplete="off" required></label>
<button><?=cms_h(cms_t('native_review'))?></button></form>
<?php if(!empty($vm['native_review'])): $r=$vm['native_review']; ?>
<form class="base-form base-account-form" method="post" action="<?=cms_h(cms_ui_path('/account.php?tab=native'))?>">
<?=cms_field_hidden(['act'=>'native_decide','csrf'=>$vm['csrf'],'user_code'=>$r['user_code'],'proof'=>$r['proof']])?>
<h3><?=cms_h(cms_t('native_review'))?>: <?=cms_h($r['user_code'])?></h3>
<p><?=cms_h($r['client_id'])?> · <?=cms_h($vm['login'])?></p>
<ul><?php foreach($r['scope'] as $s): ?><li><?=cms_h(cms_t(cms_native_scope_catalog()[$s]))?></li><?php endforeach; ?></ul>
<p><?=cms_h(cms_t('native_confirm_help'))?></p>
<label><input type="checkbox" name="confirm" value="1" required><?=cms_h(cms_t('native_confirm'))?></label>
<button name="decision" value="approve"><?=cms_h(cms_t('native_approve'))?></button>
<button name="decision" value="deny"><?=cms_h(cms_t('native_deny'))?></button></form>
<?php endif; ?>
<h3><?=cms_h(cms_t('native_authorized'))?></h3>
<?php if(empty($vm['native_grants'])): ?><p><?=cms_h(cms_t('native_empty'))?></p><?php endif; ?>
<?php foreach($vm['native_grants']??[] as $g): ?>
<form class="base-form base-account-form" method="post" action="<?=cms_h(cms_ui_path('/account.php?tab=native'))?>">
<?=cms_field_hidden(['act'=>'native_revoke','csrf'=>$vm['csrf'],'grant_id'=>$g['grant_id']])?>
<p><?=cms_h($g['client_id'])?> · <?=cms_h(gmdate('Y-m-d H:i',(int)$g['issued_at']))?> UTC</p>
<ul><?php foreach(explode(' ',$g['scope']) as $s): ?><li><?=cms_h(cms_t(cms_native_scope_catalog()[$s]))?></li><?php endforeach; ?></ul>
<label><input type="checkbox" name="confirm" value="1" required><?=cms_h(cms_t('native_confirm'))?></label>
<button><?=cms_h(cms_t('native_revoke'))?></button></form>
<?php endforeach; ?>
</section>
<?php elseif($vm['tab']==='chat'): ?>
<section class="base-account-card" aria-label="<?=cms_h(cms_t('chat'))?>">
<?php if($vm['owner']): ?><p><?=cms_h(cms_t('account_chat_owner'))?></p><p><a href="<?=cms_h(cms_ui_path('/vid/core.php?view=blocks'))?>"><?=cms_h(cms_t('account_chat_manage'))?></a></p>
<?php elseif(!$vm['chats']): ?><p><?=cms_h(cms_t('account_chat_unavailable'))?></p>
<?php else: ?><ul class="base-account-links"><?php foreach($vm['chats'] as $chat): ?><li><a href="<?=cms_h($chat['href'])?>"><?=cms_h($chat['title'])?></a></li><?php endforeach; ?></ul><?php endif; ?>
</section>
<?php elseif(!$vm['owner']&&$vm['tab']==='structures'): ?>
<section aria-label="<?=cms_h(cms_t('account_structures'))?>">
<?php if(!$vm['structures']): ?><p><?=cms_h(cms_t('account_no_structures'))?></p><?php else: ?>
<ul><?php foreach($vm['structures'] as $structure): ?><li><a href="<?=cms_h($structure['url'])?>"><?=cms_h($structure['title'])?></a></li><?php endforeach; ?></ul>
<?php endif; ?></section>
<?php if($vm['management']!==null) require __DIR__.'/content-management.php'; ?>
<?php elseif(!$vm['owner']&&$vm['tab']==='projects'): ?>
<?php require __DIR__.'/projects.php'; ?>
<?php elseif(!$vm['owner']&&$vm['tab']==='files'): ?>
<?php require __DIR__.'/workspaces.php'; ?>
<?php endif; ?>
<?php else: ?>
<form class="base-form" method="post" action="<?=cms_h(cms_ui_path('/account.php'))?>" style="max-width:28rem">
<?=cms_field_hidden(['act'=>'login','csrf'=>$vm['csrf']])?>
<label><?=cms_h(cms_t('j0387'))?><input name="login" autocomplete="username" required></label>
<label><?=cms_h(cms_t('j0386'))?><input type="password" name="password" autocomplete="current-password" required></label>
<?php if($vm['owner_login']??false): ?><label><?=cms_h(cms_t('j0062'))?><input name="factor_code" autocomplete="one-time-code"></label><?php endif; ?>
<button><?=cms_h(cms_t('j0383'))?></button><?php if($vm['owner_login']??false): ?><a href="<?=cms_h(cms_ui_path('/vid/newpassword.php'))?>"><?=cms_h(cms_t('j0063'))?></a><?php endif; ?></form>
<?php foreach(['register'=>'account_register','reset'=>'account_reset'] as $purpose=>$label): if(empty($vm[$purpose])) continue; ?>
<details id="account-<?=$purpose?>"<?=str_starts_with($vm['challenge_action']??'',$purpose.'_')?' open':''?>>
<summary><?=cms_h(cms_t($label))?></summary>
<form class="base-form" method="post" action="<?=cms_h(cms_ui_path('/account.php'))?>">
<input type="hidden" name="act" value="<?=$purpose?>_request"><input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>">
<label><?=cms_h(cms_t('j0447'))?><input type="email" name="email" autocomplete="email" maxlength="254" required></label>
<button><?=cms_h(cms_t('j0041'))?></button></form>
<form class="base-form" method="post" action="<?=cms_h(cms_ui_path('/account.php'))?>">
<input type="hidden" name="act" value="<?=$purpose?>_finish"><input type="hidden" name="csrf" value="<?=cms_h($vm['csrf'])?>">
<label><?=cms_h(cms_t('j0447'))?><input type="email" name="email" autocomplete="email" maxlength="254" required></label>
<label><?=cms_h(cms_t('j0042'))?><input name="code" autocomplete="one-time-code" spellcheck="false" maxlength="64" required></label>
<?php if($purpose==='register'): ?><label><?=cms_h(cms_t('j0387'))?><input name="login" maxlength="35" autocomplete="username" required></label><?php endif; ?>
<label><?=cms_h(cms_t('j0386'))?><input type="password" name="password" autocomplete="new-password" minlength="<?=!empty($vm['owner'])?12:$passwordPolicy['userPasswordMin']?>" maxlength="4096" required></label>
<label><?=cms_h(cms_t('j0537'))?><input type="password" name="confirm" autocomplete="new-password" minlength="<?=!empty($vm['owner'])?12:$passwordPolicy['userPasswordMin']?>" maxlength="4096" required></label>
<p class="base-account-note"><?=cms_h(cms_password_policy_hint($passwordPolicy))?></p>
<button><?=cms_h(cms_t($label))?></button></form></details>
<?php endforeach; ?>
<?php endif; ?>
</main>
<?php base_minimal_surface_layout_end($shell);base_minimal_footer($Config,$shell); ?>
