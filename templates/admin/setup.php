<!doctype html><html lang="<?=cms_h(cms_ui_locale())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=cms_h($vm['product_name']??'SkyBridge CMS')?> · <?=cms_h(cms_t('j0534'))?></title>
<link rel="stylesheet" href="/templates/admin/assets/style.min.css"><link rel="stylesheet" href="/templates/admin/assets/panel.css"></head>
<body class="sps-panel"><main class="login-screen"><section class="login-card site-builder-setup"><h1><?=cms_h($vm['product_name']??'SkyBridge CMS')?></h1><h2><?=cms_h(cms_t('j0534'))?></h2>
<p><a href="/install/?https=1"><?=cms_h(cms_t('mt_tls'))?></a></p>
<?php if($vm['notice']!==''): ?><p role="alert"><?=cms_h($vm['notice'])?></p><?php endif; ?>
<?php if(!$vm['ready']): ?><p><?=cms_h(cms_t('mt_first_file'))?></p>
<label><code>data/config/installer.json</code><textarea readonly rows="5"><?=cms_h($vm['proof'])?></textarea></label>
<label><?=cms_h(cms_t('j0535'))?><input type="text" readonly autocomplete="off" value="<?=cms_h($vm['new_key'])?>"></label>
<p><a href="/install/"><?=cms_h(cms_t('mt_refresh'))?></a></p>
<?php elseif(!$vm['runtime_ready']): ?><?php if($vm['notice']===''): ?><p role="alert"><?=cms_h(cms_t('setup_runtime'))?></p><?php endif; ?>
<?php else: ?>
<?php if(!empty($vm['runtime_features'])): ?><details><summary><?=cms_h(cms_t('settings_runtime_check'))?></summary><ul><?php foreach($vm['runtime_features'] as $check): ?><li><?=cms_h($check['label'])?> · <?=cms_h($check['detail'])?></li><?php endforeach; ?></ul></details><?php endif; ?>
<nav class="panel-tabs" aria-label="<?=cms_h(cms_t('setup_mode'))?>">
<a href="/install/" <?=!$vm['thematic']?'aria-current="page"':''?>><?=cms_h(cms_t('setup_manual'))?> · <?=cms_h($vm['themes']['base-minimal']['label'])?></a>
<?php foreach($vm['recipes'] as $id=>$recipe): ?><a href="/install/?theme=<?=cms_h(rawurlencode($id))?>" <?=$vm['thematic']&&$id===$vm['theme']?'aria-current="page"':''?>><?=cms_h(cms_tt($id,'title',null,$recipe['product_name']))?></a><?php endforeach; ?>
</nav>
<?php if(!empty($vm['component_error'])): ?><p role="alert"><?=cms_h($vm['component_error'])?></p><?php endif; ?>
<form method="post" action="/install/<?=$vm['thematic']?'?theme='.cms_h(rawurlencode($vm['theme'])):''?>">
<input type="hidden" name="setup_mode" value="<?=$vm['thematic']?'theme':'manual'?>">
<label><?=cms_h(cms_t('admin_database'))?><select name="database_engine"><?php foreach($vm['databases'] as $engine=>$name): ?>
<option value="<?=cms_h($engine)?>" <?=$engine===$vm['engine']?'selected':''?>><?=cms_h($name)?></option><?php endforeach; ?></select></label>
<?php if(isset($vm['databases']['postgresql'])): ?><label><?=cms_h(cms_t('setup_pg_owner_password'))?><input type="password" name="pg_owner_password" autocomplete="off"></label><?php endif; ?>
<label><?=cms_h(cms_t('primary_origin'))?><input type="url" name="primary_origin" value="<?=cms_h($vm['origin'])?>" readonly></label>
<label><?=cms_h(cms_t('j0454'))?><input name="title" value="<?=cms_h($vm['title'])?>" required></label>
<label><?=cms_h(cms_t('setup_language'))?><select name="site_language"><?php foreach(cms_ui_languages() as $code=>$name): ?><option value="<?=cms_h($code)?>" <?=$code===$vm['language']?'selected':''?>><?=cms_h($name)?></option><?php endforeach; ?></select></label>
<label><?=cms_h(cms_t('j0447'))?><input type="email" name="email" value="<?=cms_h($vm['email'])?>" autocomplete="email" placeholder="admin@example.org" required></label>
<label><?=cms_h(cms_t('j0535'))?><input type="password" name="setup_token" autocomplete="off" required></label>
<label><?=cms_h(cms_t('j0386'))?><input type="password" name="password" autocomplete="new-password" minlength="12" required></label>
<label><?=cms_h(cms_t('j0537'))?><input type="password" name="confirm" autocomplete="new-password" minlength="12" required></label>
<?php if($vm['thematic']): ?>
<fieldset><legend><?=cms_h(cms_t('setup_components'))?></legend>
<p><?=cms_h(cms_t('theme'))?>: <?=cms_h($vm['themes'][$vm['theme']]['label'])?></p>
<h4><?=cms_h(cms_t('setup_blocks'))?></h4>
<?php foreach($vm['setup']['core_blocks'] as $id=>$pin): ?><div><?=cms_h(cms_core_service_block_label($id,cms_ui_locale()))?> · <code><?=cms_h($id)?></code> · API <?=$pin['api']?> · <?=cms_h($pin['version'])?></div><?php endforeach; ?>
<h4><?=cms_h(cms_t('modules'))?></h4>
<?php foreach($vm['setup']['modules'] as $id=>$pin): ?><div><?=cms_h(cms_mt($id,'title',$id))?> · <?=cms_h($pin['min_version'])?> · <?=cms_h(cms_t($pin['activate']?'enabled':'disabled'))?></div><?php endforeach; ?>
<h4><?=cms_h(cms_t('site_builder_sections'))?></h4>
<?php foreach($vm['builder']['rows'] as $r): if($r['active']): ?><div><?=cms_h($r['title'])?> · <?=cms_h($r['address'])?></div><?php endif; endforeach; ?>
<?php foreach($vm['setup']['module_pages'] as $r): ?><div><?=cms_h($r['titles'][$vm['language']]??$r['titles']['en'])?> · /<?=cms_h($r['slug'])?></div><?php endforeach; ?>
</fieldset>
<?php else: ?>
<input type="hidden" name="components_complete" value="1">
<fieldset><legend><?=cms_h(cms_t('setup_blocks'))?></legend>
<?php foreach($vm['available_blocks'] as $id=>$block): $available=in_array($id,cms_core_service_block_selection(),true)&&cms_core_service_block_code_state($id)==='ready'; ?>
<label><input type="checkbox" name="core_blocks[]" value="<?=cms_h($id)?>" <?=in_array($id,$vm['selected_blocks'],true)?'checked':''?> <?=$available?'':'disabled'?>> <?=cms_h(cms_core_service_block_label($id,cms_ui_locale()))?> · <code><?=cms_h($id)?></code> · <?=cms_h($block['version'])?></label>
<?php endforeach; ?></fieldset>
<fieldset><legend><?=cms_h(cms_t('modules'))?></legend>
<?php foreach($vm['available_modules'] as $id=>$p): $name=cms_mt($id,'title',$id);$row=$vm['placements'][$id]??[]; ?>
<div><label><input type="checkbox" name="modules[]" value="<?=cms_h($id)?>" <?=in_array($id,$vm['selected_modules'],true)?'checked':''?>> <?=cms_h($name)?> · <?=cms_h($p['version'])?></label>
<?php if(!empty($p['core_blocks'])): ?><small><?=cms_h(cms_t('setup_blocks'))?>: <?=cms_h(implode(', ',array_map(static fn($id)=>cms_core_service_block_label($id,cms_ui_locale()),array_keys($p['core_blocks']))))?></small><?php endif; ?>
<?php if(($p['block']??null)===true): $prefix='placements['.$id.']'; ?>
<details><summary><?=cms_h(cms_t('setup_placement'))?></summary>
<label><input type="checkbox" name="<?=cms_h($prefix.'[place]')?>" value="1" <?=($row['place']??null)==='1'?'checked':''?>> <?=cms_h(cms_t('setup_placement'))?></label>
<label><?=cms_h(cms_t('structure_address'))?><input name="<?=cms_h($prefix.'[slug]')?>" value="<?=cms_h(is_string($row['slug']??null)?$row['slug']:str_replace(['.','_'],'-',$id))?>"></label>
<label><?=cms_h(cms_t('title'))?><input name="<?=cms_h($prefix.'[title]')?>" value="<?=cms_h(is_string($row['title']??null)?$row['title']:$name)?>"></label>
<label><?=cms_h(cms_t('settings'))?> (JSON)<textarea name="<?=cms_h($prefix.'[config]')?>" rows="3"><?=cms_h(is_string($row['config']??null)?$row['config']:'{}')?></textarea></label>
</details>
<?php endif; ?></div>
<?php endforeach; ?></fieldset>
<?php require __DIR__.'/components/site-builder.php'; ?>
<?php endif; ?><button type="submit"><?=cms_h(cms_t('j0534'))?></button></form>
<?php endif; ?></section></main></body></html>
