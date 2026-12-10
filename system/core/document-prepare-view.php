<?php
// SPDX-License-Identifier: MIT
// Presentation of the existing owner scheduler projection and control forms.
function cms_document_prepare_view_offset($value): int {
    if (!is_string($value)||!preg_match('/^(?:0|[1-9][0-9]*)$/D',$value)) return 0;
    $offset=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>PHP_INT_MAX-25]]);
    return $offset===false?0:$offset;
}
function cms_document_prepare_view_ranges(array $ranges): string {
    return implode(', ',array_map(static fn(array $r): string =>$r[0]===$r[1]?(string)$r[0]:$r[0].'–'.$r[1],$ranges));
}
function cms_document_prepare_view_state(string $state): string {
    return match($state) {
        'queued'=>'document_prepare_queued','leased'=>'document_prepare_leased',
        'paused'=>'document_prepare_paused','completed'=>'document_prepare_completed',
        'denied'=>'document_prepare_denied','cancelled'=>'document_prepare_cancelled',
        default=>'unavailable'
    };
}
function cms_document_prepare_view_issue(?string $issue): string {
    return match($issue) {
        'busy'=>'document_prepare_busy','changed'=>'document_prepare_changed','invalid-selection'=>'document_prepare_invalid_selection',
        'unavailable','failed','unsupported','error'=>'document_prepare_issue',
        default=>'unavailable'
    };
}
function cms_document_prepare_view_actions(array $item): array {
    return match($item['state']) {
        'queued','leased'=>['pause','cancel'],
        'paused'=>['resume','cancel'],
        'denied'=>($item['progress']['next_page']!==null&&$item['progress']['issue']!==null&&$item['progress']['issue']!=='changed')?['retry']:[],
        default=>[]
    };
}
function cms_document_prepare_view_render(array $list,int $offset,string $notice='',string $error='',?string $submissionKey=null): void {
    $h='cms_h';$t=static fn($key)=>cms_h(cms_t($key));$url='core.php?view=document_prepare';
    ?>
<section class="content">
<h2><?=$t('document_prepare')?></h2>
<p><?=$t('document_prepare_help')?></p>
<?php if($notice!==''): ?><p role="status"><?=$h($notice)?></p><?php endif; ?>
<?php if($error!==''): ?><p role="alert"><?=$h($error)?></p><?php endif; ?>
<p><a href="<?=$h($url.'&offset='.$offset)?>"><?=$t('admin_icon_refresh')?></a> · <a href="core.php?view=document_vision"><?=$t('document_vision')?></a></p>
<?php if($submissionKey!==null): ?>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="action" value="submit"><input type="hidden" name="request_key" value="<?=$h($submissionKey)?>">
<label><?=$t('files')?> (PDF)<input id="document-prepare-source" name="source" placeholder="/files/…" required></label>
<button type="button" data-file-field="document-prepare-source"><?=$t('files')?></button>
<label><?=$t('document_prepare_selection')?> <input name="selection" value="all" maxlength="65536" required></label>
<p><?=$t('document_prepare_selection_help')?></p><button type="submit"><?=$t('document_prepare_submit')?></button></form><?php endif; ?>
<?php if(!$list['items']): ?><p><?=$t('empty')?></p><?php else: ?>
<div class="table-scroll"><table class="tables"><thead><tr><th><?=$t('files')?></th><th><?=$t('pages')?></th><th><?=$t('status')?></th><th><?=$t('document_prepare_progress')?></th><th><?=$t('document_prepare_control')?></th></tr></thead><tbody>
<?php foreach($list['items'] as $item): $plan=$item['plan'];$p=$item['progress'];$inspection=($item['stage']??null)==='inspect'; ?>
<tr><td><code><?=$h($plan['source']['address'])?></code><br>#<?=$h($plan['source']['version'])?><br><small><?=$h($item['job_id'])?> · r<?=$h($item['revision'])?></small></td>
<td><?=$h($inspection?$plan['selection']:cms_document_prepare_view_ranges($plan['ranges']))?></td>
<td><?=$t(cms_document_prepare_view_state($item['state']))?><?php if($p['issue']!==null): ?><br><small><?=$t(cms_document_prepare_view_issue($p['issue']))?></small><?php endif; ?></td>
<td><?php if($inspection): ?><?=$t('document_prepare_inspection')?><?php if($item['child_job_id']!==null): ?><br><small><?=$t('document_prepare_child')?>: <?=$h($item['child_job_id'])?> · <?=$h($item['page_count'])?> <?=$t('pages')?></small><?php endif; ?>
<?php else: ?><progress max="<?=$h($p['total'])?>" value="<?=$h($p['ready'])?>" aria-label="<?=$t('document_prepare_progress')?>"></progress> <?=$h($p['ready'])?> / <?=$h($p['total'])?>
<?php if($p['next_page']!==null): ?><br><small><?=$h(sprintf(cms_t('document_prepare_next_page'),$p['next_page']))?></small><?php endif; ?><?php endif; ?></td>
<td><?php if($actions=cms_document_prepare_view_actions($item)): ?>
<form method="post" action="<?=$h($url.'&offset='.$offset)?>"><?=sps_admin_csrf_input()?>
<input type="hidden" name="job" value="<?=$h($item['job_id'])?>">
<input type="hidden" name="revision" value="<?=$h($item['revision'])?>">
<select name="action" aria-label="<?=$t('document_prepare_control')?>" required><option value="" selected disabled><?=$t('document_prepare_control')?></option>
<?php foreach($actions as $action): ?><option value="<?=$h($action)?>"><?=$t('document_prepare_action_'.$action)?></option><?php endforeach; ?></select>
<button type="submit"><?=$t('document_prepare_apply')?></button></form><?php else: ?>—<?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<?php if($offset>0): ?><a href="<?=$h($url.'&offset='.max(0,$offset-25))?>"><?=$t('previous')?></a><?php endif; ?>
<?php if($list['more']): ?><a href="<?=$h($url.'&offset='.($offset+25))?>"><?=$t('next')?></a><?php endif; ?>
</section>
<?php
}
