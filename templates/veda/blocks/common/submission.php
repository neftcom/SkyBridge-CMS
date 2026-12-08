<?php if($m['submission']): $sub=$m['submission']; ?><details id="block-<?=cms_h($form['id'])?>-submit"<?=($_GET['new_entry']??null)===(string)$form['id']?' open':''?>><summary><?=cms_h(cms_t($m['mode']==='forum'?'content_topic_new':'content_new_entry'))?></summary><form action="/block-action.php" method="post" class="base-form">
<?php require dirname(__DIR__).'/action-fields.php'; ?><input type="hidden" name="act" value="content_submit"><input type="hidden" name="type_revision" value="<?=cms_h($sub['revision'])?>">
<?php if(!empty($sub['subforum'])): ?><input type="hidden" name="subforum" value="<?=cms_h($sub['subforum'])?>"><?php endif; ?>
<?php require_once dirname(__DIR__,2).'/components/field-control.php';echo cms_content_input_controls($sub['system']); ?>
<?=cms_content_author_controls($sub['fields'],cms_content_locale(),!$sub['pending'])?>
<?php if($sub['pending']): ?><p><?=cms_h(cms_t('content_pending'))?></p><?php endif; ?>
<input type="hidden" name="complete" value="1"><button><?=cms_h(cms_t('save'))?></button></form></details><?php endif; ?>
<?php if($m['mode']!=='forum'&&$m['login_submit']&&$m['login']): ?><p><a href="<?=cms_h($m['login'])?>"><?=cms_h(cms_t('login'))?></a></p><?php endif; ?>
