<?php
if (!defined('DR')||($status??'')!=='admin') {http_response_code(403);return;}
$h='cms_h';$tr='cms_t';
?>
<?php foreach($dashboardAlerts as [$message,$label,$url]): ?><p class="dash-alert" role="alert"><?=$h($tr($message))?> <?php if($url!==null): ?><a href="<?=$h($url)?>"><?=$h($tr($label))?></a><?php endif; ?></p><?php endforeach; ?>
<?php if (is_string($dashboardThemeLinks??null)) require $dashboardThemeLinks; ?>
<div class="dash-grid<?=$hasDigest?' dash-grid-with-side':''?>">
<section class="dash-section" id="sections">
<header><h2><?=$h($tr('nav_sections'))?></h2></header>
<?php if($sections): ?><ul class="dash-sections">
<?php foreach($sections as $row): $active=$row['active'];$icon=$active?'eye-off':'eye'; ?>
<li><div class="dash-section-name"><strong><?=$h($row['title'])?></strong>
<small class="dash-structure-address"><?=$h($row['address'])?></small>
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
<?php if($hasDigest): ?><div class="dash-side"><section class="dash-section"><header><h2><?=$h($tr('publications'))?></h2></header><ul class="dash-tools">
<li><a href="<?=$h(sps_admin_module_url('news-digest').'&filter=ready')?>"><?=cms_admin_icon('public')?><?=$h($tr('dashboard_ready_news'))?></a></li>
<li><a href="<?=$h(sps_admin_module_url('news-digest','cfg').'#digest-sorting')?>"><?=cms_admin_icon('setting')?><?=$h($tr('admin_selection'))?></a></li></ul></section></div><?php endif; ?>
</div>
