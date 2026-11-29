<?php $builder=$vm['builder'];$tr='cms_t';$h='cms_h';$tabs=['sections'=>'site_builder_sections','addresses'=>'site_builder_addresses','views'=>'content_view','feeds'=>'content_feed_formats','rules'=>'site_builder_rules','access'=>'section_access']; ?>
<section class="site-builder" data-site-builder data-builder-primary="<?=$h($builder['primary'])?>">
<h3><?=$h(!empty($vm['builder_single'])?reset($builder['rows'])['title']:$tr('site_builder'))?></h3>
<nav class="panel-tabs" aria-label="<?=$h($tr('site_builder'))?>"><?php foreach($tabs as $tab=>$label): ?><button type="button" data-builder-tab="<?=$h($tab)?>"><?=$h($tr($label))?></button><?php endforeach; ?></nav>
<?php if(empty($vm['builder_single'])): ?><p><?=$h($tr('site_builder_preserve'))?></p><?php endif; ?>
<?php foreach($tabs as $tab=>$label): ?>
<section data-builder-pane="<?=$h($tab)?>"><h4><?=$h($tr($label))?></h4>
<?php if($tab==='addresses'): ?><p><code><?=$h($builder['primary'])?></code> · <?=$h($tr('site_builder_dns'))?></p><?php endif; ?>
<?php foreach($builder['rows'] as $r): $n='sections['.$r['id'].']'; ?>
<fieldset class="site-builder-row" data-builder-row="<?=$h($r['id'])?>" data-builder-existing="<?=$r['token']!==''?1:0?>"><legend><span data-builder-name><?=$h($r['title'])?></span> · <?=$h($builder['presets'][$r['preset']]??$r['preset'])?></legend>
<?php if($tab==='sections'): ?>
<input type="hidden" name="<?=$h($n.'[token]')?>" value="<?=$h($r['token'])?>">
<?php if(!empty($vm['builder_single'])): ?><input type="hidden" data-builder-active name="<?=$h($n.'[active]')?>" value="<?=$h($r['active'])?>">
<?php else: ?><label class="core-inline"><?=$h($tr('enabled'))?><select data-builder-active name="<?=$h($n.'[active]')?>"><option value="0" <?=$r['active']?'':'selected'?>><?=$h($tr('no'))?></option><option value="1" <?=$r['active']?'selected':''?>><?=$h($tr('yes'))?></option></select></label><?php endif; ?>
<label><?=$h($tr('title'))?><input data-builder-title name="<?=$h($n.'[title]')?>" value="<?=$h($r['title'])?>" required></label>
<?php if(isset($r['records_url'])): ?><div><a href="<?=$h($r['records_url'])?>"><?=$h($tr('content_records'))?></a> · <a href="<?=$h($r['type_url'])?>"><?=$h($tr('content_types'))?></a> · <a href="<?=$h($r['access_url'])?>"><?=$h($tr('section_access'))?></a></div><?php endif; ?>
<?php elseif($tab==='addresses'): ?>
<label><?=$h($tr('site_builder_slug'))?><input data-builder-slug name="<?=$h($n.'[slug]')?>" value="<?=$h($r['slug'])?>" required></label>
<label><?=$h($tr('site_builder_addresses'))?><select data-builder-mode name="<?=$h($n.'[mode]')?>"><?php foreach(['path','subdomain','domain'] as $mode): ?><option value="<?=$h($mode)?>" <?=$mode===$r['mode']?'selected':''?>><?=$h($tr('site_builder_'.$mode))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('site_builder_host'))?><input data-builder-host name="<?=$h($n.'[host]')?>" placeholder="https://example.test" value="<?=$h($r['host'])?>"></label>
<output data-builder-address></output>
<label data-builder-host-language><?=$h($tr('site_builder_host_language'))?><select name="<?=$h($n.'[locale]')?>"><?php foreach($builder['languages'] as $code=>$name): ?><option value="<?=$h($code)?>" <?=$code===$r['locale']?'selected':''?>><?=$h($name)?></option><?php endforeach; ?></select></label>
<?php elseif($tab==='views'): ?>
<label><?=$h($tr('content_view'))?><select name="<?=$h($n.'[view]')?>"><?php foreach($builder['views'] as $key=>$name): ?><option value="<?=$h($key)?>" <?=$key===$r['view']?'selected':''?>><?=$h($name)?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('content_query'))?><textarea name="<?=$h($n.'[filter_text]')?>" rows="2"><?=$h($r['filter_text']??'')?></textarea></label>
<label><?=$h($tr('material_order'))?><select name="<?=$h($n.'[order]')?>"><?php foreach(cms_content_order_modes() as $key=>$name): ?><option value="<?=$h($key)?>" <?=$key===$r['order']?'selected':''?>><?=$h($tr($name))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('content_sort_field'))?><input name="<?=$h($n.'[sort_field]')?>" value="<?=$h($r['sort_field'])?>"></label>
<label><?=$h($tr('content_pin'))?><input name="<?=$h($n.'[pin]')?>" value="<?=$h($r['pin'])?>"></label>
<?php foreach($builder['layout_enums'] as $setting=>[$default,$label,$choices]): ?><label><?=$h($tr($label))?><select name="<?=$h($n.'['.$setting.']')?>"><?php foreach($choices as $key=>$name): ?><option value="<?=$h($key)?>" <?=(string)$key===$r[$setting]?'selected':''?>><?=$h($tr($name))?></option><?php endforeach; ?></select></label><?php endforeach; ?>
<label><?=$h($tr('content_image_field'))?><input name="<?=$h($n.'[image_field]')?>" value="<?=$h($r['image_field'])?>"></label>
<label><?=$h($tr('content_date_field'))?><input name="<?=$h($n.'[date_field]')?>" value="<?=$h($r['date_field'])?>"></label>
<?php foreach(['preview_groups'=>'content_preview_groups','detail_groups'=>'content_detail_groups'] as $setting=>$label): ?><label><?=$h($tr($label))?><textarea name="<?=$h($n.'['.$setting.']')?>" rows="3"><?=$h($r[$setting])?></textarea></label><?php endforeach; ?>
<?php foreach(['preview_fields'=>'content_preview_fields','detail_fields'=>'content_detail_fields'] as $setting=>$label): ?><label><?=$h($tr($label))?><textarea name="<?=$h($n.'['.$setting.']')?>" rows="2"><?=$h($r[$setting])?></textarea><small><?=$h($tr('content_order_help'))?></small></label><?php endforeach; ?>
<?php foreach(['show_summary'=>'description','show_type'=>'content_types','show_date'=>'material_date','show_author'=>'content_author'] as $setting=>$label): ?><label><?=$h($tr($label))?><select name="<?=$h($n.'['.$setting.']')?>"><?php foreach(['auto'=>'content_auto','0'=>'no','1'=>'yes'] as $key=>$name): ?><option value="<?=$h($key)?>" <?=(string)$key===$r[$setting]?'selected':''?>><?=$h($tr($name))?></option><?php endforeach; ?></select></label><?php endforeach; ?>
<label class="core-inline"><?=$h($tr('material_show_fields'))?><select name="<?=$h($n.'[show_fields]')?>"><option value="0" <?=$r['show_fields']?'':'selected'?>><?=$h($tr('no'))?></option><option value="1" <?=$r['show_fields']?'selected':''?>><?=$h($tr('yes'))?></option></select></label>
<label><?=$h($tr('records_per_page'))?><input type="number" min="1" max="200" name="<?=$h($n.'[size]')?>" value="<?=$h($r['size'])?>" required></label>
<?php elseif($tab==='feeds'): ?>
<label><?=$h($tr('content_feed_formats'))?><select name="<?=$h($n.'[feed_format]')?>"><?php foreach(['off'=>$tr('content_feed_off'),'rss'=>'RSS','json'=>'JSON Feed','both'=>$tr('content_feed_both')] as $key=>$name): ?><option value="<?=$h($key)?>" <?=$key===$r['feed_format']?'selected':''?>><?=$h($name)?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('content_feed_title'))?><input type="text" name="<?=$h($n.'[feed_title]')?>" value="<?=$h($r['feed_title'])?>"></label>
<label><?=$h($tr('content_feed_description'))?><textarea name="<?=$h($n.'[feed_description]')?>" rows="2"><?=$h($r['feed_description'])?></textarea></label>
<label><?=$h($tr('content_feed_size'))?><input type="number" min="1" max="200" name="<?=$h($n.'[feed_size]')?>" value="<?=$h($r['feed_size'])?>" required></label>
<label><?=$h($tr('content_feed_text'))?><select name="<?=$h($n.'[feed_text]')?>"><?php foreach(['summary'=>'description','full'=>'content_feed_full'] as $key=>$name): ?><option value="<?=$h($key)?>" <?=$key===$r['feed_text']?'selected':''?>><?=$h($tr($name))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('content_feed_attachments'))?><select name="<?=$h($n.'[feed_attachments]')?>"><option value="0" <?=$r['feed_attachments']?'':'selected'?>><?=$h($tr('no'))?></option><option value="1" <?=$r['feed_attachments']?'selected':''?>><?=$h($tr('yes'))?></option></select></label>
<label><?=$h($tr('content_feed_order'))?><select name="<?=$h($n.'[feed_order]')?>"><?php foreach(cms_content_feed_orders() as $key=>$name): ?><option value="<?=$h($key)?>" <?=$key===$r['feed_order']?'selected':''?>><?=$h($tr($name))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('content_feed_sources'))?><textarea name="<?=$h($n.'[feed_sources]')?>" rows="2"><?=$h($r['feed_sources'])?></textarea></label>
<?php elseif($tab==='access'): ?>
<label><?=$h($tr('scope_visibility'))?><select name="<?=$h($n.'[visibility]')?>"><?php foreach(['public','registered','assigned'] as $mode): ?><option value="<?=$h($mode)?>" <?=$mode===$r['visibility']?'selected':''?>><?=$h($tr('scope_visibility_'.$mode))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('scope_default'))?><select name="<?=$h($n.'[default_role]')?>"><?php foreach(['reader','member','blocked'] as $role): ?><option value="<?=$h($role)?>" <?=$role===$r['default_role']?'selected':''?>><?=$h($tr('scope_'.$role))?></option><?php endforeach; ?></select></label>
<?php if(isset($r['access_url'])): ?><a href="<?=$h($r['access_url'])?>"><?=$h($tr('section_access'))?></a><?php endif; ?>
<?php else: ?>
<label><?=$h($tr('content_comment_page_size'))?><input type="number" min="1" max="200" name="<?=$h($n.'[comment_size]')?>" value="<?=$h($r['comment_size'])?>" required></label>
<?php foreach(['comments'=>'content_comments','moderated'=>'content_moderated','allow_create'=>'content_allow_create','submit_moderated'=>'content_submit_moderated'] as $key=>$label): ?><label class="core-inline"><?=$h($tr($label))?><select name="<?=$h($n.'['.$key.']')?>"><option value="0" <?=$r[$key]?'':'selected'?>><?=$h($tr('no'))?></option><option value="1" <?=$r[$key]?'selected':''?>><?=$h($tr('yes'))?></option></select></label><?php endforeach; ?>
<?php endif; ?>
</fieldset><?php endforeach; ?>
</section><?php endforeach; ?>
<input type="hidden" name="sections_complete" value="1">
</section>
<script type="module" src="/templates/admin/assets/site-builder.js?v=1"></script>
