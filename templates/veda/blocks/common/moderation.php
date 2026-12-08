<?php
$inline=$m['inline']??null;
if (!$inline) return;
require_once dirname(__DIR__,2).'/components/field-control.php';
$isReply=$subject['kind']==='comment';
$identity=$inline['identity']+['revision'=>$subject['revision']];
if ($isReply) $identity['comment_id']=$subject['id'];
$state=$subject['state']==='archived'?'hidden':$subject['state'];
?>
<details class="cms-inline-moderation"><summary><?=cms_h(cms_t('edit'))?> · <?=cms_h(cms_t('content_'.$state))?></summary>
<?php if($inline['edit']): ?><form action="/block-action.php" method="post" class="base-form">
<?=cms_field_hidden($identity+['command'=>$isReply?'scope_edit_comment':'scope_edit_entry','type_revision'=>$inline['type_revision']])?>
<?php if($isReply): ?><label><?=cms_h(cms_t('body'))?><textarea name="body" required><?=cms_h($subject['body'])?></textarea></label>
<?php else: ?><?=cms_content_input_controls(cms_content_editor_fields(false),$inline['source'])?>
<?php foreach($inline['fields'] as $key=>$field): ?><label><?=cms_h($field['title'])?><?=cms_material_control($field,$key,$inline['values'][$key]??'',cms_content_locale())?></label><?php endforeach; endif; ?>
<button><?=cms_h(cms_t('save'))?></button></form><?php endif; ?>
<?php if($inline['moderate']): ?><form action="/block-action.php" method="post" class="base-form">
<?=cms_field_hidden($identity+['command'=>$isReply?'scope_moderate_comment':'scope_moderate_entry'])?>
<?=cms_content_moderation_controls($subject)?><button><?=cms_h(cms_t('save'))?></button></form><?php endif; ?>
</details>
