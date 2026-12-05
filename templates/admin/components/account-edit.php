<?php
require_once dirname(__DIR__,3).'/system/core/password-policy.php';
$passwordPolicy=cms_password_policy($GLOBALS['Config']??null);
$a=$vm['editing']??['login'=>'','email'=>'','email_checked'=>0,'blocked'=>false,'revision'=>0];
$accountId=(int)($a['id']??0);
$individual=!empty($a['individual']);
$showIndividual=!empty($vm['individual_model']);
$base='core.php?view=accounts&tab=manage';
$accountUrl=$base.($accountId?'&account_open='.$accountId:'');
?>
<?php if($accountId): ?><header class="panel-card-heading"><h2><?=$h($a['login'])?></h2><a href="<?=$h($base)?>"<?=cms_admin_icon_control('plus',$tr('add_account'))?>><?=cms_admin_icon('plus')?></a></header><?php else: ?><h2><?=$h($tr('add_account'))?></h2><?php endif; ?>
<?php $base=$accountUrl.($showIndividual?'&individual_account='.$accountId:''); ?>
<?php if($individual): ?><nav class="panel-subtabs"><a href="<?=$h($accountUrl)?>" <?=$showIndividual?'':'aria-current="page"'?>><?=$h($tr('account_permissions_main'))?></a><a href="<?=$h($accountUrl.'&individual_account='.$accountId)?>" <?=$showIndividual?'aria-current="page"':''?>><?=$h($tr('account_individual_rights'))?></a></nav><?php endif; ?>
<?php if($accountId>0): ?>
<form method="post" class="core-field-form" action="<?=$h($base)?>">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'individual_mode','account_id'=>$accountId,'revision'=>$a['revision']])?>
<label class="core-inline"><input type="checkbox" name="enabled" value="1" <?=$individual?'checked':''?>><?=$h($tr('account_individual_apply'))?></label>
<input type="hidden" name="complete" value="1"><button><?=$h($tr('save_access'))?></button>
</form>
<?php endif; ?>
<?php if($showIndividual): require __DIR__.'/individual-rights.php'; else: ?>
<form method="post" class="core-field-form" action="<?=$h($base)?>">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'save_account','old_login'=>$a['login'],'revision'=>$a['revision']])?>
<label><?=$h($tr('username'))?><input name="login" required value="<?=$h($a['login'])?>"></label>
<label><?=$h($tr('email'))?><input type="email" name="email" required value="<?=$h($a['email'])?>"></label>
<label><?=$h($tr('account_birthday'))?><input type="date" name="birthday" max="<?=gmdate('Y-m-d')?>" value="<?=$h($a['birthday']??'')?>"></label>
<label><?=$h($tr('password'))?><input type="password" name="password" autocomplete="new-password" minlength="<?=$passwordPolicy['userPasswordMin']?>" maxlength="4096" <?=$a['login']===''?'required':''?>><small><?=cms_h(cms_password_policy_hint($passwordPolicy))?></small></label>
<label class="core-inline"><input type="checkbox" name="verified" <?=$a['email_checked']?'checked':''?>><?=$h($tr('verified_email'))?></label>
<?php if($a['login']!==''): ?><label class="core-inline"><input type="checkbox" name="blocked" <?=$a['blocked']?'checked':''?>><?=$h($tr('blocked'))?></label><?php endif; ?>
<button><?=$h($tr('save'))?></button></form>
<?php if($a['login']!==''): ?>
<form method="post" class="core-field-form" action="<?=$h($base)?>">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'assign_access','account_id'=>$a['id'],'revision'=>$a['revision']])?>
<?php foreach(['roles'=>'role_options','groups'=>'group_options'] as $key=>$options): ?><fieldset><legend><?=$h($tr($key))?></legend><?php foreach($vm['access'][$options] as $id=>$label): ?><label class="core-inline"><input type="checkbox" name="<?=$h($key)?>[]" value="<?=$h($id)?>" <?=in_array($id,$a[$key],true)?'checked':''?>><?=$h($label)?></label><?php endforeach; ?></fieldset><?php endforeach; ?>
<button><?=$h($tr('save_access'))?></button></form>
<form method="post" action="<?=$h($base)?>"><?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'delete_account','old_login'=>$a['login'],'revision'=>$a['revision']])?><label class="core-inline"><input type="checkbox" name="confirm_files" value="1"><?=$h($tr('confirm_files'))?></label><button><?=$h($tr('delete'))?></button></form><?php endif; endif; ?>
