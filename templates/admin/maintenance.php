<?php
$title=$screen==='tls'?'mt_tls':'mt_update';
$tr=static fn(string $id)=>cms_h(cms_t($id));
$phases=['ready','issuing','issued','failed','switching','trial','reverting','accepted','rolled_back','accepting'];
?>
<!doctype html><html lang="<?=cms_h(cms_ui_locale())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><?php if($pending): ?><meta http-equiv="refresh" content="5"><?php endif; ?><title><?=$tr($title)?> · SkyBridge CMS</title>
<link rel="stylesheet" href="/templates/admin/assets/style.min.css"><link rel="stylesheet" href="/templates/admin/assets/panel.css"></head>
<body class="sps-panel"><main class="login-screen"><section class="login-card site-builder-setup"><h1><?=$tr($title)?></h1>
<?php if($notice!==''): ?><p role="alert"><?=$tr($notice)?></p><?php endif; ?>
<?php if($screen==='tls'): ?><p><strong><?=cms_h($hostname)?></strong></p>
<?php if($panel): ?><p><a href="<?=cms_h($panel)?>" rel="noreferrer"><?=$tr('mt_panel')?></a></p><?php endif; ?>
<?php if(!$eligible&&$phase===''): ?><p><?=$tr('mt_tls_setup')?></p><?php endif; ?>
<?php else: ?><p><?=$tr('mt_current')?> <strong><?=cms_h(VERSION)?></strong><?php if($plan): ?> · SQLite <?=cms_h($plan['from'])?><?php endif; ?></p>
<?php if(isset($record['sha'])): ?><p><?=$tr('mt_candidate')?> <strong><?=cms_h($record['version'])?></strong> · SQLite <?=cms_h($record['schema'])?><br><small>SHA-256 <code style="overflow-wrap:anywhere"><?=cms_h($record['sha'])?></code></small></p><?php endif; ?>
<?php if($phase===''): ?><p><?=$tr('mt_no_offer')?></p><?php endif; ?>
<?php endif; ?>
<?php if($pending||in_array($phase,$phases,true)): ?><p role="status"><?=$tr($pending?'mt_queued':'mt_'.$phase)?></p><?php endif; ?>
<?php if($screen==='tls'&&$eligible&&$phase==='ready'&&!$pending): ?>
<form method="post" action="/install/?https=1"><?php if($owner) echo sps_admin_csrf_input(); ?>
<input type="hidden" name="ticket" value="<?=cms_h($ticket)?>"><button name="action" value="certificate"><?=$tr('mt_request')?></button></form>
<?php elseif($screen==='update'&&!$pending&&($phase==='trial'||$phase==='ready'&&$plan&&!$opcache)): ?>
<form method="post" action="/install/"><?=sps_admin_csrf_input()?><input type="hidden" name="ticket" value="<?=cms_h($ticket)?>">
<label><?=$tr('j0386')?><input name="password" type="password" autocomplete="current-password" required></label>
<?php if($phase==='ready'): ?><p><?=$tr('mt_backup')?></p><button name="action" value="apply"><?=$tr('mt_apply')?></button>
<?php else: ?><button name="action" value="accept"><?=$tr('mt_accept')?></button> <button name="action" value="rollback"><?=$tr('mt_rollback')?></button><?php endif; ?></form>
<?php endif; ?>
<nav><a href="<?=$screen==='tls'?'/install/?https=1':'/install/'?>"><?=$tr('mt_refresh')?></a> ·
<?php if($screen==='tls'): ?><a href="<?=cms_h($origin)?>/install/"><?=$tr('mt_continue')?></a>
<?php else: ?><a href="/install/?https=1"><?=$tr('mt_tls')?></a><?php endif; ?></nav>
</section></main></body></html>
