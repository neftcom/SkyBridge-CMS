<?php $c=$vm['content_model'];$type=$c['type'];$key=$c['key'];
$listContext=$c['list_context']??[];
$recordParams=$v==='content_records'?$listContext+['cset'=>$c['group']??'']+(($_GET['create_page']??null)==='1'?['create_page'=>'1']:[]):[];
$url=static fn(array $params=[])=>$base.($params?'&'.http_build_query($params+$recordParams,'','&',PHP_QUERY_RFC3986):'');
$actionUrl=$base.($recordParams?'&'.http_build_query($recordParams,'','&',PHP_QUERY_RFC3986):''); ?>
<?php if($v!=='content_groups'): ?>
<form method="get" class="core-inline"><input type="hidden" name="view" value="<?=$h($v)?>"><?php if($v==='content_records'&&($_GET['create_page']??null)==='1'): ?><input type="hidden" name="create_page" value="1"><?php endif; ?>
<?php if(!empty($vm['panel_section'])): ?><input type="hidden" name="ctype" value="<?=$h($key)?>"><?php if(isset($settingsScope)): ?><input type="hidden" name="section_uid" value="<?=$h($settingsScope['id'])?>"><?php endif; ?><?php else: ?><label><?=$h($tr('content_types'))?><select name="ctype"><?php foreach($c['types'] as $k=>$row): ?><option value="<?=$h($k)?>" <?=$key===$k?'selected':''?>><?=$h(cms_content_type_title($row))?> (<?=$h($k)?>)</option><?php endforeach; ?></select></label><?php endif; ?>
<?php if($v==='content_records'): ?><label><?=$h($tr('content_groups'))?><select name="cset"><option value=""><?=$h($tr('all'))?></option><?php foreach($c['sets'] as $k=>$set): ?><option value="<?=$h($k)?>" <?=$k===($c['group']??'')?'selected':''?>><?=$h($set['title'])?></option><?php endforeach; ?></select></label><?php endif; ?>
<?php if($v==='content_records'): ?><label><?=$h($tr('status'))?><select name="record_status"><option value=""><?=$h($tr('all'))?></option><?php foreach(['draft','pending','scheduled','published','archived'] as $state): ?><option value="<?=$h($state)?>" <?=($listContext['record_status']??'')===$state?'selected':''?>><?=$h($tr('content_'.$state))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('editor_title_search'))?><input type="search" name="record_q" value="<?=$h($listContext['record_q']??'')?>"></label><?php endif; ?>
<button><?=$h($tr('find'))?></button></form>
<?php endif; ?>
<?php if(in_array($v,['content_types','content_groups'],true)): ?>
<form method="get" class="core-inline"><input type="hidden" name="view" value="<?=$h($v)?>"><label><?=$h($tr('language'))?><?=cms_field_select('locale_export',$vm['languages'],cms_locale())?></label><button><?=$h($tr('locale_export'))?></button></form>
<script src="/templates/admin/assets/locale-translate.js" defer></script>
<?php endif; ?>
<?php if($v==='content_types'): ?>
<div data-admin-workspace="content-type" data-admin-label="<?=$h($tr('section_tabs'))?>"><section data-admin-pane="settings" data-label="<?=$h($tr('settings'))?>">
<?php $typeForms=$type?[$type]:[];
if(!isset($settingsScope)) $typeForms[]=['type_key'=>'','title'=>'','title_i18n'=>'{}','revision'=>0,'enabled'=>1,'comments'=>0,'moderated'=>1,'allow_create'=>0,'submit_moderated'=>1,'author_profile'=>CMS_CONTENT_AUTHOR_PROFILE,'catalog_required'=>0];
foreach($typeForms as $t): ?>
<details name="content-types" <?=$t['revision']?'open':''?>><summary><?=$h($t['revision']?cms_content_type_title($t):$tr('content_new_type'))?></summary>
<form method="post" action="<?=$h($base)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'save_type','revision'=>$t['revision']])?>
<label><?=$h($tr('content_type_key'))?><input name="type_key" value="<?=$h($t['type_key'])?>" <?=$t['revision']?'readonly':'required'?>></label>
<label><?=$h($tr('content_source_title'))?><input name="title" value="<?=$h($t['title'])?>" required></label>
<details><summary><?=$h($tr('translations'))?></summary><?=cms_field_translations($vm['languages'],cms_text_versions_read($t['title_i18n'],4096),(bool)($vm['label_ai']??false))?></details>
<?=cms_field_flags(['enabled'=>'enabled']+cms_content_rule_labels(),$t)?>
<label><?=$h($tr('content_catalog_required'))?><?=cms_field_select('catalog_required',[0=>$tr('no'),1=>$tr('yes')],(string)($t['catalog_required']??0))?></label>
<details class="settings-advanced"><summary><?=$h($tr('content_author_input'))?></summary><fieldset>
<?=cms_content_system_profile_controls((int)$t['author_profile'])?>
<?php $inputFields=$t['revision']?$c['fields']:[];if($t['revision']): ?>
<?=cms_content_additional_profile_controls($inputFields)?>
<?php endif; ?>
<?=cms_typical_settings_controls(cms_content_typical_forms(false,'config',$inputFields),isset(cms_content_presets()[$t['type_key']])?$t['type_key']:'system','typical_input_help')?></fieldset></details>
<input type="hidden" name="complete" value="1"><button type="submit"<?=cms_admin_icon_control('save',$tr('save'))?>><?=cms_admin_icon('save')?></button></form></details>
<?php endforeach; ?></section><?php if($type): ?>
<section data-admin-pane="fields" data-label="<?=$h($tr('material_fields'))?>"><h3 class="workspace-fallback"><?=$h($tr('material_fields'))?></h3>
<?php $used=array_fill_keys(array_column($c['fields'],'parameter_key'),true);$available=array_diff_key($c['parameters'],$used); ?>
<details><summary><?=$h($tr('parameter_catalog'))?> (<?=count($c['parameters'])?>)</summary>
<?php if($available): ?>
<form method="post" action="<?=$h($base)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'attach_parameter','type_key'=>$key,'type_revision'=>$type['revision']])?>
<label><?=$h($tr('parameter_attach'))?><select name="parameter_key" required><?php foreach($available as $id=>$p): ?><option value="<?=$h($id)?>"><?=$h(cms_text_version($p['title'],$p['title_i18n'],cms_locale(),4096).' · '.$p['suggested_key'].' · '.$tr('material_type_'.$p['field_type']))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('material_field_key'))?><input name="field_key" placeholder="location"><small><?=$h($tr('parameter_key_help'))?></small></label>
<label><?=$h($tr('content_choice_options'))?><textarea name="options_text" rows="3"></textarea><small><?=$h($tr('content_choice_options_help'))?></small></label>
<?=cms_field_flags(['required'=>'content_required','public'=>'material_public','searchable'=>'content_searchable','author_input'=>'content_author_input'])?>
<?=cms_content_reply_input_control()?>
<input type="hidden" name="complete" value="1"><button><?=$h($tr('parameter_attach'))?></button></form>
<?php else: ?><p><?=$h($tr('empty'))?></p><?php endif; ?></details>
<div data-admin-list="8" data-previous="<?=$h($tr('previous'))?>" data-next="<?=$h($tr('next'))?>"><?php $fieldForms=array_values($c['fields']);$fieldForms[]=['field_key'=>'','title'=>'','field_type'=>'text','position'=>0,'required'=>0,'public'=>0,'searchable'=>0,'archived'=>0,'author_input'=>0,'reply_input'=>0,'target_type'=>null,'title_i18n'=>'{}'];foreach($fieldForms as $f): ?>
<details name="material-fields"><summary<?php if($f['field_key']==='') echo cms_admin_icon_control('plus',$tr('material_new_field')); ?>><?=$f['field_key']!==''?$h($f['title']):cms_admin_icon('plus')?></summary>
<form method="post" action="<?=$h($base)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'save_field','type_key'=>$key,'type_revision'=>$type['revision']])?>
<?php if(isset($f['parameter_key'],$c['parameters'][$f['parameter_key']])): $p=$c['parameters'][$f['parameter_key']]; ?><p><strong><?=$h($tr('parameter_catalog'))?>:</strong> <?=$h(cms_text_version($p['title'],$p['title_i18n'],cms_locale(),4096))?> · <?=cms_h($p['uses'])?> <code>@<?=$h($p['parameter_key'])?></code></p><?php endif; ?>
<label><?=$h($tr('material_field_key'))?><input name="field_key" value="<?=$h($f['field_key'])?>" placeholder="location" <?=$f['field_key']!==''?'readonly':'required'?>></label>
<label><?=$h($tr('title'))?><input name="title" value="<?=$h($f['title'])?>" required></label>
<details><summary><?=$h($tr('translations'))?></summary><?=cms_field_translations($vm['languages'],cms_text_versions_read($f['title_i18n'],4096),(bool)($vm['label_ai']??false))?></details>
<label><?=$h($tr('material_field_type'))?><select name="field_type"><?php foreach($c['field_types'] as $ft): ?><option value="<?=$h($ft)?>" <?=$ft===$f['field_type']?'selected':''?>><?=$h($tr('material_type_'.$ft))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('content_choice_options'))?><textarea name="options_text" rows="5"><?=$h(cms_content_choice_text($f['options']??[]))?></textarea><small><?=$h($tr('content_choice_options_help'))?></small></label>
<label><?=$h($tr('content_target_type'))?><select name="target_type"><option value=""><?=$h($tr('all'))?></option><?php foreach($c['types'] as $tk=>$t): ?><option value="<?=$h($tk)?>" <?=$tk===$f['target_type']?'selected':''?>><?=$h(cms_content_type_title($t))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('position'))?><input type="number" min="0" name="position" value="<?=$h($f['position'])?>"></label>
<?=cms_field_flags(['required'=>'content_required','public'=>'material_public','searchable'=>'content_searchable','author_input'=>'content_author_input','archived'=>'material_archived'],$f)?>
<?=cms_content_reply_input_control((int)$f['reply_input'])?>
<input type="hidden" name="complete" value="1"><button type="submit"<?=cms_admin_icon_control('save',$tr('save'))?>><?=cms_admin_icon('save')?></button></form></details>
<?php endforeach; ?></div></section><?php endif; ?></div>
<?php elseif($v==='content_groups'): ?>
<ul><?php foreach($c['sets'] as $k=>$s): ?><li><a href="<?=$h($url(['cset'=>$k]))?>"><?=$h($s['title'])?></a> · <?=$h($tr($s['kind']==='catalog'?'catalog':'material_category'))?> · <?=$h($s['parent_key']??'—')?></li><?php endforeach; ?></ul>
<p><a href="<?=$h($base)?>"><?=$h($tr('content_new_group'))?></a></p>
<?php $s=$c['set']??['set_key'=>'','title'=>'','kind'=>'catalog','parent_key'=>null,'revision'=>0,'title_i18n'=>'{}','public'=>1]; ?>
<form method="post" action="<?=$h($base)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'save_set','revision'=>$s['revision']])?>
<label><?=$h($tr('content_group_key'))?><input name="set_key" value="<?=$h($s['set_key'])?>" <?=$s['revision']?'readonly':'required'?>></label>
<label><?=$h($tr('title'))?><input name="title" value="<?=$h($s['title'])?>" required></label>
<details><summary><?=$h($tr('translations'))?></summary><?=cms_field_translations($vm['languages'],cms_text_versions_read($s['title_i18n'],4096),(bool)($vm['label_ai']??false))?></details>
<label><?=$h($tr('material_classification'))?><select name="kind"><?php foreach(['catalog'=>'catalog','category'=>'material_category'] as $kind=>$label): ?><option value="<?=$h($kind)?>" <?=$s['kind']===$kind?'selected':''?>><?=$h($tr($label))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('material_parent'))?><select name="parent_key"><option value="">—</option><?php foreach($c['sets'] as $k=>$parent): if($k===$s['set_key'])continue; ?><option value="<?=$h($k)?>" <?=$k===$s['parent_key']?'selected':''?>><?=$h($parent['title'])?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('material_public'))?><?=cms_field_select('public',[0=>$tr('no'),1=>$tr('yes')],(string)($s['public']??1))?></label>
<input type="hidden" name="complete" value="1"><button type="submit"<?=cms_admin_icon_control('save',$tr('save'))?>><?=cms_admin_icon('save')?></button></form>
<?php if($s['revision']): ?><form method="post" action="<?=$h($base)?>" class="core-field-form"><?=sps_admin_csrf_input()?><?=cms_field_hidden(['act'=>'delete_set','set_key'=>$s['set_key'],'revision'=>$s['revision'],'complete'=>'1'])?>
<label class="core-inline"><input type="checkbox" name="confirm_remove" value="1" required><?=$h($tr('delete'))?></label><button><?=$h($tr('delete'))?></button></form><?php endif; ?>
<?php elseif($v==='content_records'&&$type): ?>
<div data-admin-workspace="content-records" data-admin-label="<?=$h($tr('section_tabs'))?>" data-admin-initial="<?=$c['entry']?(isset($_GET['cp'])?'comments':((isset($_GET['hr'])&&empty($c['revision_loaded']))||isset($_GET['rp'])||isset($_GET['hp'])?'history':'edit')):((isset($_GET['new_entry'])||($_GET['create_page']??null)==='1'||(!empty($vm['error'])&&($_POST['act']??'')!=='group_selection'))?'edit':'list')?>">
<section data-admin-pane="list" data-label="<?=$h($tr('catalog_records'))?>">
<div class="page-editor-toolbar"><a href="<?=$h($url(['ctype'=>$key,'new_entry'=>'1']))?>"<?=cms_admin_icon_control('plus',$tr('content_new_entry'))?>><?=cms_admin_icon('plus')?></a><?php if(empty($vm['panel_section'])): ?><a href="<?=$h('core.php?view=content_types&ctype='.rawurlencode($key))?>"<?=cms_admin_icon_control('setting',$tr('material_fields'))?>><?=cms_admin_icon('setting')?></a><?php endif; ?></div>
<?php $bulk=!empty($c['sets'])&&!empty($c['entries']['items']); if($bulk): ?>
<form method="post" action="<?=$h($actionUrl)?>"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'group_selection','complete'=>'1','type_key'=>$key,'cset'=>$c['group']])?>
<?php endif; ?>
<table class="tables"><thead><tr><?php if($bulk): ?><th scope="col"><?=$h($tr('editor_selection'))?></th><?php endif; ?><th><?=$h($tr('title'))?></th><th><?=$h($tr('status'))?></th><th><?=$h($tr('structure_actions'))?></th></tr></thead><tbody>
<?php foreach($c['entries']['items'] as $row): $editUrl=$url(['ctype'=>$key,'entry_id'=>$row['entry_id']]); ?><tr>
<?php if($bulk): ?><td><input type="checkbox" name="selected[<?=$h($row['entry_id'])?>]" value="<?=$h($row['revision'])?>" aria-label="<?=$h($row['title'])?>"></td><?php endif; ?>
<td><a href="<?=$h($editUrl)?>" title="<?=$h($row['entry_id'])?>"><?=$h($row['title'])?></a></td><td><?=$h($tr('content_'.$row['state']))?>
<?php if($row['state']==='scheduled'): ?><br><time datetime="<?=gmdate('c',$row['publish_at'])?>"><?=gmdate('Y-m-d H:i',$row['publish_at'])?> UTC</time><?php endif; ?></td>
<td><a href="<?=$h($editUrl)?>"<?=cms_admin_icon_control('edit',$tr('edit').' — '.$row['title'])?>><?=cms_admin_icon('edit')?></a>
<?php if(isset($row['public_href'])): ?><a href="<?=$h($row['public_href'])?>"<?=cms_admin_icon_control('eye',$tr('editor_on_site').' — '.$row['title'])?>><?=cms_admin_icon('eye')?></a><?php endif; ?></td></tr>
<?php endforeach; if(!$c['entries']['items']): ?><tr><td colspan="3"><?=$h($tr('empty'))?></td></tr><?php endif; ?></tbody></table>
<?php if($bulk): ?><fieldset class="core-inline"><legend><?=$h($tr('editor_selection'))?></legend>
<label><?=$h($tr('content_groups'))?><select name="group_target" required><option value="">—</option>
<?php foreach($c['sets'] as $setId=>$option): ?><option value="<?=$h($setId.':'.$option['revision'])?>"><?=$h($option['title'])?></option><?php endforeach; ?></select></label>
<button name="group_action" value="add"><?=$h($tr('editor_group_add'))?></button>
<button name="group_action" value="remove"><?=$h($tr('editor_group_remove'))?></button></fieldset></form><?php endif; ?>
<nav class="core-inline"><?php if($c['entries']['pages']>1): ?><span><?=$h($c['entries']['number'])?> / <?=$h($c['entries']['pages'])?></span> <?php endif; ?><?php foreach(['previous'=>$c['entries']['number']-1,'next'=>$c['entries']['number']+1] as $label=>$n): if($n>=1&&$n<=$c['entries']['pages']): ?><a href="<?=$h($url(['ctype'=>$key,'p'=>$n]))?>"><?=$h($tr($label))?></a><?php endif; endforeach; ?></nav>
</section><section data-admin-pane="edit" data-label="<?=$h($tr($c['entry']?'edit':'content_new_entry'))?>">
<?php $e=$c['entry']??['entry_id'=>'','title'=>'','summary'=>'','body'=>'','locale'=>cms_locale(),'state'=>'draft','publish_at'=>0,'revision'=>0,'discussion_closed'=>0,'position'=>0]; ?>
<h3><?=$h($e['revision']?$tr('edit'):$tr('content_new_entry'))?></h3>
<?php if(!$e['revision']): ?><p><a href="<?=$h('core.php?'.http_build_query(['view'=>'document_import','ctype'=>$key],'','&',PHP_QUERY_RFC3986))?>"><?=$h($tr('document_import'))?></a></p><?php endif; ?>
<?php if($receipt=$c['import_receipt']??null): ?>
<details><summary>Import / <?=$h($receipt['source_key'])?></summary>
<p><?=$h($receipt['source_url'])?></p><p><code><?=$h($receipt['source_identity'])?></code></p>
<p><code><?=$h($receipt['evidence_sha256'])?></code> · <?=$h(gmdate('Y-m-d H:i',(int)$receipt['created_at']))?> UTC</p>
</details><?php endif; ?>
<form method="post" action="<?=$h($actionUrl)?>" class="core-field-form" data-sps-catalog-editor data-sps-material-draft><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['cset'=>$c['group'],'act'=>'save_entry','type_key'=>$key,'type_revision'=>$type['revision'],'entry_id'=>$e['entry_id'],'revision'=>$e['revision']])?>
<?php if(!empty($c['revision_loaded'])): ?><p role="status"><?=$h(sprintf($tr(!empty($c['material_loaded'])?'history_material_loaded':'editor_revision_loaded'),$c['revision_number']))?></p><?php endif; ?>
<?=cms_content_input_controls(cms_content_editor_fields(true),!empty($c['revision_loaded'])?$c['revision_text']+$e:$e)?>
<label><?=$h($tr('status'))?><select name="state"><?php foreach(['draft','pending','published','archived'] as $state): ?><option value="<?=$h($state)?>" <?=$state===$e['state']?'selected':''?>><?=$h($tr('content_'.$state))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('content_publish_at'))?><input type="datetime-local" name="publish_time" value="<?=$h($e['publish_at']?gmdate('Y-m-d\TH:i',(int)$e['publish_at']):'')?>"></label>
<div class="admin-disclosure-group" data-admin-disclosures aria-label="<?=$h($tr('settings'))?>">
<details class="settings-advanced"><summary><?=$h($tr('settings'))?></summary><label><?=$h($tr('language'))?><select name="locale"><?php foreach($vm['languages'] as $lang=>$name): ?><option value="<?=$h($lang)?>" <?=$lang===$e['locale']?'selected':''?>><?=$h($name)?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('position'))?><input type="number" min="0" name="position" value="<?=$h($e['position'])?>"></label>
<label class="core-inline"><input type="checkbox" name="discussion_closed" <?=$e['discussion_closed']?'checked':''?>><?=$h($tr('content_closed'))?></label></details>
<?php if($c['fields']): ?><details class="settings-advanced"><summary><?=$h($tr('material_fields'))?></summary><fieldset>
<?php foreach($c['fields'] as $k=>$f): $value=$c['values'][$k]??''; ?><label><?=$h($f['title'])?><?=$f['required']?' *':''?>
<?php if(cms_content_media_type($f['field_type'])): $fid='content-media-'.$k; ?><input readonly id="<?=$h($fid)?>" name="values[<?=$h($k)?>]" value="<?=$h($value)?>"><button type="button" data-<?=$f['field_type']==='image'?'image':'file'?>-field="<?=$h($fid)?>"<?=$f['field_type']==='image'?' data-image-preview="'.$h($fid.'-preview').'"':''?>><?=$h($tr('files'))?></button><button type="button" data-clear-field="<?=$h($fid)?>"><?=$h($tr('delete'))?></button>
<?php if($f['field_type']==='image'): ?><img id="<?=$h($fid.'-preview')?>" loading="lazy" <?=$value!==''?'src="'.$h('/vid/media-preview.php?path='.rawurlencode($value)).'"':'hidden'?> alt="" width="160"><?php endif; ?>
<?php elseif(cms_content_reference_type($f['field_type'])): $rid='content-reference-'.$k; ?>
<?php if($f['field_type']==='reference'): ?><input id="<?=$h($rid)?>" name="values[<?=$h($k)?>]" value="<?=$h($value)?>" pattern="c-[a-f0-9]{32}"><?php else: ?><textarea id="<?=$h($rid)?>" name="values[<?=$h($k)?>]" rows="3"><?=$h($value)?></textarea><?php endif; ?>
<?php else: require_once dirname(__DIR__,2).'/base-minimal/components/field-control.php';echo cms_material_control($f,$k,(string)$value,cms_locale(),['rows'=>3,'options'=>['0'=>cms_t('no'),'1'=>cms_t('yes')]]); ?>
<?php endif; ?></label>
<?php if(cms_content_reference_type($f['field_type'])): ?>
<details data-content-picker data-input="<?=$h($rid)?>" data-type="<?=$h($key)?>" data-field="<?=$h($k)?>" data-entry="<?=$h($e['entry_id'])?>" data-multiple="<?=$f['field_type']==='references'?'1':'0'?>" data-error="<?=$h($tr('unavailable'))?>">
<summary><?=$h($tr('content_pick_reference'))?></summary><label><?=$h($tr('find'))?><input type="search" data-picker-query></label><button type="button" data-picker-search><?=$h($tr('find'))?></button>
<div data-picker-items aria-live="polite"></div><nav class="core-inline"><button type="button" data-picker-prev disabled><?=$h($tr('previous'))?></button><span data-picker-page></span><button type="button" data-picker-next disabled><?=$h($tr('next'))?></button></nav>
</details><small><?=$h($tr($f['field_type']==='references'?'content_references_help':'content_reference_help'))?></small>
<?php endif; endforeach; ?></fieldset></details><script type="module" src="/templates/admin/assets/content-references.js?v=1"></script><?php endif; ?>
<?php if($c['sets']): ?><details class="settings-advanced"><summary><?=$h($tr('content_groups'))?></summary><fieldset><?php foreach($c['sets'] as $k=>$set): ?><label class="core-inline"><input type="checkbox" name="sets[]" value="<?=$h($k)?>" <?=in_array($k,$c['members'],true)?'checked':''?>><?=$h($set['title'])?></label><?php endforeach; ?></fieldset></details><?php endif; ?>
</div><?php require __DIR__.'/content-page-fields.php'; ?>
<input type="hidden" name="complete" value="1"><button type="submit"<?=cms_admin_icon_control('save',$tr('save'))?>><?=cms_admin_icon('save')?></button></form>
<?php require dirname(__DIR__,2).'/base-minimal/components/wysiwyg.php';require_once DR.'/system/editor-drafts.php'; ?>
<?=sps_editor_draft_script('material')?>
<script src="/templates/admin/assets/core/site-editor/editor-guard.js?v=2" defer></script>
<?php if($c['entry']): ?>
<?php require __DIR__.'/component-editor.php'; ?>
<?php if($c['page']['revision']): ?><details><summary><?=$h($tr('content_page_remove'))?></summary>
<form method="post" class="core-inline" action="<?=$h($actionUrl)?>"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['act'=>'remove_page','entry_id'=>$e['entry_id'],'revision'=>$e['revision'],'page_revision'=>$c['page']['revision'],'cset'=>$c['group']])?>
<label><input type="checkbox" name="confirm_remove" value="1" required><?=$h($tr('content_page_remove_help'))?></label>
<input type="hidden" name="complete" value="1"><button><?=$h($tr('delete'))?></button></form></details><?php endif; ?>
<?php if($e['state']==='archived'&&!$c['page']['revision']): ?><details><summary><?=$h($tr('delete'))?></summary>
<form method="post" action="<?=$h($actionUrl)?>" class="core-field-form"><?=sps_admin_csrf_input()?><?=cms_field_hidden(['act'=>'delete_entry','entry_id'=>$e['entry_id'],'revision'=>$e['revision'],'complete'=>'1'])?>
<label><input type="checkbox" name="confirm_remove" value="1" required><?=$h($tr('content_delete_permanent'))?></label><button><?=$h($tr('delete'))?></button></form></details><?php endif; ?>
<?php require __DIR__.'/content-translation.php'; ?>
</section><section data-admin-pane="history" data-label="<?=$h($tr('history'))?>">
<details><summary><?=$h($tr('content_incoming_links'))?> (<?=$h($c['incoming']['total'])?>)</summary><ul><?php foreach($c['incoming']['items'] as $link): ?><li><a href="<?=$h($url(['ctype'=>$link['type_key'],'entry_id'=>$link['entry_id']]))?>"><?=$h($link['title'])?></a><?php if($link['reply_no']!==null): ?> · <?=$h($tr('content_reply'))?> #<?=$h($link['reply_no'])?><?php endif; ?> · <?=$h($link['field_title'])?> · <?=$h($tr('content_'.$link['state']))?><?php if($link['archived']): ?> · <?=$h($tr('material_archived'))?><?php endif; ?></li><?php endforeach; ?></ul>
<nav class="core-inline"><?php foreach(['previous'=>$c['incoming']['number']-1,'next'=>$c['incoming']['number']+1] as $label=>$n): if($n>=1&&$n<=$c['incoming']['pages']): ?><a href="<?=$h($url(['ctype'=>$key,'entry_id'=>$e['entry_id'],'rp'=>$n]))?>"><?=$h($tr($label))?></a><?php endif; endforeach; ?></nav></details>
<details open><summary><?=$h($tr('history'))?> (<?=$h($c['history_total'])?>)</summary>
<ul><?php foreach($c['history'] as $r): ?><li><a href="<?=$h($url(['ctype'=>$key,'entry_id'=>$e['entry_id'],'hr'=>$r['revision'],'hp'=>$c['history_page']]))?>">#<?=$h($r['revision'])?></a> · <?=$h(gmdate('Y-m-d H:i',(int)$r['created_at']))?> UTC · <a href="<?=$h($url(['ctype'=>$key,'entry_id'=>$e['entry_id'],'hr'=>$r['revision'],'hp'=>$c['history_page'],'compare_revision'=>'previous']))?>"><?=$h($tr('history_compare').' · '.$tr('previous'))?></a></li><?php endforeach; ?></ul>
<nav class="core-inline" aria-label="<?=$h($tr('history'))?>"><?php foreach(['previous'=>$c['history_page']-1,'next'=>$c['history_page']+1] as $label=>$n): if($n>=1&&$n<=$c['history_pages']): ?><a href="<?=$h($url(['ctype'=>$key,'entry_id'=>$e['entry_id'],'hp'=>$n]))?>"><?=$h($tr($label))?></a><?php endif; endforeach; ?></nav>
<form method="get" action="core.php" class="core-field-form">
<?=cms_field_hidden(['view'=>'content_records','ctype'=>$key,'entry_id'=>$e['entry_id'],'hp'=>$c['history_page']]+$recordParams)?>
<label><?=$h($tr('history_from_revision'))?><input type="number" min="1" name="hr" value="<?=$h($c['revision_number']?:$e['revision'])?>" required></label>
<label><?=$h($tr('history_to_revision'))?><input type="number" min="1" name="compare_revision" value="<?=$h($c['comparison_target']!== (int)$e['revision']?($c['comparison_target']?:''):'')?>" placeholder="#<?=$h($e['revision'])?> · <?=$h($tr('mt_current'))?>"></label>
<button><?=$h($tr('history_compare'))?></button></form>
<?php if($c['comparison_requested']): ?>
<?php if($c['comparison']===null): ?><p role="status"><?=$h($tr('unavailable'))?></p><?php elseif(!$c['comparison']): ?><p role="status"><?=$h($tr('history_no_changes'))?></p><?php else: ?>
<div class="tables-wrap"><table class="tables cms-history-comparison"><thead><tr><th><?=$h($tr('history_field'))?></th><th>#<?=$h($c['revision_number'])?></th><th>#<?=$h($c['comparison_target'])?></th></tr></thead><tbody>
<?php $sections=['entry'=>'history_system_fields','groups'=>'groups','values'=>'history_parameters','translations'=>'translations'];foreach($c['comparison'] as $change): ?>
<tr><th scope="row"><?=$h($tr($sections[$change['section']]))?> · <?=$h($change['key'])?></th><td><pre class="cms-preserve"><?=$h(cms_content_history_display($change['before'],$change['has_before']))?></pre></td><td><pre class="cms-preserve"><?=$h(cms_content_history_display($change['after'],$change['has_after']))?></pre></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<?php if($c['revision_stale']): ?><p role="alert"><?=$h($tr('editor_revision_changed'))?></p><?php endif; ?>
<?php if($c['revision_text']!==null&&array_diff_assoc($c['revision_text'],$e)): ?><a href="<?=$h($url(['ctype'=>$key,'entry_id'=>$e['entry_id'],'hr'=>$c['revision_number'],'edit_version'=>(string)$e['revision']]))?>"><?=$h($tr('editor_revision_text'))?></a><?php endif; ?>
<?php if(!empty($c['material_unavailable'])): ?><p role="alert"><?=$h($tr('history_material_unavailable'))?></p><?php endif; ?>
<?php if($c['revision_text']!==null&&(int)$c['revision_number']!==(int)$e['revision']): ?><p><a href="<?=$h($url(['ctype'=>$key,'entry_id'=>$e['entry_id'],'hr'=>$c['revision_number'],'edit_version'=>(string)$e['revision'],'restore_scope'=>'material','restore_schema'=>(string)$type['revision']]))?>"><?=$h($tr('history_material_restore'))?></a></p><?php endif; ?>
<?php if($c['snapshot']!==false): ?><details><summary>JSON · #<?=$h($c['revision_number'])?></summary><pre class="cms-preserve"><?=$h($c['snapshot'])?></pre></details><?php endif; ?>
<?php endif; ?></details>
<?php endif; ?></section></div><?php endif; ?>
