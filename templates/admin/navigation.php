<?php require_once dirname(__DIR__).'/base-minimal/components/field-control.php'; ?>
<?php $scope=$vm['scope']??'';$section=$vm['section']??null;$h='cms_h';$tr='cms_t'; ?>
<section class="content">
<h2><?=$h($tr('navigation'))?></h2>
<?php if($vm['notice']!==''): ?><p role="<?=$vm['error']?'alert':'status'?>"><?=$h($vm['notice'])?></p><?php endif; ?>
<?php if(!isset($vm['csrf'])) return; ?>
<?php if($section): ?><p><a href="core.php?view=site_builder&amp;structure=<?=rawurlencode($section['preset'])?>&amp;section_uid=<?=$h($scope)?>"><?=$h(html_entity_decode($section['name'],ENT_QUOTES|ENT_HTML5,'UTF-8'))?></a></p><?php else: ?><p><?=$h($tr('nav_help'))?></p><?php endif; ?>
<?php foreach($vm['groups'] as $g): if($scope!==''&&$g['kind']!=='links') continue; ?>
<details open><summary><?=$h($g['group_id']==='gorizont'?$tr('menu'):($g['title']?:$g['group_id']))?> · <?=$h($tr('nav_'.$g['side']))?></summary>
<?php if($scope===''&&$g['group_id']!=='gorizont'): ?>
<form class="core-field-form" method="post">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'save_group','group_id'=>$g['group_id'],'revision'=>$g['revision'],'kind'=>$g['kind']])?>
<label><?=$h($tr('title'))?><input name="title" value="<?=$h($g['title'])?>"></label>
<label><?=$h($tr('nav_side'))?><select name="side"><?php foreach(['left','right'] as $side): ?><option value="<?=$h($side)?>" <?=$g['side']===$side?'selected':''?>><?=$h($tr('nav_'.$side))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('position'))?><input name="position" type="number" min="0" value="<?=$h($g['position'])?>"></label>
<?php if($g['kind']==='html'): ?><label><?=$h($tr('body'))?><textarea name="content" rows="6"><?=$h($g['content'])?></textarea></label><?php endif; ?>
<button><?=$h($tr('save'))?></button></form>
<?php endif; ?>
<?php if($g['kind']==='links'): $options=$g['options']??['view'=>'list','parents'=>[],'sections'=>[]]; ?>
<form method="post" class="core-inline"><?=cms_field_hidden(['csrf'=>$vm['csrf'],'group_id'=>$g['group_id'],'revision'=>$g['revision'],'act'=>'save_view','section_uid'=>$scope])?>
<?php $choice=$scope===''?$options['view']:($options['sections'][$scope]??'');$views=$vm['views']??[]; ?>
<label><?=$h($tr('nav_form'))?> <select name="view"><?php if($scope!==''): ?><option value=""><?=$h($tr('nav_inherit'))?></option><?php endif; ?><?php if($choice!==''&&!isset($views[$choice])): ?><option selected value="<?=$h($choice)?>"><?=$h(sprintf($tr('block_variant_missing'),$choice))?></option><?php endif; ?>
<?php foreach($views as $mode=>$label): ?><option value="<?=$h($mode)?>" <?=$mode===$choice?'selected':''?>><?=$h($tr($label))?></option><?php endforeach; ?></select></label>
<?php if($g['group_id']==='gorizont'): foreach($vm['widget_forms']??[] as $key=>$spec): $selected=($scope===''?($options['widgets']??[]):($options['section_widgets'][$scope]??[]))[$key]??''; ?>
<label><?=$h($tr($spec['label']))?><select name="widgets[<?=$h($key)?>]"><option value=""><?=$h($tr($scope===''?'content_auto':'nav_inherit'))?></option>
<?php if($selected!==''&&!isset($spec['forms'][$selected])): ?><option selected value="<?=$h($selected)?>"><?=$h(sprintf($tr('block_variant_missing'),$selected))?></option><?php endif; ?>
<?php foreach($spec['forms'] as $value=>$label): ?><option value="<?=$h($value)?>" <?=$selected===$value?'selected':''?>><?=$h($tr($label))?></option><?php endforeach; ?></select></label>
<?php if($key==='section-directory'): ?><label><?=$h($tr('nav_directory_home'))?><select name="directory_policy">
<?php foreach(['auto'=>'nav_directory_auto','show'=>'nav_directory_show','hide'=>'nav_directory_hide'] as $value=>$label): ?><option value="<?=$value?>" <?=($options['directory_policy']??'auto')===$value?'selected':''?>><?=$h($tr($label))?></option><?php endforeach; ?></select></label><?php endif; ?>
<?php endforeach; endif; ?><button><?=$h($tr('save'))?></button></form>
<?php if ($scope===''): foreach([...$g['links'],['id'=>0,'label'=>'','page_uid'=>null,'url'=>'']] as $link): ?>
<form class="core-field-form" method="post">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'group_id'=>$g['group_id'],'revision'=>$g['revision'],'link_id'=>$link['id']])?>
<div class="core-grid">
<label><?=$h($tr('nav_label'))?><input name="label" required value="<?=$h($link['label'])?>"></label>
<label><?=$h($tr('nav_target'))?><select name="target_type"><option value="page" <?=$link['page_uid']!==null||!$link['id']?'selected':''?>><?=$h($tr('choose_page'))?></option><option value="http" <?=$link['id']&&$link['page_uid']===null?'selected':''?>>URL</option></select></label>
<label><?=$h($tr('choose_page'))?><select name="page_uid"><option value=""></option><?php foreach($vm['pages'] as $uid=>$label): ?><option value="<?=$h($uid)?>" <?=$uid===$link['page_uid']?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('nav_parent'))?><select name="parent"><option value="0"><?=$h($tr('nav_root'))?></option><?php foreach($g['links'] as $other): if($other['id']===$link['id']) continue; ?><option value="<?=(int)$other['id']?>" <?=($options['parents'][$link['id']]??0)==$other['id']?'selected':''?>><?=$h($other['label'])?></option><?php endforeach; ?></select></label>
<label>URL<input name="url"  value="<?=$h($link['url']??'')?>"></label>
</div>
<div class="core-inline"><button name="act" value="save_link"><?=$h($link['id']?$tr('save'):$tr('add'))?></button>
<?php if($link['id']): ?><button name="act" value="up_link" formnovalidate>↑</button><button name="act" value="down_link" formnovalidate>↓</button><button name="act" value="delete_link" formnovalidate><?=$h($tr('delete'))?></button><?php endif; ?></div>
</form>
<?php endforeach; endif; ?>
<?php endif; ?>
<?php if($scope===''&&$g['group_id']!=='gorizont'): ?>
<form method="post"><?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'delete_group','group_id'=>$g['group_id'],'revision'=>$g['revision']])?><button><?=$h($tr('delete'))?></button></form>
<?php endif; ?></details>
<?php endforeach; if($scope!=='') return; ?>
<details><summary><?=$h($tr('nav_add_group'))?></summary>
<form method="post" class="core-field-form">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'save_group','revision'=>'0'])?>
<label>ID<input name="group_id" required></label>
<label><?=$h($tr('title'))?><input name="title"></label>
<label><?=$h($tr('nav_side'))?><select name="side"><option value="left"><?=$h($tr('nav_left'))?></option><option value="right"><?=$h($tr('nav_right'))?></option></select></label>
<label><?=$h($tr('nav_kind'))?><select name="kind"><option value="links"><?=$h($tr('links'))?></option><option value="html">HTML</option></select></label>
<label><?=$h($tr('position'))?><input type="number" min="0" name="position" value="0"></label>
<label><?=$h($tr('body'))?><textarea name="content" rows="4"></textarea></label>
<button><?=$h($tr('add'))?></button></form></details>
</section>
