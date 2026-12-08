<?php
$model=$vm['workspaces'];
if ($model===null): ?><p><?=cms_h(cms_t('unavailable'))?></p><?php return; endif;
$space=$model['space'];$parent=$model['parent'];$listing=$model['listing'];$panel=$model['panel'];
$link=static fn(array $p=[])=>cms_workspace_account_href($p+['space'=>$space,'parent'=>$parent]);
$start=static function(string $op,array $fields=[]) use($vm,$link,$parent,$model): void {
    echo '<form class="base-form base-account-form" method="post" action="'.cms_h($link()).'">';
    echo cms_field_hidden(['act'=>'workspace_action','operation'=>$op,'csrf'=>$vm['csrf'],'return_parent'=>$parent,'return_trash'=>$model['trash']?'1':'0']+$fields);
};
$finish=static function(string $label): void {
    echo '<button type="submit">'.cms_h(cms_t($label)).'</button>'.cms_field_hidden(['complete'=>'1']).'</form>';
};
$confirm=static function(string $label='project_confirm',bool $required=true): void {
    echo '<label class="workspace-check"><input type="checkbox" name="confirm" value="1"'.($required?' required':'').'> '.cms_h(cms_t($label)).'</label>';
};
$checks=static function(string $field,int $selected,int $available): void {
    foreach(cms_workspace_account_permission_labels() as $bit=>$label) if (($available&$bit)!==0)
        echo '<label class="workspace-check"><input type="checkbox" name="'.cms_h($field).'[]" value="'.$bit.'"'.(($selected&$bit)!==0?' checked':'').'> '.cms_h(cms_t($label)).'</label>';
};
$rights=static function(int $mask): string {
    $out=[];foreach(cms_workspace_account_permission_labels() as $bit=>$label) if (($mask&$bit)!==0) $out[]=cms_t($label);
    return $out?implode(', ',$out):cms_t('project_no_permissions');
};
$upload=static function(array $fields,bool $replace) use($vm): void {
    echo '<form class="base-form base-account-form" action="'.cms_h(cms_ui_path('/vid/upload.php')).'" method="post" enctype="multipart/form-data">';
    echo cms_field_hidden(['scope'=>'workspace','mode'=>$replace?'replace':'create','csrf'=>$vm['csrf']]+$fields);
    if (!$replace) echo '<label>'.cms_h(cms_t('workspace_optional_name')).'<input name="name" placeholder="main.php"></label>';
    echo '<label>'.cms_h(cms_t('workspace_upload')).'<input type="file" name="file" required></label>';
    echo '<label class="workspace-check"><input type="checkbox" name="text" value="1"> '.cms_h(cms_t('workspace_utf8')).'</label>';
    echo '<button type="submit">'.cms_h(cms_t($replace?'workspace_replace':'workspace_upload')).'</button>'.cms_field_hidden(['complete'=>'1']).'</form>';
};
?>
<div class="workspace-layout">
<?php if ($listing!==null): $ref=['workspace_id'=>$listing['workspace_id'],'revision'=>$listing['revision']]; ?>
<section class="base-account-section workspace-browser">
<h2><?=cms_h(cms_t('workspace_title'))?></h2>
<?php if($model['selected']===null&&!empty($model['folder'])&&!empty($model['ui_surfaces'])) {require_once dirname(__DIR__).'/common/surfaces.php';base_minimal_object_surfaces($model['ui_surfaces'],'folder-'.$model['folder']['node_id']);} ?>
<?php if($parent===''&&isset($listing['quota'])): ?><p><?=cms_h($listing['used'])?> / <?=cms_h($listing['quota'])?> B</p><?php endif; ?>
<nav class="base-account-actions" aria-label="<?=cms_h(cms_t('workspace_navigation'))?>">
<a href="<?=cms_h($link(['space'=>'','parent'=>'']))?>"><?=cms_h(cms_t('workspace_root'))?></a>
<?php if($model['folder']!==null): ?>
<a href="<?=cms_h($link(['space'=>$model['folder']['parent_id']===''?'':$space,'parent'=>$model['folder']['parent_id']]))?>"><?=cms_h(cms_t('workspace_up'))?></a>
<strong><?=cms_h($model['folder']['name'])?></strong>
<?php endif; ?>
<a href="<?=cms_h($link(['trash'=>$model['trash']?'0':'1']))?>"><?=cms_h(cms_t($model['trash']?'workspace_live':'workspace_trash'))?></a>
</nav>
<?php if($model['trash']): ?><h3><?=cms_h(cms_t('workspace_trash'))?></h3><?php endif; ?>
<?php if(!$listing['items']): ?><p><?=cms_h(cms_t('workspace_empty_folder'))?></p><?php endif; ?>
<ul class="base-account-links">
<?php foreach($listing['items'] as $item):
    $itemRef=['workspace_id'=>$item['workspace_id'],'revision'=>$item['workspace_revision'],'node_id'=>$item['node_id'],'node_revision'=>$item['revision']];
    $mask=$item['mask']; ?>
<li>
<strong><?php if (!$model['trash']&&$item['kind']==='folder'): ?><a href="<?=cms_h($link(['space'=>$item['workspace_id'],'parent'=>$item['node_id']]))?>"><?=cms_h($item['name'])?></a><?php else: ?><?=cms_h($item['name'])?><?php endif; ?></strong>
<small><?=cms_h(cms_t($item['kind']==='folder'?'workspace_folder':'workspace_file'))?><?php if($item['kind']==='file'): ?> · <?=cms_h($item['bytes'])?> B · v<?=cms_h($item['head_version'])?><?php endif; ?></small>
<div class="base-account-actions">
<?php if ($model['trash']): ?>
<?php $start('workspace.node.restore',$itemRef);$confirm();$finish('workspace_restore'); ?>
<?php if($item['can_purge']): ?><details><summary><?=cms_h(cms_t('workspace_purge'))?></summary><?php $start('workspace.node.purge',$itemRef);$confirm('workspace_purge_confirm');$finish('workspace_purge'); ?></details><?php endif; ?>
<?php else: ?>
<?php if($item['kind']==='file'): ?>
<?php if(($mask&CMS_WS_READ)&&$item['mime']==='text/plain'): ?><a href="<?=cms_h(cms_workspace_account_file_href($item['workspace_id'],$item['node_id'],'view'))?>"><?=cms_h(cms_t('workspace_view'))?></a><?php endif; ?>
<?php if(($model['ai_owner_space']??'')===$item['workspace_id']&&cms_selected_file_candidate($item)): ?>
<a href="<?=cms_h($link(['space'=>$item['workspace_id'],'panel'=>'ai','node'=>$item['node_id']]))?>"><?=cms_h(cms_t('ai_selected_evidence'))?></a><?php endif; ?>
<?php if($mask&CMS_WS_DOWNLOAD): ?><a href="<?=cms_h(cms_workspace_account_file_href($item['workspace_id'],$item['node_id'],'download'))?>"><?=cms_h(cms_t('workspace_download'))?></a><?php endif; ?>
<?php if(($mask&CMS_WS_EDIT)&&$item['can_write_content']): ?>
<?php if($item['mime']==='text/plain'): ?><a href="<?=cms_h($link(['space'=>$item['workspace_id'],'panel'=>'edit','node'=>$item['node_id']]))?>"><?=cms_h(cms_t('workspace_edit'))?></a><?php endif; ?>
<details><summary><?=cms_h(cms_t('workspace_replace'))?></summary><?php $upload($itemRef+['parent_id'=>$parent],true); ?></details>
<?php endif;endif; ?>
<?php if(($mask&(CMS_WS_READ|CMS_WS_DOWNLOAD))===(CMS_WS_READ|CMS_WS_DOWNLOAD)): ?><a href="<?=cms_h($link(['space'=>$item['workspace_id'],'panel'=>'copy','node'=>$item['node_id']]))?>"><?=cms_h(cms_t('workspace_copy'))?></a><?php endif; ?>
<?php if($mask&CMS_WS_MOVE): ?><a href="<?=cms_h($link(['space'=>$item['workspace_id'],'panel'=>'move','node'=>$item['node_id']]))?>"><?=cms_h(cms_t('workspace_move'))?></a><?php endif; ?>
<?php if($parent===''&&($mask&CMS_WS_SHARE)): ?><a href="<?=cms_h($link(['space'=>$item['workspace_id'],'panel'=>'policy','node'=>$item['node_id']]))?>"><?=cms_h(cms_t('workspace_access'))?></a><?php endif; ?>
<?php if($mask&CMS_WS_DELETE): ?><details><summary><?=cms_h(cms_t('delete'))?></summary><?php $start('workspace.node.delete',$itemRef);$confirm();$finish('delete'); ?></details><?php endif; ?>
<?php endif; ?>
</div>
</li>
<?php endforeach; ?>
</ul>
<?php if (!$model['trash']&&$listing['can_create']): ?>
<details><summary><?=cms_h(cms_t('workspace_new_folder'))?></summary>
<?php $start('workspace.folder.create',$ref+['parent_id'=>$parent]); ?>
<label><?=cms_h(cms_t('name'))?><input name="name" placeholder="src" required></label>
<?php $finish('workspace_new_folder'); ?></details>
<?php if($listing['can_write_content']): ?>
<details><summary><?=cms_h(cms_t('workspace_new_text'))?></summary>
<?php $start('workspace.file.create_text',$ref+['parent_id'=>$parent]); ?>
<label><?=cms_h(cms_t('name'))?><input name="name" placeholder="README.md" required></label>
<label><?=cms_h(cms_t('workspace_text'))?><textarea name="text" rows="12" spellcheck="false"></textarea></label>
<?php $finish('workspace_new_text'); ?></details>
<details><summary><?=cms_h(cms_t('workspace_upload'))?></summary><?php $upload($ref+['parent_id'=>$parent],false); ?></details>
<?php else: ?><p class="base-account-note"><?=cms_h(cms_t('workspace_write_unavailable'))?></p><?php endif; ?>
<?php endif; ?>
</section>
<?php if ($model['selected']!==null): $item=$model['selected'];$itemRef=['workspace_id'=>$item['workspace_id'],'revision'=>$item['workspace_revision'],'node_id'=>$item['node_id'],'node_revision'=>$item['revision']]; ?>
<section class="base-account-section workspace-panel">
<h2><?=cms_h($item['name'])?> · <?=cms_h(cms_t(match($panel){'edit'=>'workspace_edit','move'=>'workspace_move','copy'=>'workspace_copy','ai'=>'ai_selected_evidence',default=>'workspace_access'}))?></h2>
<p><a href="<?=cms_h($link())?>"><?=cms_h(cms_t('workspace_back'))?></a></p>
<?php if(!empty($model['ui_surfaces'])) {require_once dirname(__DIR__).'/common/surfaces.php';base_minimal_object_surfaces($model['ui_surfaces'],'file-'.$item['node_id']);} ?>
<?php if($panel==='ai'): $e=$model['ai_evidence']; ?>
<p><?=cms_h(cms_t('ai_selected_file_help'))?></p>
<label><?=cms_h(cms_t('workspace_text'))?> · v<?=cms_h($e['result']['version'])?><textarea rows="18" readonly spellcheck="false"><?=cms_h($e['result']['text'])?></textarea></label>
<label><?=cms_h(cms_t('ai_selected_receipt'))?><textarea rows="5" readonly><?=cms_h(json_encode($e['receipt'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))?></textarea></label>
<?php elseif($panel==='edit'): $start('workspace.file.save_text',$itemRef); ?>
<p class="base-account-note"><?=cms_h(cms_t('workspace_edit_help'))?></p>
<label><?=cms_h(cms_t('workspace_text'))?><textarea class="workspace-editor" name="text" rows="22" spellcheck="false">
<?=cms_h($model['text'])?></textarea></label>
<?php $finish('save'); ?>
<?php elseif($panel==='move'): $start('workspace.node.move',$itemRef); ?>
<label><?=cms_h(cms_t('name'))?><input name="name" value="<?=cms_h($item['name'])?>" required></label>
<label><?=cms_h(cms_t('workspace_destination'))?><select name="parent_id">
<?php foreach($model['destinations'] as $d): ?><option value="<?=cms_h($d['node_id'])?>"<?=$d['node_id']===$parent?' selected':''?>><?=cms_h(($d['node_id']===''?cms_t('workspace_root'):$d['label']).($d['changes_scope']?' · '.cms_t('workspace_changes_scope'):''))?></option><?php endforeach; ?>
</select></label>
<?php $confirm('workspace_confirm_scope',false);$finish('workspace_move'); ?>
<?php elseif($panel==='copy'): ?>
<p><?=cms_h(cms_t('workspace_copy_help'))?></p>
<?php if($model['destinations']): $start('workspace.node.copy',$itemRef); ?>
<label><?=cms_h(cms_t('name'))?><input name="name" value="<?=cms_h($item['name'])?>" required></label>
<label><?=cms_h(cms_t('workspace_destination'))?><select name="copy_target">
<?php foreach($model['destinations'] as $d): ?><option value="<?=cms_h($d['workspace_id'].':'.$d['revision'].':'.$d['parent_id'])?>"><?=cms_h(($d['parent_id']===''?cms_t('workspace_root'):$d['label']).($d['changes_scope']?' · '.cms_t('workspace_changes_scope'):''))?></option><?php endforeach; ?>
</select></label>
<?php $confirm('workspace_copy_confirm',false);$finish('workspace_copy');else: ?><p><?=cms_h(cms_t('unavailable'))?></p><?php endif; ?>
<?php elseif($panel==='policy'): $policyModel=$model['policy'];$policy=$policyModel['policy'];$targets=$policyModel['targets'];$available=$policyModel['mask'];$policyRef=['workspace_id'=>$item['workspace_id'],'revision'=>$item['workspace_revision'],'scope_id'=>$item['node_id']];
    $canChange=($available&cms_workspace_policy_union($policy))===cms_workspace_policy_union($policy); ?>
<p><?=cms_h(cms_t('workspace_acl_help'))?></p>
<?php if($canChange): $start('workspace.policy.audience',$policyRef);
    foreach(['public'=>['workspace_audience_public',3],'registered'=>['workspace_audience_registered',63]] as $key=>[$label,$max]): ?>
<fieldset><legend><?=cms_h(cms_t($label))?></legend><?php $checks($key.'_bits',$policy[$key.'_mask'],$available&$max); ?></fieldset>
<?php endforeach;$finish('save');else: ?>
<p><?=cms_h(cms_t('workspace_policy_readonly'))?></p>
<?php foreach(['public'=>'workspace_audience_public','registered'=>'workspace_audience_registered'] as $key=>$label): ?><p><?=cms_h(cms_t($label))?>: <?=cms_h($rights($policy[$key.'_mask']))?></p><?php endforeach;endif; ?>
<h3><?=cms_h(cms_t('workspace_grants'))?></h3>
<?php foreach($policy['grants'] as $i=>$g): ?>
<details><summary><?=cms_h($targets['labels'][$i]?:$g['principal'])?> · <?=cms_h(cms_t('workspace_principal_'.$g['principal']))?></summary>
<?php if($canChange): $start('workspace.policy.grant',$policyRef);
    foreach(array_diff_key($g,['mask'=>true]) as $key=>$value) echo cms_field_hidden(['grant['.$key.']'=>$value]);
    $checks('bits',$g['mask'],$available); ?>
<div class="base-account-actions"><button type="submit" name="remove" value="0"><?=cms_h(cms_t('save'))?></button><button type="submit" name="remove" value="1"><?=cms_h(cms_t('workspace_revoke'))?></button></div>
<?=cms_field_hidden(['complete'=>'1'])?></form>
<?php else: ?><p><?=cms_h($rights($g['mask']))?></p><?php endif; ?></details>
<?php endforeach; ?>
<?php if($canChange): ?>
<details><summary><?=cms_h(cms_t('workspace_principal_account'))?></summary>
<?php $start('workspace.policy.grant_login',$policyRef); ?>
<label><?=cms_h(cms_t('username'))?><input name="login" placeholder="<?=cms_h(cms_t('project_login_example'))?>" required></label>
<?php $checks('bits',0,$available);$finish('workspace_grant'); ?>
</details>
<?php foreach(['site_group'=>['site_groups','site_group_id'],'project_group'=>['projects','project_group_id'],'project_role'=>['roles','target_role']] as $type=>[$key,$field]): ?>
<details><summary><?=cms_h(cms_t('workspace_principal_'.$type))?></summary>
<?php $start('workspace.policy.grant',$policyRef);echo cms_field_hidden(['grant[principal]'=>$type]); ?>
<label><?=cms_h(cms_t('workspace_target'))?><input name="<?=cms_h($field==='target_role'?$field:'grant['.$field.']')?>" list="workspace-<?=cms_h($type)?>" required></label>
<datalist id="workspace-<?=cms_h($type)?>"><?php foreach($targets[$key] as $target): ?><option value="<?=cms_h($type==='project_role'?$target['group_id'].':'.$target['role_id']:$target['group_id'])?>"><?=cms_h($target['title'])?></option><?php endforeach; ?></datalist>
<?php $checks('bits',0,$available);$finish('workspace_grant'); ?></details>
<?php endforeach;endif; ?>
<?php endif; ?>
</section>
<?php endif;endif; ?>
</div>
