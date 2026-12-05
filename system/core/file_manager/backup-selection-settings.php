<?php
if (($status??'')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/core/backup-selection.php';
$selected=$policy['scope']??[];
$labels=['all'=>cms_t('all'),'definition'=>cms_mt('file_manager','backup_definitions'),'records'=>cms_mt('file_manager','backup_records_translations'),'comments'=>cms_mt('file_manager','backup_records_comments'),'history'=>cms_mt('file_manager','backup_records_history'),'media'=>cms_mt('file_manager','backup_records_media'),'placements'=>cms_mt('file_manager','backup_placements_pages'),'access'=>cms_mt('file_manager','backup_access_assignments'),'receipts'=>cms_mt('file_manager','backup_records_receipts')];
try {$catalog=cms_db_exists()?cms_backup_catalog(cms_db()):null;}
catch(Throwable $error) {$catalog=null;error_log('CMS: backup inventory unavailable');}
$shown=[];
$pick=static function(string $key,string $label) use($selected,&$shown): void {
    $shown[$key]=true;
    ?><label style="display:inline-block;margin:.25rem .7rem .25rem 0"><input type="checkbox" name="scope[]" value="<?=cms_h($key)?>"<?=in_array($key,$selected,true)?' checked':''?>> <?=cms_h($label)?></label><?php
};
?>
<h2><?=cms_h(cms_mt('file_manager','backup_selective_heading'))?></h2>
<p><?=cms_h(cms_mt('file_manager','backup_selection_help'))?></p>
<?php if ($catalog===null): ?><p role="status"><?=cms_h(cms_mt('file_manager','backup_catalog_unavailable'))?></p><?php else: ?>
<form class="settings-fields" method="post" action="core.php?view=backup_files" data-backup-selection>
<?=sps_admin_csrf_input()?>
<p><label><input type="checkbox" name="enabled" value="1"<?=$policy['enabled']&&isset($policy['scope'])?' checked':''?>> <?=cms_h(cms_mt('file_manager','backup_daily_selection'))?></label></p>
<p><?=cms_h(sprintf(cms_mt('file_manager','backup_current_mode'),isset($policy['scope'])?cms_mt('file_manager','backup_mode_selection'):cms_mt('file_manager','backup_mode_emergency')))?></p>
<label><?=cms_h(cms_mt('file_manager','backup_selection_keep'))?> <input name="keep_dates" type="number" min="0" step="1" required value="<?=cms_h($policy['keep_dates'])?>"></label>
<fieldset><legend><?=cms_h(cms_mt('file_manager','backup_builder_structures'))?></legend>
<?php foreach($catalog['types'] as $type=>$t): ?>
<details><summary><?=cms_h($t['title'].' · '.$type)?></summary>
<div><?php foreach($labels as $part=>$label) $pick('content/'.$type.'/*/'.$part,$label); ?></div>
<?php foreach($t['sets'] as $key=>$set): ?>
<details><summary><?=cms_h($set['title'].' · '.$key)?></summary>
<?php foreach(array_diff_key($labels,['definition'=>true,'access'=>true]) as $part=>$label) $pick('content/'.$type.'/'.$key.'/'.$part,$label); ?>
</details><?php endforeach; ?>
</details><?php endforeach; ?>
</fieldset>
<fieldset><legend><?=cms_h(cms_mt('file_manager','backup_catalog_categories'))?></legend>
<?php foreach($catalog['sets'] as $key=>$set): ?>
<details><summary><?=cms_h($set['title'].' · '.$key.($set['parent']?' ← '.$set['parent']:''))?></summary>
<?php foreach(array_diff_key($labels,['access'=>true]) as $part=>$label) $pick('content/*/'.$key.'/'.$part,$label); ?>
</details><?php endforeach; ?>
</fieldset>
<fieldset><legend><?=cms_h(cms_mt('file_manager','backup_page_groups'))?></legend>
<?php foreach($catalog['pages'] as $uid=>$page): ?><details><summary><?=cms_h($page['name'].' · /'.$page['slug'])?></summary>
<?php foreach(['all'=>cms_t('all'),'definition'=>cms_mt('file_manager','backup_content_translations'),'placements'=>cms_mt('file_manager','backup_placements'),'media'=>cms_mt('file_manager','backup_page_files'),'history'=>cms_mt('file_manager','backup_page_history')] as $part=>$label) $pick('page/'.$uid.'/'.$part,$label); ?>
</details><?php endforeach; ?>
</fieldset>
<fieldset><legend><?=cms_h(cms_mt('file_manager','backup_module_system'))?></legend>
<?php foreach($catalog['modules'] as $id=>$m): ?>
<details><summary><?=cms_h($id.($m['deployed']?'':' ('.cms_mt('file_manager','backup_stored_data').')').' · '.$m['storage'] .' · '.cms_t('module_db_schema').' '.($m['version']??'—'))?></summary>
<p><?=cms_h(sprintf(cms_mt('file_manager','backup_module_services'),implode(', ',$m['uses'])?:'—',implode(', ',$m['requires'])?:'—'))?></p>
<div><?php if(cms_backup_module_scope_error($m,['module',$id,'all'])===null) $pick('module/'.$id.'/all',cms_mt('file_manager','backup_whole_module'));
else echo '<p class="comment">'.cms_h(cms_mt('file_manager','backup_module_uninitialized')).'</p>';
$pick('module/'.$id.'/placements',cms_mt('file_manager','backup_placements'));$pick('module/'.$id.'/media',cms_mt('file_manager','backup_attachments'));
foreach($m['shared'] as $shared) $pick('module/'.$id.'/'.$shared,$shared==='imports'?cms_mt('file_manager','backup_import_receipts'):cms_mt('file_manager','backup_delivery_receipts')); ?></div>
<?php foreach($m['groups']??[] as $group=>$definition): ?><details><summary><?=cms_h($group)?> (<?=count($definition['items'])?>)</summary>
<?php foreach($definition['items'] as $hash=>$item) $pick('module/'.$id.'/group/'.$group.'/'.$hash,($item['label']!==''?$item['label'].' · ':'').$item['id']); ?>
</details><?php endforeach; ?>
<?php foreach($m['records'] as $hash=>$key) $pick('module/'.$id.'/record/'.$hash,$key);
if ($m['storage']!=='records') foreach($m['tables'] as $table) $pick('module/'.$id.'/table/'.$table,$table); ?>
</details><?php endforeach; ?>
</fieldset>
<?php if ($stale=array_diff_key(array_fill_keys($selected,true),$shown)): ?><p role="alert"><?=cms_h(sprintf(cms_mt('file_manager','backup_stale_scope'),implode(', ',array_keys($stale))))?></p><?php endif; ?>
<p><?=cms_h(cms_mt('file_manager','backup_selection_warning'))?></p>
<input type="hidden" name="scope_json" value="">
<input type="hidden" name="complete" value="1">
<button name="action" value="save-selection"><?=cms_h(cms_mt('file_manager','backup_save_selection'))?></button>
<button name="action" value="create-selection"><?=cms_h(cms_mt('file_manager','backup_create_selection'))?></button>
</form>
<script type="module" src="/templates/admin/assets/backup-selection.js"></script>
<?php endif; ?>
