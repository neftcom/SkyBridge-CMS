<?php require_once dirname(__DIR__).'/base-minimal/components/field-control.php'; ?>
<?php $h='cms_h';$tr='cms_t';$v=$vm['view'];$base='core.php?view='.$v;
if(isset($settingsScope)) $base.='&section_uid='.rawurlencode($settingsScope['id']);
if($v==='blocks'&&!empty($vm['selected_block'])) $base.='&'.http_build_query(['page_uid'=>$vm['page_uid'],'block_id'=>$vm['selected_block']]); ?>
<section class="content">
<?php if($v!=='site_builder'): $view=$v;require __DIR__.'/components/core-navigation.php'; endif; ?>
<?php if($vm['notice']!==''): ?><p role="<?=$vm['error']?'alert':'status'?>"><?=$h($vm['notice'])?></p><?php endif; ?>
<?php if(!$vm['ready']||$v==='services'): ?><p>SQLite <?=$h($vm['sqlite']??'—')?> / <?=$h($vm['target']??'')?></p><?php endif; ?>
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
<?php foreach(cms_admin_block_field_groups($b['fields']) as $label=>$fields): ?>
<details class="settings-advanced" <?=$label==='settings'||$label==='admin_selection'||$label==='content_view'?'open':''?>><summary><?=$h($tr($label))?></summary>
<?php foreach($fields as $field) require __DIR__.'/components/block-field.php'; ?></details><?php endforeach; ?>
<label><?=$h($tr('position'))?><input type="number" min="0" name="position" value="<?=$h($b['position'])?>" required></label>
<?php if(empty($vm['selected_block'])): ?><label class="core-inline"><input type="checkbox" name="enabled" <?=$b['enabled']?'checked':''?>><?=$h($tr('enabled'))?></label><?php endif; ?>
<?php if(!empty($vm['selected_block'])): ?><button type="submit"<?=cms_admin_icon_control('check',$tr('save'))?>><?=cms_admin_icon('check')?></button><?php else: ?><button><?=$h($tr('save'))?></button><?php endif; ?></form>
<?php endif; ?>
<?php if($b['id']&&empty($vm['selected_block'])&&(int)$b['id']!==($settingsScope['block_id']??null)): ?><form method="post" action="<?=$h($base)?>"><?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'delete_block','page_uid'=>$vm['page_uid'],'block_id'=>$b['id'],'revision'=>$b['revision']])?><button><?=$h($tr('delete'))?></button></form><?php endif; ?>
</details><?php endforeach; ?><script type="module" src="/templates/admin/assets/content-layout.js?v=2"></script>
<?php elseif($v==='components'): require __DIR__.'/components/component-library.php'; ?>
<?php elseif($v==='branding'): require __DIR__.'/components/branding.php'; ?>
<?php elseif($v==='site_builder'): require __DIR__.'/components/structures.php'; ?>
<?php elseif(in_array($v,['content_types','content_groups','content_records'],true)): require __DIR__.'/components/content-admin.php'; ?>
<?php if($v==='content_types'): ?><script type="module" src="/templates/admin/assets/content-layout.js?v=2"></script><?php endif; ?>
<?php elseif($v==='services'): ?>
<ul><?php foreach($vm['services'] as $id=>$label): ?><li><strong><?=cms_h(cms_t($label))?></strong> <code><?=cms_h($id)?></code></li><?php endforeach; ?></ul>
<h3><?=cms_h(cms_t('core_components'))?></h3><ul><?php foreach($vm['core_packages'] as $id=>$row): ?><li><strong><?=cms_h($row['title'])?></strong> · <?=cms_h($vm['core_health_labels'][$row['state']]??$row['state'])?><?php if($row['missing']): ?><ul><?php foreach($row['missing'] as $path): ?><li><code><?=cms_h($path)?></code></li><?php endforeach; ?></ul><?php endif; ?><?php if($row['extensions']): ?> · <?=cms_h(implode(', ',$row['extensions']))?><?php endif; ?></li><?php endforeach; ?></ul>
<h3><?=cms_h(cms_t('search'))?></h3>
<ul><?php foreach($vm['providers'] as $module=>$cap): ?><li><?=cms_h($module)?> · <?=cms_h(implode(', ',array_keys($cap['types'])))?></li><?php endforeach; ?></ul>
<?php elseif($v==='search'): require __DIR__.'/components/search-settings.php'; ?>
<?php elseif($v==='sitemap'): require __DIR__.'/components/sitemap-settings.php'; ?>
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
<?php elseif($v==='backups'): ?>
<p><a href="/vid/update.php"><?=$h($tr('mt_update'))?></a></p>
<form method="post" action="<?=$h($base)?>"><?=cms_field_hidden(['csrf'=>$vm['csrf'],'act'=>'snapshot'])?><button><?=$h($tr('snapshot'))?></button></form>
<ul><?php foreach($vm['snapshots'] as $s): ?><li><a href="<?=$h($base.'&download='.rawurlencode($s['name']))?>"><?=$h($s['name'])?></a> · <?=$h($s['bytes'])?> B</li><?php endforeach; ?></ul>
<?php endif; ?>
</section>
