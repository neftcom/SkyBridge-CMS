<?php
$t=static fn(string $id)=>cms_h(cms_t($id));
$state=$centre['state'];$v2=$centre['format']==='skybridge.cms.package-overview/2';
$interactive=$v2&&$state==='ready';$command=$centre['command']??null;
$link='sps_update_centre_url';
$submission=$centreSubmission??null;
$commands=$command===null?[]:[$command];
if($submission!==null&&($command===null||!sps_update_centre_same_command($submission,$command))) $commands[]=$submission;
$receipt=static function($row) use($t): string {
    if($row===null) return '—';
    return cms_h($row['version']).' · '.cms_h($row['build']).($row['schema']===null?'':' · '.$t('module_db_schema').' '.cms_h($row['schema']));
};
?>
<section class="content update-panel" aria-label="<?=$t('up_centre')?>">
<h2><?=$t('up_centre')?></h2>
<p role="status"><?=$t(sps_update_centre_state_label($state))?></p>
<p><?=$t('up_centre_help')?></p>
<?php if($v2): ?><p><?=$t('up_centre_actions_help')?></p><?php endif; ?>
<?php if(!empty($centreNotice)): ?><p role="status"><?=$t($centreNotice)?></p><?php endif; ?>
<?php foreach($commands as $item): ?>
<p role="status" data-centre-command="<?=cms_h($item['phase']??'unknown')?>">
<?=$t($item['operation']==='package-prepare'?'up_vendor_prepare_action':'mt_apply')?> ·
<?=$t($item['phase']===null?'up_centre_command_unknown':sps_update_centre_command_label($item['phase']))?>
<small class="admin-secondary"><code><?=cms_h($item['id'])?></code><?php if($item['id']!==$item['package_operation']): ?> · <code><?=cms_h($item['package_operation'])?></code><?php endif; ?></small>
</p>
<?php endforeach; ?>
<p><a class="button" href="<?=cms_h($link($cataloguePage,$historyPage))?>"><?=$t('mt_refresh')?></a></p>
<?php if(in_array($state,['ready','recovery_required'],true)): ?>
<section aria-label="<?=$t('package_catalog_title')?>">
<h3><?=$t('package_catalog_title')?></h3>
<?php if($centre['catalogue_generation']===null): ?>
<p role="status"><?=$t('up_centre_no_catalogue')?></p>
<?php else: ?>
<p><?=$t('up_centre_generation')?>: <?=cms_h($centre['catalogue_generation'])?></p>
<?php if(!$centre['catalogue']['rows']): ?><p role="status"><?=$t('empty')?></p><?php endif; ?>
<div class="table-scroll"><table class="tables"><thead><tr>
<th><?=$t('name')?></th><th><?=$t('package_catalog_installed')?></th><th><?=$t('package_catalog_available')?></th><th><?=$t('module_db_schema')?></th>
</tr></thead><tbody>
<?php foreach($centre['catalogue']['rows'] as $row): ?>
<tr><th scope="row"><?=$t(sps_update_centre_family_label($row['family']))?><small class="admin-secondary"><?=cms_h($row['component'])?></small></th>
<td><?=$receipt($row['source'])?></td><td><?=$receipt($row['target'])?></td>
<td><?=cms_h($row['backend']==='sqlite'?'SQLite':'PostgreSQL')?><small class="admin-secondary"><?=$t(sps_update_centre_effect_label($row['database_effect']))?></small>
<?php if($interactive&&!empty($row['can_prepare'])): $prepare=true;require __DIR__.'/update-centre-action.php'; endif; ?>
</td></tr>
<?php endforeach; ?>
</tbody></table></div>
<p><?php if($cataloguePage>1): ?><a href="<?=cms_h($link($cataloguePage-1,$historyPage))?>"><?=$t('previous')?></a> · <?php endif; ?><?=cms_h($cataloguePage)?><?php if($centre['catalogue']['more']&&$cataloguePage<2147483647): ?> · <a href="<?=cms_h($link($cataloguePage+1,$historyPage))?>"><?=$t('next')?></a><?php endif; ?></p>
<?php endif; ?>
</section>
<section aria-label="<?=$t('up_centre_history')?>">
<h3><?=$t('up_centre_history')?></h3>
<?php if(!$centre['history']['rows']): ?><p role="status"><?=$t('empty')?></p><?php endif; ?>
<div class="table-scroll"><table class="tables"><thead><tr>
<th><?=$t('name')?></th><th><?=$t('package_catalog_installed')?></th><th><?=$t('package_catalog_available')?></th><th><?=$t('status')?></th>
</tr></thead><tbody>
<?php foreach($centre['history']['rows'] as $row): ?>
<tr><th scope="row"><?=$t(sps_update_centre_family_label($row['family']))?><small class="admin-secondary"><?=cms_h($row['component'])?></small><small class="admin-secondary"><code><?=cms_h($row['operation'])?></code></small></th>
<td><?=$receipt($row['source'])?></td><td><?=$receipt($row['target'])?></td>
<td><?=$t(sps_update_centre_state_label($row['state']))?><small class="admin-secondary"><?=cms_h(gmdate('Y-m-d H:i:s',$row['created_at']))?> UTC</small><small class="admin-secondary"><?=cms_h($row['backend']==='sqlite'?'SQLite':'PostgreSQL')?> · <?=$t(sps_update_centre_effect_label($row['database_effect']))?></small>
<?php if($interactive&&!empty($row['can_apply'])): $prepare=false;require __DIR__.'/update-centre-action.php'; endif; ?>
</td></tr>
<?php endforeach; ?>
</tbody></table></div>
<p><?php if($historyPage>1): ?><a href="<?=cms_h($link($cataloguePage,$historyPage-1))?>"><?=$t('previous')?></a> · <?php endif; ?><?=cms_h($historyPage)?><?php if($centre['history']['more']&&$historyPage<2147483647): ?> · <a href="<?=cms_h($link($cataloguePage,$historyPage+1))?>"><?=$t('next')?></a><?php endif; ?></p>
</section>
<?php endif; ?>
</section>
