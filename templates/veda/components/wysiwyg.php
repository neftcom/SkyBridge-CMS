<?php
if (!defined('DR')||($status??'')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/core/wysiwyg.php';
$alternate=cms_wysiwyg_active();
?>
<script src="/templates/admin/assets/wysiwyg/editor.js?v=20261128" defer></script>
<?php if($alternate): ?>
<script src="/templates/admin/assets/wysiwyg/alternate.js?v=1" defer
    data-engines="<?=cms_h(implode(',',$alternate))?>" data-apply="<?=cms_h(cms_t('editor_apply'))?>"
    data-cancel="<?=cms_h(cms_t('editor_cancel'))?>" data-warning="<?=cms_h(cms_t('editor_warning'))?>"
    data-unavailable="<?=cms_h(cms_t('unavailable'))?>"></script>
<?php endif; ?>
