<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
$base='module.php?module=news-digest';
?>
<div class="content digest-settings">
<?php if($message): ?><p role="alert"><?=$h($message)?></p><?php endif; ?>
<?php if($settingsTab==='cfg'): ?>
<h2><?=cms_h(cms_mt('news-digest','selection_settings'))?></h2>
<p><?=cms_h(cms_mt('news-digest','workflow_help'))?></p>
<form method="post" action="<?=$h($base.'&act=cfg')?>" class="settings-fields"><?=$csrf?><input type="hidden" name="act" value="addcfg">
<h3 id="digest-sorting"><?=cms_h(cms_mt('news-digest','topic_sort'))?></h3>
<p><label><?=cms_h(cms_mt('news-digest','queue_order'))?> <select name="sort_order">
<?php foreach (sps_digest_sort_options() as $value=>$label): ?>
<option value="<?=$h($value)?>" <?=$s['sort_order']===$value?'selected':''?>><?=$h($label)?></option>
<?php endforeach; ?></select></label></p>
<p><?=cms_h(cms_mt('news-digest','topic_help'))?></p>
<table><thead><tr><th><?=cms_h(cms_mt('news-digest','catalog_address'))?></th><th><?=cms_h(cms_mt('news-digest','topic'))?></th><th><?=cms_h(cms_mt('news-digest','criteria'))?></th><th></th></tr></thead><tbody>
<?php $topics=$s['topics'];$topics['']=['name'=>'','criteria'=>''];$n=0;foreach($topics as $id=>$t): ?>
<tr><td><input name="topics[<?=$n?>][id]" value="<?=$h($id)?>" <?=($id!==''?'readonly':'placeholder="novaya-tema"')?>></td>
<td><input name="topics[<?=$n?>][name]" value="<?=$h($t['name'])?>"></td>
<td><textarea name="topics[<?=$n?>][criteria]"><?=$h($t['criteria'])?></textarea></td>
<td><?php if($id!==''): ?><label><input type="checkbox" name="topics[<?=$n?>][remove]"> <?=cms_h(cms_mt('news-digest','remove_topic'))?></label><?php endif; ?></td></tr>
<?php ++$n;endforeach; ?></tbody></table><button name="action" value="settings"><?=cms_h(cms_t('save'))?></button></form>

<?php elseif($settingsTab==='sources'): ?>
<h2><?=cms_h(cms_mt('news-digest','news_sources'))?></h2>
<p><?=cms_h(cms_mt('news-digest','source_off_help'))?></p>
<p><?=cms_h(cms_mt('news-digest','scan_schedule_help'))?> <code>php system/cli/scheduler.php system-list</code></p>
<?php if(is_array($s['scan_cycle'])): ?><p><?=cms_h(cms_mt('news-digest','scan_progress'))?> <?=$h($s['scan_cycle']['cursor'])?> / <?=$h(count($s['sources']))?><?php if($s['scan_cycle']['pending']!==null): ?> · <?=$h($s['scan_cycle']['pending']['source'])?><?php endif; ?></p><?php endif; ?>
<table class="digest-source-table"><thead><tr><th><?=cms_h(cms_mt('news-digest','source'))?></th><th><?=cms_h(cms_mt('news-digest','source_type'))?></th><th><?=cms_h(cms_mt('news-digest','on_off'))?></th><th><?=cms_h(cms_mt('news-digest','scan_last'))?></th></tr></thead><tbody>
<?php
$sourceRows=[];
foreach($s['sources'] as $url) $sourceRows[]=[$url,$s['source_types'][$url] ?? 'auto'];
foreach(['telegram_channels'=>'telegram','telegram_groups'=>'telegram-group','telegram_editors'=>'telegram-editor'] as $key=>$type)
    foreach($s[$key] as $value) $sourceRows[]=[$value,$type];
foreach($sourceRows as [$url,$type]):
    $on=!sps_digest_source_disabled($s,$url);
?>
<tr><td><?=$h($url)?><?php if($on && in_array($url,$s['sources'],true) && !sps_digest_source_active($s,$url,$type)): ?><small> · <?=cms_h(cms_mt('news-digest','section_off'))?></small><?php endif; ?></td><td><?=$h($type)?></td><td><?=sps_admin_button($base.'&act=sources',['act'=>'save_sources','action'=>'source-toggle','source'=>$url,'enable'=>$on?'0':'1'],$on?cms_mt('news-digest','toggle_off'):cms_mt('news-digest','toggle_on'),false,sps_admin_visibility_icon($on))?></td><td><?php $ob=sps_digest_scan_observation($s,$url);if($ob!==null): ?>
<?=cms_h(cms_mt('news-digest','scan_state_'.$ob['state']))?> · <?=$h(gmdate('Y-m-d H:i',$ob['checked_at']))?> UTC
<?php if(!$ob['current']): ?><small><?=cms_h(cms_mt('news-digest','scan_stale'))?></small><?php endif; ?>
<?php if($ob['found']!==null): ?><small><?=cms_h(cms_mt('news-digest','found'))?> <?=$h($ob['found'])?> · <?=cms_h(cms_mt('news-digest','new_count'))?> <?=$h($ob['added'])?></small><?php endif; ?>
<?php else: ?>—<?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<h3><?=cms_h(cms_mt('news-digest','add_source'))?></h3>
<form method="post" action="<?=$h($base.'&act=sources')?>" class="settings-fields"><?=$csrf?><input type="hidden" name="act" value="save_sources">
<div class="settings-grid"><label><?=cms_h(cms_mt('news-digest','source_type'))?><select name="type">
<?php foreach(['auto'=>cms_mt('news-digest','auto_feed'),'rss'=>'RSS','json'=>'JSON','page'=>cms_mt('news-digest','html_list'),'event'=>cms_mt('news-digest','events'),'telegram'=>cms_mt('news-digest','tg_channel'),'telegram-group'=>cms_mt('news-digest','tg_group'),'telegram-editor'=>cms_mt('news-digest','tg_editor')] as $k=>$label): ?><option value="<?=$h($k)?>"><?=$h($label)?></option><?php endforeach; ?>
</select></label><label><?=cms_h(cms_mt('news-digest','source_address'))?><input name="address" required></label></div>
<button name="action" value="source-add"><?=cms_h(cms_t('add'))?></button></form>
<details><summary><?=cms_h(cms_mt('news-digest','advanced_sources'))?></summary><p><?=cms_h(cms_mt('news-digest','advanced_help'))?></p>
<form method="post" action="<?=$h($base.'&act=sources')?>"><?=$csrf?><input type="hidden" name="act" value="save_sources"><label><?=cms_h(cms_t('list'))?><textarea name="sources" rows="8"><?=$h(implode("\n",sps_digest_source_lines($s)))?></textarea></label><button name="action" value="sources-edit"><?=cms_h(cms_mt('news-digest','save_list'))?></button></form></details>
<details class="settings-advanced" id="digest-source-check"><summary><?=cms_h(cms_mt('news-digest','probe_heading'))?></summary>
<p><?=cms_h(cms_mt('news-digest','probe_help'))?></p>
<input type="hidden" data-probe-csrf value="<?=$h($_SESSION['csrf'])?>">
<div class="page-editor-toolbar"><button type="button" data-probe-all><?=cms_h(cms_mt('news-digest','probe_all'))?></button><button type="button" data-probe-stop hidden><?=cms_h(cms_mt('news-digest','stop'))?></button></div>
<div role="status" data-probe-summary></div>
<?php foreach ($s['sources'] as $source): if (!sps_digest_source_active($s,$source,$s['source_types'][$source] ?? 'auto')) continue; ?><div class="digest-probe-row" data-probe-source="<?=$h($source)?>">
<div><span><?=$h($source)?></span><small data-probe-status><?=cms_h(cms_mt('news-digest','not_checked'))?></small></div>
<button type="button" data-probe-one><?=cms_h(cms_t('settings_check_needed'))?></button><details data-probe-details hidden><summary><?=cms_h(cms_t('details'))?></summary><div data-probe-log></div></details>
</div><?php endforeach; ?>
</details><script type="module" src="/modules/news-digest/source-check.js?v=2"></script>

<?php elseif($settingsTab==='filters'): $policy=sps_digest_policy($s); ?>
<h2><?=cms_h(cms_mt('news-digest','keyword_heading'))?></h2>
<form method="post" action="<?=$h($base.'&act=filters')?>" class="settings-fields"><?=$csrf?><input type="hidden" name="act" value="save_filters">
<fieldset><legend><?=cms_h(cms_mt('news-digest','search_sections'))?></legend><div class="digest-section-grid">
<?php foreach(sps_digest_sections_labels() as $key=>$label): ?><label><input type="checkbox" name="sections[]" value="<?=$h($key)?>" <?=!empty($policy['sections'][$key])?'checked':''?>> <?=$h($label)?></label><?php endforeach; ?>
</div></fieldset><p><?=cms_h(cms_mt('news-digest','standards_help'))?></p>
<div class="settings-grid"><label><?=cms_h(cms_mt('news-digest','include_words'))?><textarea name="include_words" rows="12"><?=$h(implode("\n",$policy['include']))?></textarea></label>
<label><?=cms_h(cms_mt('news-digest','exclude_words'))?><textarea name="exclude_words" rows="12"><?=$h(implode("\n",$policy['exclude']))?></textarea></label></div>
<p><?=cms_h(cms_mt('news-digest','keyword_help'))?></p>
<label><?=cms_h(cms_mt('news-digest','match'))?> <select name="keyword_mode"><option value="any" <?=$policy['mode']==='any'?'selected':''?>><?=cms_h(cms_mt('news-digest','any_phrase'))?></option><option value="all" <?=$policy['mode']==='all'?'selected':''?>><?=cms_h(cms_mt('news-digest','all_phrases'))?></option></select></label>
<button name="action" value="filters"><?=cms_h(cms_mt('news-digest','save_filters'))?></button></form>
<?php elseif($settingsTab==='prompts'): ?>
<?php require_once DR.'/system/ai/prompt-panel.php';sps_ai_prompt_panel(['digest','digest-draft'],$base.'&act=prompts',['act'=>'save_prompts'],false); ?>
<p><a href="core.php?view=ai_connections&amp;view=prompts"><?=cms_h(cms_t('j0437'))?> · <?=cms_h(cms_t('j0416'))?></a></p>
<?php elseif($settingsTab==='bot'): ?>
<h3><?=cms_h(cms_mt('news-digest','bot_heading'))?></h3>
<?php try { $botCfg=sps_bot_digest_config(); ?>
<?php if($botResult!==null): ?><p role="status"><?=$h(!empty($botResult['local_only'])?cms_mt('news-digest','bot_local_off'):($botResult['other_webhook']?cms_mt('news-digest','bot_other_webhook'):($botResult['connected']?cms_mt('news-digest','bot_verified'):cms_mt('news-digest','bot_off'))))?> <?=$h($botResult['bot'])?> · <?=cms_h(cms_mt('news-digest','bot_pending'))?> <?=$h($botResult['pending'])?></p><?php endif; ?>
<p><?=cms_h(cms_mt('news-digest','bot_help'))?> <?=cms_h($botCfg['token']!==''?cms_mt('news-digest','token_set'):cms_mt('news-digest','token_unset'))?></p>
<form method="post" action="module.php?module=news-digest&amp;act=bot" class="settings-fields"><?=$csrf?><input type="hidden" name="act" value="save_bot">
<div class="settings-grid"><label><?=cms_h(cms_mt('news-digest','bot_token'))?><input type="password" name="bot_token" autocomplete="new-password" maxlength="512" placeholder="<?=cms_h($botCfg['token']!==''?cms_mt('news-digest','replace_token'):cms_mt('news-digest','botfather_token'))?>"></label>
<label><?=cms_h(cms_mt('news-digest','bot_origin'))?><input type="url" name="bot_origin" value="<?=$h($botCfg['origin'])?>" required></label></div>
<div class="page-editor-toolbar"><button name="action" value="bot-connect"><?=cms_h(cms_mt('news-digest','bot_connect'))?></button> <button name="action" value="bot-status" formnovalidate><?=cms_h(cms_t('settings_check_needed'))?></button> <button name="action" value="bot-disconnect" formnovalidate><?=cms_h(cms_t('structure_disable'))?></button> <button name="action" value="bot-remove" formnovalidate><?=cms_h(cms_mt('news-digest','remove_token'))?></button> <button name="action" value="bot-disable-local" formnovalidate><?=cms_h(cms_mt('news-digest','bot_local_disable'))?></button></div></form>
<?php } catch(Throwable $error) {echo '<p role="alert">'.cms_h(cms_mt('news-digest','bot_unavailable')).'</p>';} ?>

<h3><?=cms_h(cms_mt('news-digest','telegram_permissions'))?></h3><p><?=cms_h(cms_mt('news-digest','permission_help'))?></p>
<form method="post" action="<?=$h($base.'&act=bot')?>" class="settings-fields"><?=$csrf?><input type="hidden" name="act" value="save_bot">
<p><label><?=cms_h(cms_mt('news-digest','allowed_sources'))?><br><textarea name="telegram_ai_permissions" rows="4" cols="68" placeholder="<?=cms_h(str_replace('│','|',cms_mt('news-digest','permission_fields')))?>"><?=$h(sps_digest_telegram_permissions_text($s))?></textarea></label></p>
<p><?=cms_h(cms_mt('news-digest','permission_format_help'))?></p>
<label><input type="checkbox" name="telegram_ai_confirmed" value="1"> <?=cms_h(cms_mt('news-digest','permission_confirm'))?></label>
<button name="action" value="permissions"><?=cms_h(cms_mt('news-digest','save_permissions'))?></button></form>
<?php endif; ?><p><a href="<?=$h(sps_admin_digest_url('ready'))?>"><?=cms_h(cms_mt('news-digest','ready_items'))?></a></p></div>
