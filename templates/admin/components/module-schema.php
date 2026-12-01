<?php if($schemaModel!==null): $schema=$schemaModel; ?>
<h2><?=cms_h(cms_t('j0493'))?></h2>
<dl class="module-info">
<dt><?=cms_h(cms_t('j0494'))?></dt><dd><?=cms_h(cms_t('schema_'.$schema['status']))?></dd>
<dt><?=cms_h(cms_t('j0495'))?></dt><dd><?=cms_h($schema['installed']?:'—')?></dd>
<dt><?=cms_h(cms_t('j0496'))?></dt><dd><?=cms_h($schema['target']?:'—')?></dd>
<dt><?=cms_h(cms_t('j0497'))?></dt><dd><?=cms_h(count($schema['tables']))?></dd>
</dl>
<?php if($schema['tables']): ?><details><summary><?=cms_h(cms_t('j0497'))?></summary><ul><?php foreach($schema['tables'] as $table): ?><li><code><?=cms_h($table)?></code></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php if(!empty($schema['steps'])): ?><details><summary><?=cms_h(cms_t('module_steps'))?></summary>
<?php foreach($schema['steps'] as $version=>$step): ?><h3>v<?=cms_h($version)?></h3><ul><?php foreach($step['operations'] as $op): ?><li><code><?=cms_h($op['op'].' · '.$op['name'])?></code></li><?php endforeach; ?></ul>
<small>SHA-256 <code style="overflow-wrap:anywhere"><?=cms_h($step['sha256'])?></code></small><?php endforeach; ?></details><?php endif; ?>
<?php if($schema['status']==='update'): ?><p role="status"><?=cms_h(cms_t('j0003'))?> <?php if(is_file(DR.'/install/index.php')): ?><a href="/install/"><?=cms_h(cms_t('mt_update'))?></a><?php else: ?><?=cms_h(cms_t('mt_folder_unpack'))?><?php endif; ?></p><?php endif; ?>
<?php if($schema['can_prepare']): ?>
<form method="post" action="modules.php">
<input type="hidden" name="csrf" value="<?=cms_h($schema['csrf'])?>">
<input type="hidden" name="act" value="schema"><input type="hidden" name="module" value="<?=cms_h($schema['module_id'])?>">
<button type="submit"><?=cms_h(cms_t('j0502'))?></button>
</form><?php endif; ?>
<p class="comment"><?=cms_h(cms_t('j0503'))?></p>
<?php endif; ?>
