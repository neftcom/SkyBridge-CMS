<?php
// Result is an untrusted, schema-checked candidate, not HTML or a draft.
if (($status??'')!=='admin') {http_response_code(403);exit;}
?>
<section class="content"><h3><?=$t('document_vision_review')?> · <?=$h($result['source']['name'])?></h3>
<?php if(!empty($savedId)): ?><p><?=$t('document_vision_saved')?> · <a href="<?=$h('core.php?view=document_vision&saved='.$savedId)?>"><?=$h(substr($savedId,0,12))?></a></p><?php endif; ?>
<?php if(!empty($archive)): ?><p><?=$t('document_vision_historical')?></p><?php endif; ?>
<p>#<?=$h($result['source']['version'])?> · <?=$h($result['provider'])?> · <?=$h($result['model'])?></p>
<?php foreach($result['document']['pages'] as $page): ?>
<h4><?=$h(sprintf(cms_t('document_import_page'),$page['number']))?></h4>
<?php if(!$page['blocks']): ?><p><?=$t('document_vision_empty')?></p><?php endif; ?>
<?php foreach($page['blocks'] as $block): ?>
<?php if($block['uncertain']): ?><p role="status"><?=$t('document_vision_uncertain')?></p><?php endif; ?>
<?php if($block['type']==='table'): ?><div class="table-scroll"><table class="tables"><tbody>
<?php foreach($block['rows'] as $row): ?><tr><?php foreach($row as $cell): ?><td><?=$h($cell)?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div>
<?php elseif($block['type']==='heading'): ?><h5><?=$h($block['text'])?></h5>
<?php else: ?><pre class="table-scroll"><?=$h($block['text'])?></pre><?php endif; ?>
<?php endforeach; endforeach; ?>
<label>JSON<textarea rows="12" readonly><?=$h(json_encode($result['document'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT))?></textarea></label>
<?php if(!empty($savedId)): ?><p><a href="<?=$h('core.php?view=document_import&vision='.$savedId)?>"><?=$t('document_vision_import')?></a></p><form method="post" action="core.php?view=document_vision" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="archive_id" value="<?=$h($savedId)?>">
<label><input type="checkbox" name="confirm_delete" value="1" required> <?=$t('document_vision_delete_confirm')?></label>
<button name="action" value="delete-result"><?=$t('delete')?></button></form><?php endif; ?>
</section>
