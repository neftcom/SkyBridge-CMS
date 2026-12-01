<?php
if (!defined('DR')||($status??'')!=='admin') {http_response_code(403);return;}
$h='cms_h';$tr='cms_t';
?>
<dl class="update-installed">
<div><dt><?=$h($tr('site'))?></dt><dd><?=$h(sps_panel_site_name())?></dd></div>
<div><dt><?=$h($tr('structure_address'))?></dt><dd><a href="/"><?=$h(cms_primary_origin())?></a></dd></div>
<div><dt><?=$h($tr('mt_current'))?></dt><dd>SkyBridge CMS <?=$h(VERSION)?></dd></div>
<div><dt><?=$h($tr('dash_build'))?></dt><dd><?=$h($build)?></dd></div>
<?php if($schema!==null): ?><div><dt><?=$h($tr('module_db_schema'))?></dt><dd>SQLite <?=$schema?></dd></div><?php endif; ?>
</dl>
<?php foreach($dashboardAlerts as [$message,$label,$url]): ?><p class="dash-alert" role="alert"><?=$h($tr($message))?> <?php if($url!==null): ?><a href="<?=$h($url)?>"><?=$h($tr($label))?></a><?php endif; ?></p><?php endforeach; ?>
<div class="dash-grid">
<section class="dash-section" id="sections">
<header><h2><?=$h($tr('nav_sections'))?></h2></header>
<?php if($sections): ?><ul class="dash-sections">
<?php foreach($sections as $row): $active=$row['active'];$icon=$active?'eye-off':'eye'; ?>
<li><div class="dash-section-name"><strong><?=$h($row['title'])?></strong>
<small><?=$h($tr(!$row['available']?'structure_type_disabled':($active?'enabled':'structure_off')))?></small></div>
<div class="structure-actions">
<a href="<?=$h($row['settings'])?>"<?=cms_admin_icon_control('setting',$tr('settings').' — '.$row['title'])?>><?=cms_admin_icon('setting')?></a>
<form method="post" action="core.php?view=site_builder">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="toggle_structure"><input type="hidden" name="return_to" value="overview">
<input type="hidden" name="section_uid" value="<?=$h($row['id'])?>"><input type="hidden" name="token" value="<?=$h($row['token'])?>">
<input type="hidden" name="active" value="<?=$active?'0':'1'?>">
<button type="submit"<?=cms_admin_icon_control($icon,$tr($active?'structure_disable':'structure_enable').' — '.$row['title'])?> data-display="<?=$active?'on':'off'?>" <?=$active||$row['available']?'':'disabled'?>><?=cms_admin_icon($icon)?></button>
</form></div></li><?php endforeach; ?></ul>
<?php else: ?><p class="dash-empty"><?=$h($tr('empty'))?></p><?php endif; ?>
</section>
<div class="dash-side"><section class="dash-section"><header><h2><?=$h($tr('dash_maintenance'))?></h2></header>
<ul class="dash-tools"><?php foreach([['mt_update','update.php','refresh'],['backup_files','core.php?view=backup_files','history'],['diagnostics','core.php?view=diagnostics','setting']] as [$label,$url,$icon]): ?>
<li><a href="<?=$h($url)?>"><?=cms_admin_icon($icon)?><?=$h($tr($label))?></a></li><?php endforeach; ?></ul></section>
<?php if($hasDigest): ?><section class="dash-section"><header><h2><?=$h($tr('publications'))?></h2></header><ul class="dash-tools">
<li><a href="<?=$h(sps_admin_module_url('news-digest').'&filter=ready')?>"><?=cms_admin_icon('public')?><?=$h($tr('dashboard_ready_news'))?></a></li>
<li><a href="<?=$h(sps_admin_module_url('news-digest','cfg').'#digest-sorting')?>"><?=cms_admin_icon('setting')?><?=$h($tr('admin_selection'))?></a></li></ul></section><?php endif; ?>
</div></div>
