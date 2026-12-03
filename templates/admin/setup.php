<!doctype html><html lang="<?=cms_h(cms_ui_locale())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>SkyBridge CMS · <?=cms_h(cms_t('j0534'))?></title>
<link rel="stylesheet" href="/templates/admin/assets/style.min.css"><link rel="stylesheet" href="/templates/admin/assets/panel.css"></head>
<body class="sps-panel"><main class="login-screen"><section class="login-card site-builder-setup"><h1>SkyBridge CMS</h1><h2><?=cms_h(cms_t('j0534'))?></h2>
<p><a href="/install/?https=1"><?=cms_h(cms_t('mt_tls'))?></a></p>
<?php if($vm['notice']!==''): ?><p role="alert"><?=cms_h($vm['notice'])?></p><?php endif; ?>
<?php if(!$vm['ready']): ?><p><?=cms_h(cms_t('mt_first_file'))?></p>
<label><code>data/config/installer.json</code><textarea readonly rows="5"><?=cms_h($vm['proof'])?></textarea></label>
<label><?=cms_h(cms_t('j0535'))?><input type="text" readonly autocomplete="off" value="<?=cms_h($vm['new_key'])?>"></label>
<p><a href="/install/"><?=cms_h(cms_t('mt_refresh'))?></a></p>
<?php elseif(!$vm['runtime_ready']): ?><?php if($vm['notice']===''): ?><p role="alert"><?=cms_h(cms_t('setup_runtime'))?></p><?php endif; ?>
<?php else: ?>
<?php if(!empty($vm['runtime_features'])): ?><details><summary><?=cms_h(cms_t('settings_runtime_check'))?></summary><ul><?php foreach($vm['runtime_features'] as $check): ?><li><?=cms_h($check['label'])?> · <?=cms_h($check['detail'])?></li><?php endforeach; ?></ul></details><?php endif; ?>
<nav class="panel-tabs" aria-label="<?=cms_h(cms_t('j0534'))?>"><?php foreach([0=>'setup_quick',1=>'setup_advanced'] as $mode=>$label): ?><a href="/install/<?=$mode?'?advanced=1':''?>" <?=$mode===(int)$vm['advanced']?'aria-current="page"':''?>><?=cms_h(cms_t($label))?></a><?php endforeach; ?></nav>
<form method="post" enctype="multipart/form-data" action="/install/<?=$vm['advanced']?'?advanced=1':''?>">
<label><?=cms_h(cms_t('primary_origin'))?><input type="url" name="primary_origin" value="<?=cms_h($vm['origin'])?>" readonly></label>
<label><?=cms_h(cms_t('j0454'))?><input name="title" value="<?=cms_h($vm['title'])?>" required></label>
<label><?=cms_h(cms_t('setup_language'))?><select name="site_language"><?php foreach(cms_ui_languages() as $code=>$name): ?><option value="<?=cms_h($code)?>" <?=$code===$vm['language']?'selected':''?>><?=cms_h($name)?></option><?php endforeach; ?></select></label>
<label><?=cms_h(cms_t('j0447'))?><input type="email" name="email" value="<?=cms_h($vm['email'])?>" autocomplete="email" placeholder="admin@example.org" required></label>
<label><?=cms_h(cms_t('j0535'))?><input type="password" name="setup_token" autocomplete="off" required></label>
<label><?=cms_h(cms_t('j0386'))?><input type="password" name="password" autocomplete="new-password" minlength="12" required></label>
<label><?=cms_h(cms_t('j0537'))?><input type="password" name="confirm" autocomplete="new-password" minlength="12" required></label>
<fieldset class="setup-profiles"><legend><?=cms_h(cms_t('setup_mode'))?></legend>
<label><input type="radio" name="setup_mode" value="clean" <?=($vm['setup_mode']??'clean')==='clean'?'checked':''?>> <?=cms_h(cms_t('setup_clean'))?></label>
<label><input type="radio" name="setup_mode" value="demo" <?=($vm['setup_mode']??'clean')==='demo'?'checked':''?>> <?=cms_h(cms_t('setup_demo'))?></label>
<label><?=cms_h(cms_t('setup_demo_file'))?><input type="file" name="demo_package" accept=".json,application/json"><small><?=cms_h(cms_t('setup_demo_help'))?></small></label>
</fieldset>
<?php if($vm['advanced']): require __DIR__.'/components/site-builder.php'; else: ?>
<fieldset class="setup-profiles"><legend><?=cms_h(cms_t('site_builder_sections'))?></legend>
<?php foreach($vm['builder']['presets'] as $code=>$name): ?><label><input type="checkbox" name="profiles[]" value="<?=cms_h($code)?>" <?=in_array($code,$vm['profiles'],true)?'checked':''?>> <?=cms_h($name)?></label><?php endforeach; ?>
</fieldset><input type="hidden" name="profiles_complete" value="1">
<?php endif; ?><button type="submit"><?=cms_h(cms_t('j0534'))?></button></form>
<?php endif; ?></section></main></body></html>
