<?php
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/templates/admin/components/icons.php';
$t=static fn($id)=>cms_h(cms_t($id));
$labels=['editorial'=>'ai_data_editorial','public-source'=>'ai_data_public','licensed-source'=>'ai_data_licensed',
    'private-own'=>'ai_data_private','explicit-message'=>'ai_data_explicit','diagnostic-summary'=>'ai_data_diagnostic'];
$known=['site-editor'=>['article-format'=>'ai_task_article_format','translate-label'=>'ai_task_translate_label','web-search'=>'ai_task_web_search','web-fetch'=>'ai_task_web_fetch'],
    'diagnostics'=>['health-analysis'=>'ai_task_health_analysis'],'telegram'=>['assistant'=>'ai_task_assistant'],
    'news-digest'=>['selection'=>'ai_task_selection','draft'=>'ai_task_draft'],
    'ai-chat'=>['private-chat'=>'ai_task_private_chat','mixed-chat'=>'ai_task_mixed_chat','guest-chat'=>'ai_task_guest_chat']];
$taskLabel=static function(string $id,string $task,?array $decl) use($known): string {
    if ($decl===null) return cms_t('ai_removed_task');
    if (isset($known[$id][$task])) return cms_t($known[$id][$task]);
    return cms_mt($id,'ai.task.'.$task,$decl['description']);
};
$moduleLabel=static fn($id)=>cms_mt($id,'title',$id);
$dataLabel=static fn($decl)=>isset($labels[$decl['data']??''])?cms_t($labels[$decl['data']]):'—';
$evidenceLabels=static fn($decl)=>implode(', ',array_keys(cms_ai_evidence_grant_catalogue($decl)));
?>
<section id="ai-permissions">
<p class="comment"><?=$t('ai_permissions_help')?></p>
<?php try {
    $saved=sps_ai_saved();$requests=cms_ai_requests();$grants=cms_ai_grants($saved);$connections=cms_ai_connections($saved);
    uasort($connections,static fn($a,$b)=>cms_ai_model_compare($a['label'],$b['label'])?:cms_ai_model_compare($a['model'],$b['model']));
    $master=cms_ai_master_enabled($saved);
    $primary=sps_ai_profile_state($saved)['active'];$primaryConn=$connections[$primary]??null;
?>
<div class="sps-ai-permission-controls">
<form method="post" action="core.php?view=ai_permissions" class="sps-ai-master">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="execution_epoch" value="<?=cms_h(cms_ai_epoch($saved))?>">
<span class="sps-ai-state" data-enabled="<?=$master?'yes':'no'?>"><?=$t($master?'ai_calls_enabled':'ai_calls_disabled')?></span>
<input type="hidden" name="master_enabled" value="<?=$master?'0':'1'?>">
<button name="action" value="master-save"<?=cms_admin_icon_control('power',cms_t($master?'ai_stop_all':'ai_enable_grants'))?> <?=$secureInput?'':'disabled'?>><?=cms_admin_icon('power')?></button>
</form>
<?php if($requests&&is_array($primaryConn)&&!empty($primaryConn['ready'])&&!empty($primaryConn['verified'])): ?>
<details class="sps-ai-bulk"><summary><?=$t('ai_bulk_assign')?> · <?=cms_h($primaryConn['label'].' · '.$primaryConn['model'])?></summary>
<form method="post" action="core.php?view=ai_permissions" class="settings-fields">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="primary_revision" value="<?=cms_h(cms_ai_primary_revision($requests,$connections,$primary,cms_ai_epoch($saved)))?>">
<p><?=$t('ai_bulk_help')?></p>
<ul><?php foreach($requests as $id=>$tasks) foreach($tasks as $task=>$decl): ?>
<li><?=cms_h($moduleLabel($id).' — '.$taskLabel($id,$task,$decl).' · '.$dataLabel($decl).' · '.cms_ai_capability_catalog()[cms_ai_task_capability($task,$decl)])?><?php if (!empty($decl['operations'])): ?> · <?=cms_h(implode(', ',array_keys($decl['operations'])))?><?php endif; ?><?php if(isset($decl['operations']['evidence.read'])): ?> · <?=cms_h($evidenceLabels($decl))?><?php endif; ?><?=cms_ai_task_supported($primaryConn,$task,$decl)?'':' · '.$t('ai_unsupported')?></li>
<?php endforeach; ?></ul>
<label><input type="checkbox" name="confirm_primary" value="1" required> <?=$t('ai_bulk_confirm')?></label>
<button name="action" value="primary-save"<?=$secureInput?'':' disabled'?>><?=$t('ai_bulk_assign')?></button>
</form></details>
<?php elseif($requests): ?><p><?=$t('ai_bulk_unavailable')?> <a href="core.php?view=ai_connections"><?=$t('ai_connections')?></a></p><?php endif; ?>
</div>
<?php
    foreach($grants as $id=>$tasks) foreach($tasks as $task=>$grant) $requests[$id][$task]??=null;
?>
<div class="sps-ai-permission-table">
<table class="tables">
<thead><tr><th scope="col"><?=$t('modules')?></th><th scope="col"><?=$t('ai_task')?></th><th scope="col"><?=$t('status')?></th><th scope="col"><?=$t('ai_connection_choice')?></th></tr></thead>
<?php foreach($requests as $id=>$tasks): $active=cms_ai_module_active($id);$first=true; ?>
<tbody>
<?php foreach($tasks as $task=>$decl):
    $grant=$grants[$id][$task]??null;
    $binding=cms_ai_binding($id,$task,$decl,$grant,$connections,$active);
    $state=$binding!==null?($master?'ai_granted':'ai_master_paused'):($grant===null?'ai_denied':'ai_paused');
?>
<tr>
<?php if($first): ?><th scope="rowgroup" rowspan="<?=count($tasks)?>"><?=cms_h($moduleLabel($id))?><small class="ai-task-note"><?=cms_h($id)?></small></th><?php $first=false; endif; ?>
<td><strong><?=cms_h($taskLabel($id,$task,$decl))?></strong><small class="ai-task-note"><?=cms_h($dataLabel($decl))?><?php if($decl!==null): ?> · <?=cms_h(cms_ai_capability_catalog()[cms_ai_task_capability($task,$decl)])?><?php endif; ?></small><?php if (!empty($decl['operations'])): ?><small class="ai-task-note"><?=cms_h(implode(', ',array_map(static fn($name,$version)=>$name.' v'.$version,array_keys($decl['operations']),array_values($decl['operations']))))?></small><?php endif; ?><?php if(isset($decl['operations']['evidence.read'])): ?><small class="ai-task-note"><?=cms_h($evidenceLabels($decl))?></small><?php endif; ?></td>
<td><?=$t($state)?></td>
<td><form method="post" action="core.php?view=ai_permissions">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="module_id" value="<?=cms_h($id)?>">
<input type="hidden" name="ai_task" value="<?=cms_h($task)?>">
<input type="hidden" name="permission_revision" value="<?=cms_h(cms_ai_permission_revision($grant))?>">
<input type="hidden" name="choice_revision" value="<?=cms_h(cms_ai_choice_revision($decl,$connections))?>">
<select name="ai_profile" aria-label="<?=cms_h(cms_t('ai_connection_choice').' — '.$taskLabel($id,$task,$decl))?>" <?=$secureInput?'':'disabled'?>>
<option value="deny"><?=$t('ai_revoke')?></option>
<?php if($decl!==null) foreach($connections as $key=>$c): if(empty($c['ready'])||!cms_ai_task_supported($c,$task,$decl)) continue; ?>
<option value="<?=cms_h($key)?>"<?=$binding!==null&&($grant['profile']??null)===$key?' selected':''?>><?=cms_h(($c['label']??$key).' · '.$c['model'])?></option>
<?php endforeach; ?>
</select>
<button name="action" value="permission-save"<?=cms_admin_icon_control('save',cms_t('ai_save_permission').' — '.$taskLabel($id,$task,$decl))?> <?=$secureInput?'':'disabled'?>><?=cms_admin_icon('save')?></button>
</form></td></tr>
<?php endforeach; ?>
</tbody>
<?php endforeach; ?>
</table></div>
<?php } catch(Throwable $e) { ?><p role="alert"><?=$t('ai_permissions_unavailable')?></p><?php } ?>
<p class="comment"><?=$t('ai_private_notice')?></p>
</section>
