<?php
$title=$screen==='tls'?'mt_tls':'mt_update';
$tr=static fn(string $id)=>cms_h(cms_t($id));
$phases=['ready','issuing','issued','failed','switching','trial','reverting','accepted','rolled_back','accepting'];
$reason=$record['reason']??'';
$reasons=$screen==='tls'?['certbot','acme','timeout']:['package','copy','source_db','migration','switch','active_db','conflict','space','expired','manual'];
$watch=$method!=='POST'&&($pending||$phase==='issuing'||($screen==='update'&&$uploadQueued));
?>
<!doctype html><html lang="<?=cms_h(cms_ui_locale())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><?php if($watch): ?><meta http-equiv="refresh" content="5"><?php endif; ?><title><?=$tr($title)?> · SkyBridge CMS</title>
<link rel="stylesheet" href="/templates/admin/assets/style.min.css"><link rel="stylesheet" href="/templates/admin/assets/panel.css"></head>
<body class="sps-panel"><main class="login-screen"><section class="login-card site-builder-setup"><h1><?=$tr($title)?></h1>
<?php if($notice!==''): ?><p role="alert"><?=$tr($notice)?></p><?php endif; ?>
<?php if($screen==='tls'): ?><p><strong><?=cms_h($hostname)?></strong></p>
<?php if($panel): ?><p><a href="<?=cms_h($panel)?>" rel="noreferrer"><?=$tr('mt_panel')?></a></p><?php endif; ?>
<?php if(!$eligible&&$phase===''): ?><p><?=$tr('mt_tls_setup')?></p><?php endif; ?>
<?php else: ?><p><?=$tr('mt_current')?> <strong><?=cms_h(VERSION)?></strong> · <?=$tr('mt_schema')?> <?=cms_h($schema)?></p>
<?php if(isset($record['sha'])): ?><p><?=$tr('mt_candidate')?> <strong><?=cms_h($record['version'])?></strong> · <?=$tr('mt_schema')?> <?=cms_h($record['schema'])?><br><small>SHA-256 <code style="overflow-wrap:anywhere"><?=cms_h($record['sha'])?></code></small></p><?php endif; ?>
<?php if($filePlan): ?><details><summary><?=$tr('mt_file_plan')?></summary>
<?php foreach(['add','change','remove','conflict'] as $kind): $names=$filePlan[$kind]??[]; ?>
<?php if($names): ?><details><summary><?=$tr('mt_file_'.$kind)?> (<?=count($names)?>)</summary><ul>
<?php foreach($names as $name): ?><li><code><?=cms_h($name)?></code></li><?php endforeach; ?></ul></details>
<?php else: ?><p><?=$tr('mt_file_'.$kind)?> (0)</p><?php endif; endforeach; ?></details>
<?php if(!empty($filePlan['conflict'])): ?><p role="status"><?=$tr('mt_file_conflict')?> (<?=count($filePlan['conflict'])?>)</p><?php endif; endif; ?>
<?php if($expected===''): ?><p role="alert"><?=$tr('mt_marker')?></p>
<?php elseif($canUpload): ?><fieldset><legend><?=$tr('mt_upload')?></legend><p><?=$tr('mt_approved_zip')?><br><small>SHA-256 <code style="overflow-wrap:anywhere"><?=cms_h($expected)?></code></small></p>
<?php if(($intake['sha']??null)===$expected&&in_array($intake['reason']??'',['intake','space'],true)): ?><p role="alert"><?=$tr('mt_reason_'.$intake['reason'])?></p><?php endif; ?>
<?php if($uploadQueued): ?><p role="status"><?=$tr('mt_zip_wait')?></p>
<?php else: ?><form method="post" enctype="multipart/form-data" action="/install/?upload=1"><?=sps_admin_csrf_input()?>
<input type="hidden" name="approved" value="<?=cms_h($expected)?>"><label>ZIP <input type="file" name="package" accept=".zip,application/zip" required></label>
<button name="action" value="upload"><?=$tr('mt_upload')?></button></form><?php endif; ?></fieldset>
<?php elseif($expected&&$dir&&!is_file($dir.'/baseline.json')): ?><p><?=$tr('mt_baseline')?></p>
<?php elseif(($intake['reason']??'')==='current'&&!$expected): ?><p><?=$tr('mt_current_zip')?></p>
<?php elseif($phase===''&&!$expected): ?><p><?=$tr('mt_no_offer')?></p><?php endif; ?>
<?php endif; ?>
<?php if($pending||in_array($phase,$phases,true)): ?><p role="status"><?=$tr($pending?'mt_queued':'mt_'.$phase)?></p><?php endif; ?>
<?php if(($screen==='update'||$visible)&&in_array($reason,$reasons,true)): ?><p><?=$tr('mt_reason_'.$reason)?><?php if($reason==='conflict'&&is_string($record['conflict']??null)): ?> <code style="overflow-wrap:anywhere"><?=cms_h($record['conflict'])?></code><?php endif; ?></p><?php endif; ?>
<?php if($screen==='tls'&&$eligible&&$phase==='ready'&&!$pending): ?>
<form method="post" action="/install/?https=1"><?php if($owner) echo sps_admin_csrf_input(); ?>
<input type="hidden" name="ticket" value="<?=cms_h($ticket)?>"><button name="action" value="certificate"><?=$tr('mt_request')?></button></form>
<?php elseif($screen==='update'&&!$pending&&($phase==='trial'||$phase==='ready'&&!$opcache)): ?>
<form method="post" action="/install/"><?=sps_admin_csrf_input()?><input type="hidden" name="ticket" value="<?=cms_h($ticket)?>">
<?php if($phase==='ready'): ?><p><?=$tr('mt_backup')?></p><?php elseif(isset($record['deadline'])): ?><p><?=$tr('mt_deadline')?> <time datetime="<?=gmdate('c',$record['deadline'])?>"><?=gmdate('Y-m-d H:i:s',$record['deadline'])?> UTC</time></p><?php endif; ?>
<label><?=$tr('j0386')?><input name="password" type="password" autocomplete="current-password" required></label>
<?php if($phase==='ready'): ?><button name="action" value="apply"><?=$tr('mt_apply')?></button>
<?php else: ?><?php if(time()<($record['deadline']??0)): ?><button name="action" value="accept"><?=$tr('mt_accept')?></button><?php endif; ?> <button name="action" value="rollback"><?=$tr('mt_rollback')?></button><?php endif; ?></form>
<?php endif; ?>
<?php if($screen==='update'&&!$pending): ?><form method="post" action="/install/"><?=sps_admin_csrf_input()?><button name="action" value="check"><?=$tr('mt_check')?></button></form>
<?php if($checked): ?><section><h2 role="status"><?=$tr('mt_checked')?></h2>
<p><?=$tr('mt_schema')?> <?=cms_h($checked['from'])?> → <?=cms_h($checked['target'])?></p>
<?php if($checked['modules']): ?><table><thead><tr><th scope="col"><?=$tr('modules')?></th><th scope="col"><?=$tr('mt_current')?></th><th scope="col"><?=$tr('mt_schema')?></th></tr></thead><tbody>
<?php foreach($checked['modules'] as $id=>$step): ?><tr><th scope="row"><?=cms_h($id)?></th><td><?=cms_h($step['from'])?></td><td><?=cms_h($step['target'])?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?></section><?php endif; ?><?php endif; ?>
<?php if($screen==='update'&&$dir&&($pending||$uploadQueued||$workerLast===null)): ?><p><small><?php if(is_int($workerLast)): ?><?=$tr('mt_worker_last')?> <time datetime="<?=gmdate('c',$workerLast)?>"><?=gmdate('Y-m-d H:i:s',$workerLast)?> UTC</time><?php else: ?><?=$tr('mt_worker_setup')?><?php endif; ?></small></p><?php endif; ?>
<nav><a href="<?=$screen==='tls'?'/install/?https=1':'/install/'?>"><?=$tr('mt_refresh')?></a> ·
<?php if($screen==='tls'): ?><a href="<?=cms_h($origin)?>/install/"><?=$tr('mt_continue')?></a>
<?php else: ?><a href="/install/?https=1"><?=$tr('mt_tls')?></a><?php endif; ?></nav>
</section></main></body></html>
