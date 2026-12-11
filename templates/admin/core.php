<?php require_once dirname(__DIR__).'/base-minimal/components/field-control.php'; ?>
<?php $h='cms_h';$tr='cms_t';$v=$vm['view'];$base='core.php?view='.$v;
if(isset($settingsScope)) $base.='&section_uid='.rawurlencode($settingsScope['id']);
if($v==='blocks'&&!empty($vm['selected_block'])) $base.='&'.http_build_query(['page_uid'=>$vm['page_uid'],'block_id'=>$vm['selected_block']]); ?>
<section class="content">
<?php if($v!=='site_builder'): $view=$v;require __DIR__.'/components/core-navigation.php'; endif; ?>
<?php if($vm['notice']!==''): ?><p role="<?=$vm['error']?'alert':'status'?>"><?=$h($vm['notice'])?></p><?php endif; ?>
<?php if(!$vm['ready']&&$v!=='runtime'&&isset($vm['database'])): ?><p><?=$h($vm['database']['name'])?> <?=$h($vm['database']['version']??'—')?> / <?=$h($vm['database']['target'])?></p><?php endif; ?>
<?php if(!$vm['ready']) return; ?>
<?php if(in_array($v,['blocks','translations'],true)&&empty($vm['selected_block'])&&!isset($settingsScope)): ?>
<form method="get" class="core-inline"><input type="hidden" name="view" value="<?=$h($v)?>">
<label><?=$h($tr('choose_page'))?><select name="page_uid"><?php foreach($vm['pages'] as $uid=>$p): ?><option value="<?=$h($uid)?>" <?=$uid===$vm['page_uid']?'selected':''?>><?=$h($p['label'])?></option><?php endforeach; ?></select></label>
<?php if($v==='translations'): ?><label><?=$h($tr('language'))?><select name="language"><?php foreach($vm['languages'] as $lang=>$name): ?><option value="<?=$h($lang)?>" <?=$lang===$vm['language']?'selected':''?>><?=$h($name)?></option><?php endforeach; ?></select></label><?php endif; ?>
<button><?=$h($tr('find'))?></button></form>
<?php endif; ?>
<?php if($v==='blocks'&&$vm['page_uid']!==''): ?>
<?php if(!empty($vm['selected_block'])): ?><p><a href="<?=$h(isset($settingsScope)?'core.php?view=blocks&section_uid='.rawurlencode($settingsScope['id']):cms_structure_url('@blocks'))?>">← <?=$h($tr('blocks'))?></a></p><?php else: ?><p><?=$h($tr('block_help'))?></p><?php endif; ?>
<?php if($vm['presets']): require __DIR__.'/components/content-presets.php'; endif; ?>
<div class="admin-disclosure-group" data-admin-disclosures aria-label="<?=$h($tr('admin_page_blocks'))?>">
<?php foreach($vm['block_forms'] as $b): ?>
<details <?=!empty($vm['selected_block'])||!$b['id']?'open':''?>><summary><?=$h(($b['id']?'#'.$b['id'].' · ':$tr('add').' · ').$b['label'])?></summary>
<?php if($b['editable']): ?>
<?php if(!empty($b['functions'])): $moduleView=cms_presentation_module_view($b['module_id']); ?><p><a href="<?=$h(cms_theme_editor_url(cms_active_theme_root(),'blocks/'.$moduleView.'.php',$b['id']?$b['id'].':'.$moduleView:null))?>"><?=cms_h(cms_mt('site-editor','theme_functions'))?></a>: <?=$h(implode(', ',$b['functions']))?></p><?php endif; ?>
<form method="post" action="<?=$h($base)?>" class="core-field-form">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'save_block','page_uid'=>$vm['page_uid'],'module_id'=>$b['module_id'],'block_id'=>$b['id'],'revision'=>$b['revision']])?>
<?php if($b['module_id']==='@content'):
    $settings=array_column($b['fields'],'value','key');$currentView=$settings['view']??'';
    if(isset(cms_theme_collection_contracts()[$currentView])) echo cms_typical_settings_controls(cms_content_typical_forms(true),cms_content_presets()[$settings['type']??'']??$currentView,'typical_output_help');
endif; ?>
<div class="admin-disclosure-group" data-admin-disclosures aria-label="<?=$h($tr('settings'))?>">
<?php foreach(cms_admin_block_field_groups($b['fields']) as $label=>$fields): ?>
<details class="settings-advanced" <?=$label==='settings'||$label==='admin_selection'||$label==='content_view'?'open':''?>><summary><?=$h($tr($label))?></summary>
<?php foreach($fields as $field) require __DIR__.'/components/block-field.php'; ?></details><?php endforeach; ?></div>
<label><?=$h($tr('position'))?><input type="number" min="0" name="position" value="<?=$h($b['position'])?>" required></label>
<?php if(empty($vm['selected_block'])): ?><label class="core-inline"><input type="checkbox" name="enabled" <?=$b['enabled']?'checked':''?>><?=$h($tr('enabled'))?></label><?php endif; ?>
<?php if(!empty($vm['selected_block'])): ?><button type="submit"<?=cms_admin_icon_control('check',$tr('save'))?>><?=cms_admin_icon('check')?></button><?php else: ?><button><?=$h($tr('save'))?></button><?php endif; ?></form>
<?php endif; ?>
<?php if($b['id']&&empty($vm['selected_block'])&&(int)$b['id']!==($settingsScope['block_id']??null)): ?><form method="post" action="<?=$h($base)?>"><?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'delete_block','page_uid'=>$vm['page_uid'],'block_id'=>$b['id'],'revision'=>$b['revision']])?><button><?=$h($tr('delete'))?></button></form><?php endif; ?>
</details><?php endforeach; ?></div><script type="module" src="/templates/admin/assets/content-layout.js?v=3"></script>
<?php elseif($v==='components'): require __DIR__.'/components/component-library.php'; ?>
<?php elseif($v==='branding'): require __DIR__.'/components/branding.php'; ?>
<?php elseif($v==='site_builder'): require __DIR__.'/components/structures.php'; ?>
<?php elseif(in_array($v,['content_types','content_groups','content_records'],true)): require __DIR__.'/components/content-admin.php'; ?>
<?php if($v==='content_types'): ?><script type="module" src="/templates/admin/assets/content-layout.js?v=3"></script><?php endif; ?>
<?php elseif($v==='services'): require __DIR__.'/components/core-services.php'; ?>
<?php elseif($v==='runtime'): require __DIR__.'/components/runtime-settings.php'; ?>
<?php elseif($v==='feed_catalog'): require __DIR__.'/components/discovery-feeds.php'; ?>
<?php elseif($v==='search'): require __DIR__.'/components/search-settings.php'; ?>
<?php elseif($v==='public_addresses'): require __DIR__.'/components/public-address-settings.php'; ?>
<?php elseif($v==='widgets'): require __DIR__.'/components/widget-settings.php'; ?>
<?php elseif($v==='editors'): require __DIR__.'/components/editor-settings.php'; ?>
<?php elseif($v==='accounts'||$v==='access'): require __DIR__.'/components/account-directory.php'; ?>
<?php elseif($v==='section_access'): require __DIR__.'/components/content-access.php'; ?>
<?php elseif($v==='hosts'): ?>
<p><?=$h($tr('primary_origin'))?>: <?=$h($vm['origin']?:'—')?>. <?=$h($tr('host_help'))?></p>
<?php $forms=$vm['hosts'];$forms[]=['origin'=>'','locale'=>'en','home_uid'=>'','revision'=>0];foreach($forms as $host): ?>
<details <?=$host['revision']?'':'open'?>><summary><?=$h($host['origin']?:$tr('add'))?></summary><form method="post" class="core-field-form" action="<?=$h($base)?>">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'save_host','revision'=>$host['revision']])?>
<label><?=$h($tr('origin'))?><input name="origin" type="url" required <?=$host['revision']?'readonly':''?> value="<?=$h($host['origin'])?>" placeholder="https://en.example.test"></label>
<label><?=$h($tr('language'))?><select name="locale"><?php foreach($vm['languages'] as $id=>$name): ?><option value="<?=$h($id)?>" <?=$id===$host['locale']?'selected':''?>><?=$h($name)?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('choose_page'))?><select name="home_uid" required><option value=""></option><?php foreach($vm['pages'] as $uid=>$p): if(!$p['public'])continue;?><option value="<?=$h($uid)?>" <?=$uid===$host['home_uid']?'selected':''?>><?=$h($p['label'])?></option><?php endforeach; ?></select></label><button><?=$h($tr('save'))?></button></form>
<?php if($host['revision']): ?><form method="post" action="<?=$h($base)?>"><?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'delete_host','origin'=>$host['origin'],'revision'=>$host['revision']])?><button><?=$h($tr('delete'))?></button></form><?php endif; ?></details><?php endforeach; ?>
<?php elseif($v==='translations'&&$vm['page_uid']!==''): $t=$vm['translation']??['title'=>'','description'=>'','body'=>'','revision'=>0]; ?>
<form method="post" class="core-field-form" action="<?=$h($base)?>">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'save_translation','page_uid'=>$vm['page_uid'],'language'=>$vm['language'],'revision'=>$t['revision']])?>
<label><?=$h($tr('title'))?><input name="title" value="<?=$h($t['title'])?>" required></label><label><?=$h($tr('description'))?><input name="description" value="<?=$h($t['description'])?>"></label>
<label><?=$h($tr('body'))?><textarea name="body" rows="10"><?=$h($t['body'])?></textarea></label><button><?=$h($tr('save'))?></button></form>
<?php if($t['revision']): ?><form method="post" action="<?=$h($base)?>"><?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'delete_translation','page_uid'=>$vm['page_uid'],'language'=>$vm['language'],'revision'=>$t['revision']])?><button><?=$h($tr('delete'))?></button></form><?php endif; ?>
<?php $versions=$vm['translation_history']??[];$retained=array_filter($versions,static fn($r)=>!(int)$r['deleted']);if($retained): ?>
<details><summary><?=$h($tr('history'))?></summary><form method="post" action="<?=$h($base)?>">
<?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'restore_translation','page_uid'=>$vm['page_uid'],'language'=>$vm['language'],'revision'=>$t['revision'],'head'=>$versions[0]['version']])?>
<label><?=$h($tr('history_from_revision'))?><select name="version" required>
<?php foreach($retained as $v): ?><option value="<?=$h($v['version'])?>">#<?=$h($v['version'])?> · <?=$h(gmdate('Y-m-d H:i:s',(int)$v['saved']).' UTC')?></option><?php endforeach; ?>
</select></label><button><?=$h($tr('typical_restore'))?></button></form></details>
<?php endif; ?>
<?php endif; ?>
</section>
