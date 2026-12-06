<?php require_once dirname(__DIR__,2).'/base-minimal/components/field-control.php';require_once DR.'/system/core/content-layout.php';require_once DR.'/system/core/content-feed-format.php'; ?>
<?php $builder=$vm['builder'];$tr='cms_t';$h='cms_h';$yesNo=['0'=>$tr('no'),'1'=>$tr('yes')];$autoYesNo=['auto'=>$tr('content_auto')]+$yesNo;$tabs=['sections'=>'site_builder_sections']+(isset($builder['subforums'])?['subforums'=>'forum_subforums']:[])+['views'=>'content_view']+(isset($builder['navigation'])?['navigation'=>'navigation']:[])+['feeds'=>'content_feed_formats','rules'=>'site_builder_rules','access'=>'section_access']; ?>
<section class="site-builder" data-site-builder data-builder-primary="<?=$h($builder['primary'])?>">
<?php if(empty($vm['structure_tabs_in_chrome'])): ?><h3><?=$h(!empty($vm['builder_single'])?reset($builder['rows'])['title']:$tr('site_builder'))?></h3><?php endif; ?>
<nav hidden class="panel-tabs" aria-label="<?=$h($tr('site_builder'))?>"><?php foreach($tabs as $tab=>$label): ?><button type="button" data-builder-tab="<?=$h($tab)?>"><?=$h($tr($label))?></button><?php endforeach; ?></nav>
<?php if(empty($vm['builder_single'])): ?><p><?=$h($tr('site_builder_preserve'))?></p><?php endif; ?>
<?php foreach($tabs as $tab=>$label): ?>
<section data-builder-pane="<?=$h($tab)?>"><h4 class="workspace-fallback"><?=$h($tr($label))?></h4>
<?php if($tab==='navigation'): ?>
<?php $nav=$builder['navigation'];foreach($nav['groups'] as $g): $scope=$s['selected']['id'];$options=$g['options'];$formId='nav-'.$g['group_id']; ?>
<fieldset><legend><?=$h($g['group_id']==='gorizont'?$tr('menu'):($g['title']?:$g['group_id']))?></legend>
<?php require __DIR__.'/navigation-forms.php'; ?>
<button form="<?=$h($formId)?>" type="submit"<?=cms_admin_icon_control('save',$tr('save'))?>><?=cms_admin_icon('save')?></button></fieldset>
<?php endforeach; ?>
<?php elseif($tab==='subforums'): ?>
<?php $creating=!empty($vm['error'])&&($_POST['act']??null)==='create_subforum';$draft=$creating?$_POST:[]; ?>
<div class="structure-table"><table class="tables"><thead><tr><th><?=$h($tr('forum'))?></th><th><?=$h($tr('forum_subforums'))?></th><th><?=$h($tr('theme'))?></th></tr></thead><tbody>
<?php foreach($builder['forum_blocks'] as $forum): ?><tr><td><?=$h($forum['title'])?></td><td><ul><?php foreach($forum['groups'] as $key=>$node): if($key===$forum['set'])continue; ?>
<li><?=$h($node['path'])?> <small><code><?=$h($key)?></code></small></li><?php endforeach; ?></ul></td><td><?php foreach($forum['theme_links']??[] as $file=>$link): ?><div><a href="<?=$h($link)?>"><?=$h($file)?></a></div><?php endforeach; ?></td></tr><?php endforeach; ?></tbody></table></div>
<div class="structure-actions"><label><?=$h($tr('forum_add_block'))?><input form="forum-block-create" name="forum_title" required maxlength="4096" placeholder="<?=$h($tr('forum'))?>"></label>
<label><?=$h($tr('content_types'))?><select form="forum-block-create" name="source_type"><option value=""><?=$h($tr('content_new_type'))?></option><?php foreach($builder['sources']['types'] as $key=>$label): ?><option value="<?=$h($key)?>" <?=$key===$s['selected']['type_key']?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('catalog'))?><select form="forum-block-create" name="source_catalog"><option value=""><?=$h($tr('catalog_new'))?></option><?php foreach($builder['sources']['catalogs'] as $key=>$label): ?><option value="<?=$h($key)?>"><?=$h($label)?></option><?php endforeach; ?></select></label>
<button form="forum-block-create" type="submit"<?=cms_admin_icon_control('plus',$tr('forum_add_block'))?>><?=cms_admin_icon('plus')?></button></div>
<div data-structure-create<?=$creating?' data-structure-open':''?>>
<div id="subforum-draft" class="structure-draft" data-structure-draft>
<label><?=$h($tr('structure_location'))?><select form="subforum-create" name="parent_key" required><?php foreach($builder['subforums'] as $key=>$group): if($group['kind']!=='catalog')continue; ?><option value="<?=$h($key)?>" <?=$key===($draft['parent_key']??$s['selected']['set_key'])?'selected':''?>><?=$h($group['path'])?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('forum_node_kind'))?><select form="subforum-create" name="node_kind"><option value="catalog"><?=$h($tr('forum_subforum'))?></option><option value="category" <?=($draft['node_kind']??'')==='category'?'selected':''?>><?=$h($tr('forum_topic_group'))?></option></select></label>
<label><?=$h($tr('title'))?><input form="subforum-create" name="title" value="<?=$h(is_string($draft['title']??null)?$draft['title']:'')?>" required maxlength="4096"></label></div>
<div class="structure-actions"><button type="button" data-structure-add hidden aria-controls="subforum-draft" aria-expanded="false"<?=cms_admin_icon_control('plus',$tr('add'))?>><?=cms_admin_icon('plus')?></button>
<button form="subforum-create" type="submit" data-structure-save<?=cms_admin_icon_control('save',$tr('save'))?>><?=cms_admin_icon('save')?></button></div></div>
<?php else: ?>
<?php foreach($builder['rows'] as $r): $policy=($r['token']??'')!==''?($builder['policy']??[]):[];$n='sections['.$r['id'].']'; ?>
<fieldset class="site-builder-row" data-builder-row="<?=$h($r['id'])?>" data-builder-existing="<?=$r['token']!==''?1:0?>"><legend><span data-builder-name><?=$h($r['title'])?></span><?php if(empty($vm['builder_single'])): ?> · <?=$h($builder['presets'][$r['preset']]??$r['preset'])?><?php endif; ?></legend>
<?php if($tab==='sections'): ?>
<input type="hidden" name="<?=$h($n.'[token]')?>" value="<?=$h($r['token'])?>">
<?php if(!empty($vm['builder_single'])): ?><input type="hidden" data-builder-active name="<?=$h($n.'[active]')?>" value="<?=$h($r['active'])?>">
<?php else: ?><label class="core-inline"><?=$h($tr('enabled'))?><select data-builder-active name="<?=$h($n.'[active]')?>"><option value="0" <?=$r['active']?'':'selected'?>><?=$h($tr('no'))?></option><option value="1" <?=$r['active']?'selected':''?>><?=$h($tr('yes'))?></option></select></label><?php endif; ?>
<label><?=$h($tr('title'))?><input data-builder-title name="<?=$h($n.'[title]')?>" value="<?=$h($r['title'])?>" required></label>
<?php if(isset($r['records_url'])&&empty($vm['structure_tabs_in_chrome'])): ?><div><a href="<?=$h($r['records_url'])?>"><?=$h($tr('content_records'))?></a> · <a href="<?=$h($r['type_url'])?>"><?=$h($tr('content_types'))?></a> · <a href="<?=$h($r['access_url'])?>"><?=$h($tr('section_access'))?></a></div><?php endif; ?>

<label><?=$h($tr('structure_address'))?><input name="<?=$h($n.'[address]')?>" value="<?=$h($r['address'])?>" placeholder="/community/forum · https://forum.example.test" required></label>
<label ><?=$h($tr('site_builder_host_language'))?><?=cms_field_select($n.'[locale]',$builder['languages'],(string)$r['locale'])?></label>
<?php elseif($tab==='views'): ?>
<?php if(!empty($builder['layout_sources'])): ?><details class="settings-advanced"><summary><?=$h($tr('structure_layout_from'))?></summary>
<label><?=$h($tr('site_builder_sections'))?><?=cms_field_select('layout_source',[''=>'—']+$builder['layout_sources'],'')?></label>
<p><?=$h($tr('structure_layout_help'))?></p><button type="submit" name="review" value="layout"><?=$h($tr('structure_layout_copy'))?></button></details><?php endif; ?>
<?php if(!empty($vm['builder_single'])) echo cms_typical_settings_controls(cms_content_typical_forms(true,$n),cms_content_presets()[$r['preset']]??$r['view'],'typical_output_help'); ?>
<label><?=$h($tr('content_view'))?><?=cms_field_select($n.'[view]',$builder['views'],(string)$r['view'])?></label>
<div class="admin-disclosure-group" data-admin-disclosures aria-label="<?=$h($tr('content_view'))?>">
<details class="settings-advanced" open><summary><?=$h($tr('admin_selection'))?></summary>
<label><?=$h($tr('content_query'))?><textarea name="<?=$h($n.'[filter_text]')?>" rows="2"><?=$h($r['filter_text']??'')?></textarea></label>
<label><?=$h($tr('material_order'))?><?=cms_field_select($n.'[order]',array_map($tr,cms_content_order_modes()),(string)$r['order'])?></label>
<label><?=$h($tr('content_sort_field'))?><input name="<?=$h($n.'[sort_field]')?>" value="<?=$h($r['sort_field'])?>"></label>
<label><?=$h($tr('forum_pins'))?><textarea name="<?=$h($n.'[pin]')?>" rows="3" placeholder="c-…"><?=$h($r['pin'])?></textarea></label>
<?php if(($r['preset']??'')==='forum'): ?>
<label><?=$h($tr('forum_order'))?><?=cms_field_select($n.'[forum_order]',['title'=>$tr('title'),'position'=>$tr('position'),'activity'=>$tr('content_last_activity')],$r['forum_order'])?></label>
<label><?=$h($tr('forum_positions'))?><textarea name="<?=$h($n.'[forum_positions]')?>" rows="3" placeholder="sf_…"><?=$h($r['forum_positions'])?></textarea></label><?php endif; ?>
</details><details class="settings-advanced"><summary><?=$h($tr('theme'))?></summary>
<?php foreach($builder['variant_fields']??[] as $field): $value=$r[$field['key']]??''; ?>
<label><?=$h($field['label'])?><?=cms_field_select($n.'['.$field['key'].']',cms_block_variant_choices($field['options'],$value),$value)?></label>
<?php endforeach; ?>
<?php if(!empty($builder['theme_links'])): ?><div class="structure-theme-files"><span><?=$h($tr('theme_editor'))?></span><?php foreach($builder['theme_links'] as $file=>$link): ?> <a href="<?=$h($link)?>"><?=$h($file)?></a><?php endforeach; ?></div><?php endif; ?>
<?php foreach($builder['layout_enums'] as $setting=>[$default,$label,$choices]): ?><label><?=$h($tr($label))?><?=cms_field_select($n.'['.$setting.']',cms_function_local_options($setting,(string)$r[$setting],array_map($tr,$choices),$policy),(string)$r[$setting])?></label><?php endforeach; ?>
<label><?=$h($tr('content_image_field'))?><input name="<?=$h($n.'[image_field]')?>" value="<?=$h($r['image_field'])?>"></label>
<label><?=$h($tr('content_date_field'))?><input name="<?=$h($n.'[date_field]')?>" value="<?=$h($r['date_field'])?>"></label>
</details><details class="settings-advanced"><summary><?=$h($tr('material_fields'))?></summary>
<?php foreach(['preview_groups'=>'content_preview_groups','detail_groups'=>'content_detail_groups'] as $setting=>$label): ?><label><?=$h($tr($label))?><textarea name="<?=$h($n.'['.$setting.']')?>" rows="3"><?=$h($r[$setting])?></textarea></label><?php endforeach; ?>
<?php foreach(['preview_fields'=>'content_preview_fields','detail_fields'=>'content_detail_fields'] as $setting=>$label): ?><label><?=$h($tr($label))?><textarea name="<?=$h($n.'['.$setting.']')?>" rows="2"><?=$h($r[$setting])?></textarea><small><?=$h($tr('content_order_help'))?></small></label><?php endforeach; ?>
<?php foreach(cms_content_field_flags() as $setting=>$label): ?><label><?=$h($tr($label))?><?=cms_field_select($n.'['.$setting.']',cms_function_local_options($setting,(string)$r[$setting],$autoYesNo,$policy),(string)$r[$setting])?></label><?php endforeach; ?>
<label class="core-inline"><?=$h($tr('material_show_fields'))?><?=cms_field_select($n.'[show_fields]',$yesNo,$r['show_fields']?'1':'0')?></label>
</details></div>
<label><?=$h($tr('records_per_page'))?><input type="number" min="1" max="200" name="<?=$h($n.'[size]')?>" value="<?=$h($r['size'])?>" required></label>
<?php elseif($tab==='feeds'): ?>
<?php if(!empty($r['block_id'])&&!empty($r['active'])&&!empty($r['type_enabled'])&&($r['visibility']??null)==='public'&&(int)$r['page_access']===1):
require_once __DIR__.'/copy-address.php';require_once DR.'/system/core/content-feeds.php';
$publicPlacement=cms_content_public_placements(cms_db(),[(int)$r['block_id']],false)[(int)$r['block_id']]??null;
if($publicPlacement) foreach(cms_content_feed_formats($publicPlacement['config'],$policy) as $format):
$origin=$publicPlacement['host_origin']??cms_primary_origin(); ?>
<div class="admin-address-row"><strong><?=$h($format==='rss'?'RSS':'JSON')?></strong><?php cms_admin_copy_address($origin.cms_content_feed_path((int)$r['block_id'],$format,$r['locale'])); ?></div>
<?php endforeach; endif; ?>
<?php $feedControls=cms_content_feed_controls($r,$policy);$feedName=$n.'[feed_modes]';require __DIR__.'/feed-mode-controls.php'; ?>
<label><?=$h($tr('content_feed_title'))?><input type="text" name="<?=$h($n.'[feed_title]')?>" value="<?=$h($r['feed_title'])?>"></label>
<label><?=$h($tr('content_feed_description'))?><textarea name="<?=$h($n.'[feed_description]')?>" rows="2"><?=$h($r['feed_description'])?></textarea></label>
<label><?=$h($tr('content_feed_size'))?><input type="number" min="1" max="200" name="<?=$h($n.'[feed_size]')?>" value="<?=$h($r['feed_size'])?>" required></label>
<label><?=$h($tr('content_feed_text'))?><?=cms_field_select($n.'[feed_text]',array_map($tr,['summary'=>'description','full'=>'content_feed_full']),(string)$r['feed_text'])?></label>
<label><?=$h($tr('content_feed_attachments'))?><?=cms_field_select($n.'[feed_attachments]',cms_function_local_options('feed_attachments',(string)$r['feed_attachments'],$yesNo,$policy),(string)$r['feed_attachments'])?></label>
<label><?=$h($tr('content_feed_order'))?><?=cms_field_select($n.'[feed_order]',array_map($tr,cms_content_feed_orders()),(string)$r['feed_order'])?></label>
<?php $feedSourceName=$n.'[feed_sources]';$feedSourceValue=$r['feed_sources'];$feedSourceChoices=$builder['feedSourceChoices']??[];require __DIR__.'/feed-source-controls.php'; ?>
<?php elseif($tab==='access'): ?>
<?php if(!empty($r['shared_type'])): ?><p class="comment"><?=$h($tr('structure_shared_type'))?> <a href="<?=$h('core.php?view=section_access&ctype='.rawurlencode($r['type_key']))?>"><?=$h($tr('section_access'))?></a> · <a href="<?=$h('core.php?view=section_access&placement_id='.(int)$r['block_id'])?>"><?=$h($tr('placement_access_own'))?></a></p><?=cms_field_hidden([$n.'[visibility]'=>$r['visibility'],$n.'[default_role]'=>$r['default_role']])?>
<?php else: ?>
<label><?=$h($tr('scope_visibility'))?><select name="<?=$h($n.'[visibility]')?>"><?php foreach(['public','registered','assigned'] as $mode): ?><option value="<?=$h($mode)?>" <?=$mode===$r['visibility']?'selected':''?>><?=$h($tr('scope_visibility_'.$mode))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('scope_default'))?><select name="<?=$h($n.'[default_role]')?>"><?php foreach(['reader','member','blocked'] as $role): ?><option value="<?=$h($role)?>" <?=$role===$r['default_role']?'selected':''?>><?=$h($tr('scope_'.$role))?></option><?php endforeach; ?></select></label>
<?php if(isset($r['access_url'])&&empty($vm['structure_tabs_in_chrome'])): ?><a href="<?=$h($r['access_url'])?>"><?=$h($tr('section_access'))?></a><?php endif; ?>
<?php endif; ?>
<?php else: ?>
<label><?=$h($tr('content_comment_page_size'))?><input type="number" min="1" max="200" name="<?=$h($n.'[comment_size]')?>" value="<?=$h($r['comment_size'])?>" required></label>
<?php if(!empty($r['shared_type'])): ?><p class="comment"><?=$h($tr('structure_shared_type'))?> <a href="<?=$h('core.php?view=content_types&ctype='.rawurlencode($r['type_key']))?>"><?=$h($tr('content_types'))?></a></p><?php endif; ?>
<?php foreach(cms_content_rule_labels() as $key=>$label): if(!empty($r['shared_type'])) {echo cms_field_hidden([$n.'['.$key.']'=>(string)$r[$key]]);continue;} ?><label class="core-inline"><?=$h($tr($label))?><?=cms_field_select($n.'['.$key.']',$yesNo,$r[$key]?'1':'0')?></label><?php endforeach; ?>
<?php endif; ?>
</fieldset><?php endforeach; endif; ?>
</section><?php endforeach; ?>
<input type="hidden" name="sections_complete" value="1">
</section>
<script type="module" src="/templates/admin/assets/site-builder.js?v=7"></script>
<script type="module" src="/templates/admin/assets/content-layout.js?v=3"></script>
