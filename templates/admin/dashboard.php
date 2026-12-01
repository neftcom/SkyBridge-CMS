<?php
if (!defined('DR')||($status??'')!=='admin') {http_response_code(403);return;}
$h='cms_h';$tr='cms_t';
?>
<div class="dash-actions">
<a class="button dash-primary" href="core.php?view=content_records&amp;new_entry=1"><?=cms_admin_icon('plus')?><?=$h($tr('dash_add_record'))?></a>
<a class="button" href="core.php?view=content_records&amp;ctype=page&amp;create_page=1"><?=cms_admin_icon('plus')?><?=$h($tr('dash_add_page'))?></a>
</div>
<?php foreach($dashboardAlerts as [$message,$label,$url]): ?><p class="dash-alert" role="alert"><?=$h($tr($message))?> <?php if($url!==null): ?><a href="<?=$h($url)?>"><?=$h($tr($label))?></a><?php endif; ?></p><?php endforeach; ?>
<div class="dash-grid">
<section class="dash-section">
<header><h2><?=$h($tr('nav_sections'))?></h2><a href="core.php?view=site_builder"><?=$h($tr('work_builder'))?></a></header>
<?php if($catalog['items']): ?><ul class="dash-sections">
<?php foreach($catalog['items'] as $row): ?><li>
<a class="dash-records" href="<?=$h($row['records'])?>"><strong><?=$h($row['title'])?></strong><small><?=$h($tr($row['active']?'enabled':'j0261'))?></small></a>
<div class="dash-row-actions"><?php if($row['active']): ?><a href="<?=$h($row['records'].'&new_entry=1')?>"<?=cms_admin_icon_control('plus',$tr('dash_add_record').' · '.$row['title'])?>><?=cms_admin_icon('plus')?></a><?php endif; ?>
<a href="<?=$h($row['settings'])?>"<?=cms_admin_icon_control('setting',$tr('settings').' · '.$row['title'])?>><?=cms_admin_icon('setting')?></a></div>
</li><?php endforeach; ?></ul>
<?php if($catalog['pages']>1): ?><nav class="dash-pager" aria-label="<?=$h($tr('pages'))?>">
<?php if($catalog['page']>1): ?><a href="?p=<?=$catalog['page']-1?>"><?=$h($tr('previous'))?></a><?php endif; ?><span aria-current="page"><?=$catalog['page']?> / <?=$catalog['pages']?></span>
<?php if($catalog['page']<$catalog['pages']): ?><a href="?p=<?=$catalog['page']+1?>"><?=$h($tr('next'))?></a><?php endif; ?></nav><?php endif; ?>
<?php else: ?><p class="dash-empty"><a href="core.php?view=site_builder"><?=$h($tr('j0176'))?></a></p><?php endif; ?>
</section>
<div class="dash-side"><section class="dash-section"><header><h2><?=$h($tr('dash_maintenance'))?></h2></header>
<p class="dash-version">SkyBridge CMS <?=$h(VERSION)?> · <?=$h($tr('dash_build'))?> <?=$h($build)?></p>
<ul class="dash-tools"><?php foreach([['mt_update','update.php','refresh'],['backup_files','core.php?view=backup_files','history'],['diagnostics','core.php?view=diagnostics','setting']] as [$label,$url,$icon]): ?>
<li><a href="<?=$h($url)?>"><?=cms_admin_icon($icon)?><?=$h($tr($label))?></a></li><?php endforeach; ?></ul></section>
<?php if($hasDigest): ?><section class="dash-section"><header><h2><?=$h($tr('publications'))?></h2></header><ul class="dash-tools">
<li><a href="<?=$h(sps_admin_module_url('news-digest').'&filter=ready')?>"><?=cms_admin_icon('public')?><?=$h($tr('dashboard_ready_news'))?></a></li>
<li><a href="<?=$h(sps_admin_module_url('news-digest','cfg').'#digest-sorting')?>"><?=cms_admin_icon('setting')?><?=$h($tr('admin_selection'))?></a></li></ul></section><?php endif; ?>
</div></div>
