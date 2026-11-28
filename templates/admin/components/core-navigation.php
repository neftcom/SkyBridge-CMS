<?php $groups=cms_core_admin_groups();$group=cms_core_admin_group($view); ?>
<nav class="panel-tabs" aria-label="<?=cms_h(cms_t('core'))?>">
<?php foreach($groups as $id=>$views): ?><a href="core.php?view=<?=cms_h($views[0])?>" <?=$id===$group?'aria-current="page"':''?>><?=cms_h(cms_t($id))?></a><?php endforeach; ?>
</nav>
<?php if(count($groups[$group])>1): ?><nav class="panel-subtabs" aria-label="<?=cms_h(cms_t($group))?>">
<?php foreach($groups[$group] as $name): ?><a href="core.php?view=<?=cms_h($name)?>" <?=$view===$name?'aria-current="page"':''?>><?=cms_h(cms_t($name))?></a><?php endforeach; ?>
</nav><?php endif; ?>
