<?php
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/templates/admin/components/icons.php';
$t=static fn($id)=>cms_h(cms_t($id));
$profileFields=static fn(string $id)=>sps_admin_csrf_input().'<input type="hidden" name="connection_id" value="'.cms_h($id).'">';
$providers=sps_ai_profile_providers();
$displayProfiles=$profiles['profiles'];
uasort($displayProfiles,static fn($a,$b)=>cms_ai_model_compare($a['label'],$b['label'])?:cms_ai_model_compare($a['model'],$b['model']));
?>
<?php if ($secureInput): ?>
<section class="sps-ai-connect">
<h2><?=$t('ai_add_connection')?></h2>
<form method="post" action="core.php?view=ai_connections" data-ai-connect data-load-failed="<?=$t('ai_model_list_failed')?>" data-loaded="<?=$t('ai_models_loaded')?>" class="sps-ai-connect-form">
<?=$profileFields('')?>
<div class="sps-ai-form-grid">
<label><?=$t('ai_select_service')?> <select name="provider" data-ai-provider>
<?php foreach($providers as $id=>$provider): ?><option value="<?=$h($id)?>" data-models="<?=$h(json_encode($provider['models'],JSON_THROW_ON_ERROR))?>"><?=$h($provider['label'])?></option><?php endforeach; ?>
<option value="compatible" data-models="[]">…</option>
</select></label>
<div data-ai-custom class="sps-ai-custom">
<label><?=$t('name')?> <input name="provider_label" placeholder="My AI" maxlength="80"></label>
<label><?=$t('ai_api_address')?> <input name="api_url" type="url" placeholder="https://api.example.org/v1/chat/completions"></label>
</div>
<label class="sps-ai-key"><?=$t('ai_api_key')?> <input name="api_key" type="password" placeholder="sk-…" autocomplete="new-password" spellcheck="false" maxlength="512" required></label>
<div class="sps-ai-model-row">
<label><?=$t('ai_model_id')?> <select name="model_choice" data-ai-model>
<?php foreach(reset($providers)['models'] as $model): ?><option value="<?=$h($model)?>"><?=$h($model)?></option><?php endforeach; ?>
<option value="other" selected>…</option>
</select></label>
<button type="button" data-ai-models><?=$t('ai_load_models')?></button>
</div>
<label data-ai-manual><?=$t('ai_model_id')?> <input name="model" placeholder="model-id" maxlength="192" spellcheck="false"></label>
</div>
<p class="comment"><?=$t('ai_model_list_help')?></p>
<p data-ai-message role="status" aria-live="polite"></p>
<button name="action" value="profile-add"><?=$t('ai_check_add')?></button>
</form>
</section>
<script src="/templates/admin/assets/ai-connections.js?v=2" defer></script>
<?php else: ?><p role="alert"><?=$t('https_required')?></p><?php endif; ?>
<section class="sps-ai-connected">
<h2><?=$t('ai_connected')?></h2>
<?php if (!$profiles['profiles']): ?><p><?=$t('ai_no_connections')?></p><?php else: ?>
<div class="sps-ai-cards">
<?php foreach($displayProfiles as $id=>$p): $active=$profiles['active']===$id;$options=cms_ai_option_schema($p); ?>
<article class="sps-ai-card" id="<?=$h($id)?>">
<div class="sps-ai-card-heading"><h3><?=$h($p['label'])?></h3>
<span class="sps-ai-state" data-enabled="<?=$p['enabled']?'yes':'no'?>"><?=$t($p['enabled']?'enabled':'module_off')?></span></div>
<dl class="sps-ai-facts"><div><dt><?=$t('ai_model_id')?></dt><dd><?=$h($p['model'])?></dd></div>
<div><dt><?=$t('ai_api_address')?></dt><dd><?=$h($p['url'])?></dd></div>
<div><dt><?=$t('status')?></dt><dd><?=$t($p['verified']?'ai_models_verified':'ai_needs_verification')?> · <?=$t($active?'ai_primary':'ai_secondary')?></dd></div>
<div><dt><?=$t('ai_capabilities')?></dt><dd><?php foreach(cms_ai_capability_status($p) as $cap=>$supported): ?><span><?=$h(cms_ai_capability_catalog()[$cap])?>: <?=$t($supported?'ai_adapter_available':'ai_unsupported')?></span><br><?php endforeach; ?><small><?=$t('ai_capabilities_help')?></small></dd></div></dl>
<div class="sps-ai-actions">
<?php if (!$active&&$p['ready']): ?><form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><button name="action" value="profile-select"<?=cms_admin_icon_control('star',cms_t('ai_make_primary'))?> <?=$secureInput?'':'disabled'?>><?=cms_admin_icon('star')?></button></form><?php endif; ?>
<form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><input type="hidden" name="enabled" value="<?=$p['enabled']?'0':'1'?>"><button name="action" value="profile-toggle"<?=cms_admin_icon_control('power',cms_t($p['enabled']?'module_disable':'module_enable'))?> data-display="<?=$p['enabled']?'on':'off'?>" <?=$secureInput?'':'disabled'?>><?=cms_admin_icon('power')?></button></form>
<?php if ($secureInput): ?><details class="sps-ai-card-settings"><summary<?=cms_admin_icon_control('setting',cms_t('settings').' — '.$p['label'])?>><?=cms_admin_icon('setting')?></summary>
<div class="sps-ai-settings-fields">
<form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><button name="action" value="profile-test"><?=$t('settings_check')?></button></form>
<?php if($options||!empty($p['option_conflict'])): ?><form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?>
<?php if($options): foreach($options as $name=>$spec): ?><label><?=$t($spec['label'])?> <select name="options[<?=$h($name)?>]"><?php foreach($spec['values'] as $choice): ?><option value="<?=$h($choice)?>"<?=($p['options'][$name]??$spec['default'])===$choice?' selected':''?>><?=$t('ai_effort_'.$choice)?></option><?php endforeach; ?></select></label><?php endforeach; else: ?><input type="hidden" name="reset_options" value="1"><?php endif; ?>
<button name="action" value="profile-options"><?=$t('ai_check_save')?></button></form><?php endif; ?>
<?php if (!$p['server_key']): ?>
<form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><label><?=$t('ai_new_key')?> <input name="api_key" type="password" autocomplete="new-password" placeholder="sk-…" spellcheck="false" maxlength="512" required></label><button name="action" value="profile-replace"><?=$t('ai_check_save')?></button></form>
<form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><label><?=$t('ai_model_id')?> <input name="model" value="<?=$h($p['model'])?>" required maxlength="192"></label><button name="action" value="profile-model"><?=$t('ai_check_save')?></button></form>
<?php if($p['provider']==='compatible'): ?><form method="post" action="core.php?view=ai_connections"><?=$profileFields($id)?><label><?=$t('name')?> <input name="provider_label" value="<?=$h($p['label'])?>" required maxlength="80"></label><label><?=$t('ai_api_address')?> <input name="api_url" type="url" value="<?=$h($p['url'])?>" required></label><label><?=$t('ai_new_key')?> <input name="api_key" type="password" autocomplete="new-password" required maxlength="512"></label><button name="action" value="profile-destination"><?=$t('ai_check_save')?></button></form><?php endif; ?>
<?php endif; ?>
<?php if(!$p['server_key']||sps_ai_host_settings()===null): ?><form method="post" action="core.php?view=ai_connections" data-confirm="<?=$t('ai_remove_confirm')?>"><?=$profileFields($id)?><button name="action" value="profile-remove"><?=$t('ai_remove_connection')?></button></form><?php else: ?><p class="comment"><?=$t('ai_host_key')?></p><?php endif; ?>
<p class="comment"><?=$t('ai_connection_change_help')?></p></div></details><?php endif; ?>
</div></article>
<?php endforeach; ?></div><?php endif; ?>
</section>
