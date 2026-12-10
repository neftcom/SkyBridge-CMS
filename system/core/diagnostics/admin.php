<?php
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
require_once __DIR__.'/monitor.php';
require_once __DIR__.'/admin-view.php';
$tr=static fn(string $key)=>cms_mt('diagnostics',$key);
$h='cms_h';$notice='';$error=false;$secure=sps_admin_transport_allowed(HTTPS,$_SERVER);
try {
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
        sps_admin_post();
        if (!$secure) throw new DomainException(cms_t('https_required'));
        if (($_POST['action']??null)==='save') cms_diag_save_scope($_POST,'monitor');
        elseif (in_array($_POST['action']??null,['run','run-full'],true)) cms_diag_run(true,$_POST['action']==='run-full');
        elseif (($_POST['action']??null)==='run-media') cms_diag_run(true,false,false,true);
        else throw new InvalidArgumentException('Unknown diagnostic action.');
        header('Location: '.cms_diag_admin_url(['saved'=>1]),true,303);exit;
    }
    if (isset($_GET['saved'])) $notice=cms_t('saved');
} catch(Throwable $e) {
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') http_response_code($e instanceof InvalidArgumentException?422:($e instanceof DomainException?409:503));
    $error=true;$notice=$tr('monitor_failed');
}
$cfg=null;$ids=[];$report=null;$page=1;$pages=1;
try {
    $cfg=cms_diag_settings();$ids=cms_diag_history_ids('monitor');
    $pages=max(1,(int)ceil(count($ids)/20));
    $page=min($pages,max(1,filter_var($_GET['p']??1,FILTER_VALIDATE_INT)?:1));
    $id=$_GET['snapshot']??($ids[0]??null);
    if ($id!==null) {if(!is_string($id)||!in_array($id,$ids,true)) throw new InvalidArgumentException('Invalid monitor snapshot.');$report=cms_diag_snapshot($id);}
} catch(Throwable $e) {$error=true;$notice=$tr('monitor_data_partial');}
$labels=cms_diag_admin_labels();$states=cms_diag_admin_states();
// Do not advertise a live index measurement before schema admission.
if(isset($report['facts']['db_title_index'])) $labels['db_title_index']=$tr('db_title_index');
if(isset($report['facts']['media_audit'])) $labels['media_audit']=$tr('media_audit');
$valueText='cms_diag_admin_value_text';

?>
<section class="content">
<?php if($notice!==''): ?><p role="<?=$error?'alert':'status'?>"><?=$h($notice)?></p><?php endif; ?>
<p><?=$h($tr('monitor_help'))?></p>
<?php if($cfg!==null): ?>
<details<?=!$cfg['enabled']?' open':''?>><summary><?=$h($tr('monitor_settings'))?></summary>
<form method="post" class="settings-fields" action="<?=$h(cms_diag_admin_url())?>">
<?=sps_admin_csrf_input()?><input type="hidden" name="revision" value="<?=$h($cfg['revision'])?>">
<label><input type="checkbox" name="enabled" value="1" <?=$cfg['enabled']?'checked':''?>> <?=$h($tr('monitor_enabled'))?></label>
<label><?=$h($tr('monitor_interval'))?> <input type="number" name="interval" min="1" required value="<?=$h($cfg['interval'])?>"></label>
<label><input type="checkbox" name="ai" value="1" <?=$cfg['ai']?'checked':''?>> <?=$h($tr('monitor_ai'))?></label>
<label><input type="checkbox" name="nvd" value="1" <?=$cfg['nvd']?'checked':''?>> <?=$h($tr('monitor_nvd'))?></label>
<label><input type="checkbox" name="source" value="1" <?=$cfg['source']?'checked':''?>> <?=$h($tr('monitor_source'))?></label>
<label><input type="checkbox" name="backup" value="1" <?=$cfg['backup']?'checked':''?>> <?=$h($tr('monitor_backup'))?></label>
<p><?=$h($tr('monitor_inventory_help'))?></p>
<p><?=$h($tr('monitor_nvd_help'))?></p>
<p><?=$h($tr('monitor_ai_help'))?></p>
<button name="action" value="save"<?=$secure?'':' disabled'?>> <?=$h(cms_t('save'))?></button>
</form></details>
<form method="post" action="<?=$h(cms_diag_admin_url())?>"><?=sps_admin_csrf_input()?><button name="action" value="run"<?=$secure?'':' disabled'?>><?=cms_h(cms_t('settings_check'))?></button> <button name="action" value="run-full"<?=$secure?'':' disabled'?>><?=cms_h(cms_t('db_check_full'))?></button> <button name="action" value="run-media"<?=$secure?'':' disabled'?>><?=$h($tr('media_audit'))?></button></form>
<p><?=$h($tr('media_audit_help'))?> <a href="<?=$h(cms_ui_path('/vid/files.php?act=audit'))?>"><?=cms_h(cms_t('files'))?></a></p>
<?php endif; ?>
<p><?=cms_h(cms_mt('diagnostics','db_emergency_help'))?> <code>php system/cli/database-update.php emergency</code></p>
<p><?=$h(sprintf($tr('monitor_cron_help'),'php system/cli/diagnostics.php'))?></p>
<?php if(Module::enabled('site-diagnostics')): ?><p><a href="<?=cms_h(sps_admin_module_url('site-diagnostics'))?>"><?=cms_h(cms_mt('site-diagnostics','title'))?></a></p><?php endif; ?>
<?php if($report!==null): ?>
<p><a href="<?=$h(cms_diag_admin_url(['diagnostic_export'=>$id]))?>"><?=cms_h(cms_mt('diagnostics','export_report'))?></a></p>
<?php $totals=cms_diag_status_counts(array_intersect_key($report['facts'],$labels)+array_fill_keys(array_keys($labels),['status'=>'unavailable'])); ?>
<div class="core-grid"><?php foreach($totals as $state=>$count): ?><p><strong><?=$h($count)?></strong> · <?=$h($states[$state])?></p><?php endforeach; ?></div>
<h3><?=$h($tr('monitor_snapshot'))?>: <?=$h(gmdate('Y-m-d H:i:s',$report['checked_at']))?> UTC · <?=$h($tr($report['scope']==='cli'?'scope_cli':'scope_web'))?></h3>
<div class="table-scroll"><table class="tables"><thead><tr><th><?=$h(cms_t('settings_check'))?></th><th><?=$h(cms_t('status'))?></th><th><?=$h($tr('monitor_measurement'))?></th></tr></thead><tbody>
<?php foreach($labels as $key=>$label): $row=$report['facts'][$key]??['status'=>'unavailable','value'=>null];$v=$row['value']??null; ?>
<tr><td><?=$h($label)?></td><td><?=$h($states[$row['status']]??$states['unavailable'])?></td><td><?=$h($valueText($key,$v))?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php $source=$report['facts']['source_integrity']['value']??null;
if (cms_diag_source_counts($source)!==null): ?>
<?php foreach(['changed','missing','unexpected','unreadable'] as $key): if (!$source[$key]) continue; ?>
<details><summary><?=$h($tr('source_'.$key))?> (<?=count($source[$key])?>)</summary><ul>
<?php foreach($source[$key] as $path): if (is_string($path)): ?><li><?=$h($path)?></li><?php endif; endforeach; ?>
</ul></details><?php endforeach; endif; ?>
<?php $advisories=cms_diag_nvd_public($report['facts']['advisory_feed']['value']??null);
if ($advisories): ?>
<h3><?=$h($tr('advisory_heading'))?></h3>
<?php foreach($advisories as $component=>$item): ?>
<p><strong><?=$h($component)?> <?=$h($item['version']??'—')?></strong>:
<?=$h($item['total']===null?$tr('advisory_failed'):sprintf($tr('advisory_matches'),$item['total']))?><?=$item['state']==='partial'?' '.$h($tr('advisory_partial')):''?>.</p>
<?php foreach($item['ids'] as $cve): ?>
<a href="https://nvd.nist.gov/vuln/detail/<?=$h($cve)?>" target="_blank" rel="noopener noreferrer"><?=$h($cve)?></a>
<?php endforeach; ?>
<?php endforeach; ?>
<p><?=$h($tr('advisory_source'))?></p>
<?php endif; ?>
<?php $actions=cms_diag_db_actions($report['facts']);if($actions): ?>
<h3><?=$h(cms_mt('diagnostics','repair_plan'))?></h3>
<p><?=$h(cms_mt('diagnostics','repair_plan_help'))?></p>
<ul><?php foreach($actions as $action): ?><li><?=$h(cms_mt('diagnostics','repair_'.str_replace('-','_',$action)))?></li><?php endforeach; ?></ul>
<p><a href="<?=$h(cms_ui_path('/vid/core.php?view=backups'))?>"><?=$h(cms_t('admin_database'))?></a></p>
<?php endif; ?>
<h3><?=$h($tr('monitor_ai_heading'))?></h3>
<?php $aiLabels=cms_diag_admin_ai_labels(); ?>
<p><?=$h($aiLabels[$report['ai_status']]??$states['unavailable'])?></p>
<?php if(is_string($report['ai_summary']??null)): ?><p style="white-space:pre-wrap"><?=$h($report['ai_summary'])?></p><?php endif; ?>
<?php if($report['ai_status']==='unchanged'): ?><p><?=$h($tr('monitor_ai_history'))?></p><?php endif; ?>
<?php endif; ?>
<h3><?=$h($tr('monitor_history'))?> (<?=count($ids)?>)</h3>
<?php foreach(array_slice($ids,($page-1)*20,20) as $item): ?>
<p><a href="<?=$h(cms_diag_admin_url(['p'=>$page,'snapshot'=>$item]))?>" <?=($id??null)===$item?'aria-current="page"':''?>><?=$h(substr($item,0,4).'-'.substr($item,4,2).'-'.substr($item,6,2).' '.substr($item,8,2).':'.substr($item,10,2).':'.substr($item,12,2).' UTC · '.substr($item,15))?></a></p>
<?php endforeach; ?>
<?php if($page>1): ?><a href="<?=$h(cms_diag_admin_url(['p'=>$page-1]))?>"><?=$h(cms_t('previous'))?></a><?php endif; ?>
<?php if($page<$pages): ?><a href="<?=$h(cms_diag_admin_url(['p'=>$page+1]))?>"><?=$h(cms_t('next'))?></a><?php endif; ?>
</section>
