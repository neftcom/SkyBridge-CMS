<?php $layout=$c['component_layout'];$componentFields=$c['component_fields'];$options=cms_component_options(); ?>
<details>
<summary><?=$h($tr('components'))?> · <?=$h($tr('content_component'))?></summary>
<p><?=$h($tr('component_help'))?> <a href="core.php?view=components"><?=$h($tr('components'))?></a></p>
<form method="post" action="<?=$h($base)?>" class="core-field-form" data-component-editor>
<?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="save_component">
<input type="hidden" name="entry_id" value="<?=$h($e['entry_id'])?>">
<input type="hidden" name="revision" value="<?=$h($e['revision'])?>">
<input type="hidden" name="type_revision" value="<?=$h($type['revision'])?>">
<input type="hidden" name="component_json" data-component-json value="<?=$h(json_encode($layout,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))?>">
<div class="component-editor-options">
<?php foreach(['direction','align','gap'] as $setting): ?>
<label><?=$h($tr('component_'.$setting))?><select data-layout-key="<?=$h($setting)?>">
<?php foreach($options[$setting] as $choice): ?><option value="<?=$h($choice)?>" <?=$layout[$setting]===$choice?'selected':''?>><?=$h($tr('component_value_'.$choice))?></option><?php endforeach; ?>
</select></label>
<?php endforeach; ?>
</div>
<div data-component-elements></div>
<template data-component-template>
<fieldset class="component-editor-element">
<legend><?=$h($tr('component_role'))?> · <span data-component-depth></span></legend>
<div class="component-editor-options">
<label><?=$h($tr('component_field'))?><select data-element-key="field">
<?php foreach($componentFields as $fieldKey=>$definition): ?><option value="<?=$h($fieldKey)?>" data-kind="<?=$h($definition['field_type'])?>"><?=$h($definition['title'])?> · <?=$h($fieldKey)?></option><?php endforeach; ?>
</select></label>
<label><?=$h($tr('component_role'))?><select data-element-key="role">
<?php foreach($options['role'] as $choice): ?><option value="<?=$h($choice)?>"><?=$h($tr('component_value_'.$choice))?></option><?php endforeach; ?>
</select></label>
<label data-for-role="button image"><?=$h($tr('component_label_field'))?><select data-element-key="label_field"><option value=""><?=$h($tr('component_default_label'))?></option>
<?php foreach($componentFields as $fieldKey=>$definition): if(!in_array($definition['field_type'],['text','textarea'],true)) continue; ?><option value="<?=$h($fieldKey)?>"><?=$h($definition['title'])?> · <?=$h($fieldKey)?></option><?php endforeach; ?>
</select></label>
<?php foreach(['variant','size','icon','action'] as $setting): ?>
<label data-for-role="<?=$setting==='size'?'button image':'button'?>"><?=$h($tr('component_'.$setting))?><select data-element-key="<?=$h($setting)?>">
<?php foreach($options[$setting] as $choice): ?><option value="<?=$h($choice)?>"><?=$h($tr('component_value_'.$choice))?></option><?php endforeach; ?>
</select></label>
<?php endforeach; ?>
<label data-for-role="button"><?=$h($tr('component_color'))?><input data-element-key="color" placeholder="#24569a" pattern="#[a-fA-F0-9]{6}" maxlength="7"></label>
</div>
<p role="alert" data-component-field-error hidden><?=$h($tr('component_invalid_field'))?></p>
<div class="core-inline">
<button type="button" data-component-edit="up"><?=$h($tr('component_move_up'))?></button>
<button type="button" data-component-edit="down"><?=$h($tr('component_move_down'))?></button>
<button type="button" data-component-edit="indent"><?=$h($tr('component_indent'))?></button>
<button type="button" data-component-edit="outdent"><?=$h($tr('component_outdent'))?></button>
<button type="button" data-component-edit="remove"><?=$h($tr('delete'))?></button>
</div>
</fieldset>
</template>
<template data-component-group-template>
<fieldset class="component-editor-element component-editor-group">
<legend><?=$h($tr('component_group'))?> · <span data-component-depth></span></legend>
<div class="component-editor-options">
<?php foreach(['direction','align','gap'] as $setting): ?>
<label><?=$h($tr('component_'.$setting))?><select data-element-key="<?=$h($setting)?>">
<?php foreach($options[$setting] as $choice): ?><option value="<?=$h($choice)?>"><?=$h($tr('component_value_'.$choice))?></option><?php endforeach; ?>
</select></label>
<?php endforeach; ?>
</div>
<div class="core-inline">
<button type="button" data-component-edit="up"><?=$h($tr('component_move_up'))?></button>
<button type="button" data-component-edit="down"><?=$h($tr('component_move_down'))?></button>
<button type="button" data-component-edit="indent"><?=$h($tr('component_indent'))?></button>
<button type="button" data-component-edit="outdent"><?=$h($tr('component_outdent'))?></button>
<button type="button" data-component-edit="remove"><?=$h($tr('delete'))?></button>
</div>
</fieldset>
</template>
<div class="core-inline"><button type="button" data-component-add>+ <?=$h($tr('add'))?></button>
<button type="button" data-component-add-group>+ <?=$h($tr('component_group'))?></button>
<input type="hidden" name="complete" value="1"><button data-component-save disabled><?=$h($tr('save'))?></button></div>
</form>
</details>
<script type="module" src="/templates/admin/assets/component-editor.js?v=2"></script>
