<?php $h='cms_h';$tr='cms_t'; ?>
<section class="content">
<h2><?=$h($tr('navigation'))?></h2>
<?php if($vm['notice']!==''): ?><p role="<?=$vm['error']?'alert':'status'?>"><?=$h($vm['notice'])?></p><?php endif; ?>
<?php if(!isset($vm['csrf'])) return; ?>
<p><?=$h($tr('nav_help'))?></p>
<?php foreach($vm['groups'] as $g): ?>
<details open><summary><?=$h($g['group_id']==='gorizont'?$tr('menu'):($g['title']?:$g['group_id']))?> · <?=$h($tr('nav_'.$g['side']))?></summary>
<?php if($g['group_id']!=='gorizont'): ?>
<form class="core-field-form" method="post">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="save_group"><input type="hidden" name="group_id" value="<?=$h($g['group_id'])?>"><input type="hidden" name="revision" value="<?=$h($g['revision'])?>"><input type="hidden" name="kind" value="<?=$h($g['kind'])?>">
<label><?=$h($tr('title'))?><input name="title" value="<?=$h($g['title'])?>"></label>
<label><?=$h($tr('nav_side'))?><select name="side"><?php foreach(['left','right'] as $side): ?><option value="<?=$h($side)?>" <?=$g['side']===$side?'selected':''?>><?=$h($tr('nav_'.$side))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('position'))?><input name="position" type="number" min="0" value="<?=$h($g['position'])?>"></label>
<?php if($g['kind']==='html'): ?><label><?=$h($tr('body'))?><textarea name="content" rows="6"><?=$h($g['content'])?></textarea></label><?php endif; ?>
<button><?=$h($tr('save'))?></button></form>
<?php endif; ?>
<?php if($g['kind']==='links'): ?>
<?php foreach([...$g['links'],['id'=>0,'label'=>'','page_uid'=>null,'url'=>'']] as $link): ?>
<form class="core-field-form" method="post">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="group_id" value="<?=$h($g['group_id'])?>"><input type="hidden" name="revision" value="<?=$h($g['revision'])?>"><input type="hidden" name="link_id" value="<?=$h($link['id'])?>">
<div class="core-grid">
<label><?=$h($tr('nav_label'))?><input name="label" required value="<?=$h($link['label'])?>"></label>
<label><?=$h($tr('nav_target'))?><select name="target_type"><option value="page" <?=$link['page_uid']!==null||!$link['id']?'selected':''?>><?=$h($tr('choose_page'))?></option><option value="http" <?=$link['id']&&$link['page_uid']===null?'selected':''?>>URL</option></select></label>
<label><?=$h($tr('choose_page'))?><select name="page_uid"><option value=""></option><?php foreach($vm['pages'] as $uid=>$label): ?><option value="<?=$h($uid)?>" <?=$uid===$link['page_uid']?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<label>URL<input name="url" value="<?=$h($link['url']??'')?>"></label>
</div>
<div class="core-inline"><button name="act" value="save_link"><?=$h($link['id']?$tr('save'):$tr('add'))?></button>
<?php if($link['id']): ?><button name="act" value="up_link" formnovalidate>↑</button><button name="act" value="down_link" formnovalidate>↓</button><button name="act" value="delete_link" formnovalidate><?=$h($tr('delete'))?></button><?php endif; ?></div>
</form>
<?php endforeach; ?>
<?php endif; ?>
<?php if($g['group_id']!=='gorizont'): ?>
<form method="post"><input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="delete_group"><input type="hidden" name="group_id" value="<?=$h($g['group_id'])?>"><input type="hidden" name="revision" value="<?=$h($g['revision'])?>"><button><?=$h($tr('delete'))?></button></form>
<?php endif; ?></details>
<?php endforeach; ?>
<details><summary><?=$h($tr('nav_add_group'))?></summary>
<form method="post" class="core-field-form">
<input type="hidden" name="csrf" value="<?=$h($vm['csrf'])?>"><input type="hidden" name="act" value="save_group"><input type="hidden" name="revision" value="0">
<label>ID<input name="group_id" required></label>
<label><?=$h($tr('title'))?><input name="title"></label>
<label><?=$h($tr('nav_side'))?><select name="side"><option value="left"><?=$h($tr('nav_left'))?></option><option value="right"><?=$h($tr('nav_right'))?></option></select></label>
<label><?=$h($tr('nav_kind'))?><select name="kind"><option value="links"><?=$h($tr('links'))?></option><option value="html">HTML</option></select></label>
<label><?=$h($tr('position'))?><input type="number" min="0" name="position" value="0"></label>
<label><?=$h($tr('body'))?><textarea name="content" rows="4"></textarea></label>
<button><?=$h($tr('add'))?></button></form></details>
</section>
