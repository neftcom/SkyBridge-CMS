<?php if (!defined('DR')||($status??'')!=='admin') {http_response_code(403);return;} ?>
<div class="panel-nav-group media-folder-tree" aria-label="<?=cms_h(cms_mt('file_manager','folders_site'))?>">
<small><?=cms_h(cms_mt('file_manager','folders_site'))?></small>
<?php foreach($folderTree['trail'] as $node): ?>
<a class="media-tree-trail" href="<?=cms_h($node['href'])?>" <?=$node['current']?'aria-current="page"':''?>><?=cms_admin_icon($node['current']?'files':'tree')?><span><?=cms_h($node['title'])?></span></a>
<?php endforeach; ?>
<?php if($folderTree['children']): ?><div class="panel-nav-children">
<?php foreach($folderTree['children'] as $node): ?><a href="<?=cms_h($node['href'])?>"><?=cms_admin_icon('files')?><span><?=cms_h($node['title'])?></span></a><?php endforeach; ?>
<?php if($folderTree['pages']>1): ?><div class="media-tree-pager">
<?php foreach(['previous'=>'back','next'=>'right'] as $key=>$icon): if($folderTree[$key]!==null): ?><a href="<?=cms_h($folderTree[$key])?>"<?=cms_admin_icon_control($icon,cms_t($key))?>><?=cms_admin_icon($icon)?></a><?php endif; endforeach; ?>
<small><?=$folderTree['page']?> / <?=$folderTree['pages']?></small></div><?php endif; ?></div><?php endif; ?>
</div>
