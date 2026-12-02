<p><?=cms_h(cms_t('admin_vendor_help'))?></p>
<form method="post" action="core.php?view=editors" class="core-field-form">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="save_editors"><input type="hidden" name="revision" value="<?=cms_h($vm['editors']['revision'])?>">
<div class="structure-table"><table class="tables"><thead><tr><th><?=cms_h(cms_t('name'))?></th><th><?=cms_h(cms_t('admin_vendor_category'))?></th><th><?=cms_h(cms_t('status'))?></th><th><?=cms_h(cms_t('structure_actions'))?></th></tr></thead><tbody>
<?php foreach($vm['vendors'] as $row): ?><tr><td><strong><?=cms_h($row['name'])?></strong><small class="admin-secondary"><?=cms_h($row['directory'])?>/</small><?php if($row['version']!==''): ?><small class="admin-secondary"><?=cms_h($row['version'])?></small><?php endif; ?></td>
<td><?=cms_h(cms_t($row['category']))?></td><td><?=cms_h(cms_t($row['state']))?></td><td>
<?php if($row['adapter']==='editor'): ?><label class="core-inline"><input type="checkbox" name="enabled[]" value="<?=cms_h($row['id'])?>" aria-label="<?=cms_h(cms_t('enabled').' '.$row['name'])?>" <?=$row['enabled']&&$row['ready']?'checked':''?> <?=$row['ready']?'':'disabled'?>></label>
<?php elseif($row['adapter']==='native'): ?><span><?=cms_h(cms_t('enabled'))?></span><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div><button type="submit"<?=cms_admin_icon_control('save',cms_t('save'))?>><?=cms_admin_icon('save')?></button>
</form>
<p class="comment"><?=cms_h(cms_t('editor_assets'))?></p>
