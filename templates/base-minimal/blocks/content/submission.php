<?php if($m['submission']): $sub=$m['submission']; ?><details><summary><?=cms_h(cms_t($m['mode']==='forum'?'content_topic_new':'content_new_entry'))?></summary><form action="/block-action.php" method="post" class="base-form">
<?php require dirname(__DIR__).'/action-fields.php'; ?><input type="hidden" name="act" value="content_submit"><input type="hidden" name="type_revision" value="<?=cms_h($sub['revision'])?>">
<label><?=cms_h(cms_t('title'))?><input name="title" required></label>
<label><?=cms_h(cms_t('description'))?><textarea name="summary" rows="2"></textarea></label>
<label><?=cms_h(cms_t('message'))?><textarea name="body" rows="5" required></textarea></label>
<?php foreach($sub['fields'] as $key=>$field): ?><label><?=cms_h($field['title'])?><?=!$sub['pending']&&$field['required']?' *':''?>
<?php if(cms_content_choice_type($field['field_type'])): $choiceField=$field;$choiceKey=$key;$choiceValue='';$choiceLocale=cms_content_locale();require dirname(__DIR__,3).'/components/content-choice-input.php'; ?>
<?php elseif($field['field_type']==='textarea'): ?><textarea name="values[<?=cms_h($key)?>]"></textarea>
<?php elseif($field['field_type']==='boolean'): ?><select name="values[<?=cms_h($key)?>]"><option value="">—</option><option value="1"><?=cms_h(cms_t('yes'))?></option><option value="0"><?=cms_h(cms_t('no'))?></option></select>
<?php else: ?><input name="values[<?=cms_h($key)?>]" type="<?=cms_h(in_array($field['field_type'],['date','url','email'],true)?$field['field_type']:'text')?>">
<?php endif; ?></label><?php endforeach; ?>
<?php if($sub['pending']): ?><p><?=cms_h(cms_t('content_pending'))?></p><?php endif; ?>
<input type="hidden" name="complete" value="1"><button><?=cms_h(cms_t('save'))?></button></form></details><?php endif; ?>
<?php if($m['login_submit']&&$m['login']): ?><p><a href="<?=cms_h($m['login'])?>"><?=cms_h(cms_t('login'))?></a></p><?php endif; ?>
