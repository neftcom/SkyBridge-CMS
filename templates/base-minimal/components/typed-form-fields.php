<?php require_once __DIR__.'/field-control.php';foreach($fields as $key=>$field): ?>
<label><?=cms_h($field['label'])?><?=cms_field_control('values['.$key.']',$field+['rows'=>5])?></label>
<?php endforeach; ?>
