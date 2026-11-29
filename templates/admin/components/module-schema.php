<?php if($schemaModel!==null): $schema=$schemaModel; ?>
<h2><?=cms_h(cms_t('module_db_schema'))?></h2>
<dl class="module-info">
<dt><?=cms_h(cms_t('schema_status'))?></dt><dd><?=cms_h(cms_t('schema_'.$schema['status']))?></dd>
<dt><?=cms_h(cms_t('schema_installed'))?></dt><dd><?=cms_h($schema['installed']?:'—')?></dd>
<dt><?=cms_h(cms_t('schema_target'))?></dt><dd><?=cms_h($schema['target']?:'—')?></dd>
<dt><?=cms_h(cms_t('schema_tables'))?></dt><dd><?=cms_h(count($schema['tables']))?></dd>
</dl>
<?php if($schema['tables']): ?><details><summary><?=cms_h(cms_t('schema_tables'))?></summary><ul><?php foreach($schema['tables'] as $table): ?><li><code><?=cms_h($table)?></code></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php if($schema['status']==='update'): ?><p role="status"><?=cms_h(cms_t('schema_maintenance'))?> <code>php system/cli/database-update.php plan</code></p><?php endif; ?>
<?php if($schema['can_prepare']): ?>
<form method="post" action="modules.php">
<input type="hidden" name="csrf" value="<?=cms_h($schema['csrf'])?>">
<input type="hidden" name="act" value="schema"><input type="hidden" name="module" value="<?=cms_h($schema['module_id'])?>">
<button type="submit"><?=cms_h(cms_t('schema_prepare'))?></button>
</form><?php endif; ?>
<p class="comment"><?=cms_h(cms_t('schema_preserve'))?></p>
<?php endif; ?>
