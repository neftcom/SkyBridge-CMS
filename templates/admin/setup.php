<!doctype html><html lang="<?=cms_h(cms_locale())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>SkyBridge CMS · <?=cms_h(cms_t('j0534'))?></title>
<link rel="stylesheet" href="/templates/admin/assets/style.min.css"><link rel="stylesheet" href="/templates/admin/assets/panel.css"></head>
<body class="sps-panel"><main class="login-screen"><section class="login-card site-builder-setup"><h1>SkyBridge CMS</h1><h2><?=cms_h(cms_t('j0534'))?></h2>
<?php if($vm['notice']!==''): ?><p role="alert"><?=cms_h($vm['notice'])?></p><?php endif; ?>
<?php if($vm['ready']): ?><form method="post" action="setup.php">
<label><?=cms_h(cms_t('primary_origin'))?><input type="url" name="primary_origin" value="<?=cms_h($vm['origin'])?>" readonly></label>
<label><?=cms_h(cms_t('j0535'))?><input type="password" name="setup_token" autocomplete="off" required></label>
<label><?=cms_h(cms_t('j0454'))?><input name="title" value="SkyBridge CMS" required></label>
<label><?=cms_h(cms_t('j0447'))?><input type="email" name="email" required></label>
<label><?=cms_h(cms_t('j0386'))?><input type="password" name="password" autocomplete="new-password" minlength="12" required></label>
<label><?=cms_h(cms_t('j0537'))?><input type="password" name="confirm" autocomplete="new-password" minlength="12" required></label>
<?php require __DIR__.'/components/site-builder.php'; ?>
<button><?=cms_h(cms_t('j0534'))?></button></form>
<?php else: ?><p><?=cms_h(cms_t('j0536'))?></p><p><code>SPS_SITE_URL</code> · <code>SKYBRIDGE_SETUP_TOKEN</code></p><?php endif; ?>
</section></main></body></html>
