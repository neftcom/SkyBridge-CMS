<?php
$choices=['navigation'=>[
    'label'=>'nav_form','name'=>'view','forms'=>$nav['views']??[],
    'selected'=>$scope===''?$options['view']:($options['sections'][$scope]??'')
]];
if ($g['group_id']==='gorizont') foreach ($nav['widget_forms']??[] as $key=>$spec) {
    $choices[$key]=$spec+['name'=>'widgets['.$key.']','selected'=>$scope===''
        ?($options['widgets'][$key]??''):($options['section_widgets'][$scope][$key]??'')];
}
$formAttr=$formId===null?'':' form="'.$h($formId).'"';
foreach ($choices as $key=>$choice):
    $selected=$choice['selected'];$label=$tr($choice['label']); ?>
<div class="nav-form-row"><label><?=$h($label)?>
<select<?=$formAttr?> name="<?=$h($choice['name'])?>">
<?php if($scope!==''||$key!=='navigation'): ?><option value=""><?=$h($tr($scope===''?'content_auto':'nav_inherit'))?></option><?php endif; ?>
<?php if($selected!==''&&!isset($choice['forms'][$selected])): ?><option selected value="<?=$h($selected)?>"><?=$h(sprintf($tr('block_variant_missing'),$selected))?></option><?php endif; ?>
<?php foreach($choice['forms'] as $value=>$text): ?><option value="<?=$h($value)?>" <?=$selected===$value?'selected':''?>><?=$h($tr($text))?></option><?php endforeach; ?>
</select></label>
<?php if(isset($g['editor_urls'][$key])): $caption=$tr('theme_editor').' · '.$label; ?><a href="<?=$h($g['editor_urls'][$key])?>"<?=cms_admin_icon_control('edit',$caption)?>><?=cms_admin_icon('edit')?></a><?php endif; ?></div>
<?php if($key==='section-directory'): ?><label><?=$h($tr('nav_directory_home'))?><select<?=$formAttr?> name="directory_policy">
<?php foreach(['auto'=>'nav_directory_auto','show'=>'nav_directory_show','hide'=>'nav_directory_hide'] as $value=>$text): ?><option value="<?=$value?>" <?=($options['directory_policy']??'auto')===$value?'selected':''?>><?=$h($tr($text))?></option><?php endforeach; ?></select></label><?php endif; ?>
<?php endforeach; ?>
