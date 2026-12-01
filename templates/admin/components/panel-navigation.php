<?php if (!defined('DR')||($status??'')!=='admin') {http_response_code(403);return;} ?>
<?php $panelAreas=sps_panel_links(); ?>
<nav class="panel-nav" aria-label="<?=cms_h(cms_t('panel'))?>">
<details open class="panel-drawer" data-panel-drawer>
<summary aria-label="<?=cms_h(cms_t('panel_navigation'))?>" title="<?=cms_h(cms_t('panel_navigation'))?>"><?=cms_admin_icon('menu')?><span><?=cms_h(cms_t('panel_navigation'))?></span><?=cms_admin_icon('down')?></summary>
<div class="panel-nav-group panel-domains">
<?php foreach($panelAreas as $key=>[$title,$href,$icon]): ?>
<a href="<?=cms_h($href)?>" <?=$panelActive===$key?'aria-current="location"':''?>><?=cms_admin_icon($icon)?><span><?=cms_h($title)?></span></a>
<?php endforeach; ?></div>
<?php if($panelLayout['children']): ?><div class="panel-nav-group panel-branch">
<div class="panel-nav-current"><?=cms_h($panelAreas[$panelActive][0])?></div><div class="panel-nav-children">
<?php foreach($panelLayout['children'] as $child=>[$label,$url]): ?>
<?php if($panelLayout['current']===$child&&$panelLayout['routes']): ?><div class="panel-nav-route-group"><small><?=cms_h($label)?></small>
<?php foreach($panelLayout['routes'] as $route=>[$caption,$target]): ?><a href="<?=cms_h($target)?>" <?=$panelLayout['routeActive']===$route?'aria-current="page"':''?>><?=cms_h($caption)?></a><?php endforeach; ?></div>
<?php else: ?><a href="<?=cms_h($url)?>" <?=$panelLayout['current']===$child?'aria-current="page"':''?>><?=cms_h($label)?></a><?php endif; ?>
<?php endforeach; ?></div></div><?php endif; ?>
<?php if($selected=$panelLayout['selected']): ?><div class="panel-nav-group"><small><?=cms_h(cms_t('admin_current_structure'))?></small><a href="<?=cms_h($selected['back'][1])?>"><?=cms_admin_icon('back')?><span><?=cms_h($selected['back'][0])?></span></a><div class="panel-nav-current"><?=cms_h($selected['title'])?></div><div class="panel-nav-children"><?php foreach($selected['links'] as $child=>[$label,$url]): ?><a href="<?=cms_h($url)?>" <?=$selected['active']===$child?'aria-current="page"':''?>><?=cms_h($label)?></a><?php endforeach; ?></div></div><?php endif; ?>
<?php if($moduleContext=$panelLayout['moduleContext']): ?><div class="panel-nav-group"><small><?=cms_h(cms_t('modules'))?></small><div class="panel-nav-current"><?=cms_h($moduleContext['title'])?></div><a href="<?=cms_h($moduleContext['back'])?>"><?=cms_admin_icon('back')?><span><?=cms_h(cms_t('list'))?></span></a>
<?php foreach($moduleContext['links'] as [$label,$url]): ?><a href="<?=cms_h($url)?>"><?=cms_admin_icon('external')?><span><?=cms_h($label)?></span></a><?php endforeach; ?></div><?php endif; ?>
<?php if(isset($folderTree)): require __DIR__.'/folder-tree.php'; endif; ?>
</details></nav>
