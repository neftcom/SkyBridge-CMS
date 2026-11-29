<?php if($m['submission']): $sub=$m['submission']; ?><details><summary><?=cms_h(cms_t($m['mode']==='forum'?'content_topic_new':'content_new_entry'))?></summary><form action="/block-action.php" method="post" class="base-form">
<?php require dirname(__DIR__).'/action-fields.php'; ?><input type="hidden" name="act" value="content_submit"><input type="hidden" name="type_revision" value="<?=cms_h($sub['revision'])?>">
<label><?=cms_h(cms_t('title'))?><input name="title" required></label>
<label><?=cms_h(cms_t('description'))?><textarea name="summary" rows="2"></textarea></label>
<label><?=cms_h(cms_t('message'))?><textarea name="body" rows="5" required></textarea></label>
<?php foreach($sub['fields'] as $key=>$field): ?><label><?=cms_h($field['title'])?><?=!$sub['pending']&&$field['required']?' *':''?>
<?php require_once dirname(__DIR__,3).'/components/field-control.php';echo cms_material_control($field,$key,'',cms_content_locale()); ?>
</label><?php endforeach; ?>
<?php if($sub['pending']): ?><p><?=cms_h(cms_t('content_pending'))?></p><?php endif; ?>
<input type="hidden" name="complete" value="1"><button><?=cms_h(cms_t('save'))?></button></form></details><?php endif; ?>
<?php if($m['login_submit']&&$m['login']): ?><p><a href="<?=cms_h($m['login'])?>"><?=cms_h(cms_t('login'))?></a></p><?php endif; ?>
