<?php
// Owner-only transport. One module workspace, one common navigation shell,
// one data catalogue and one scheduler. Credentials are write-only here.
if (!defined('DR')||($status??'')!=='admin'||!Module::enabled('sitemap')) {http_response_code(403);return;}
require_once __DIR__.'/indexnow.php';
require_once DR.'/templates/admin/components/copy-address.php';
require_once DR.'/system/core/delivery-scheduler.php';
$h='cms_h';$t=static fn(string $key): string=>cms_mt('sitemap',$key,$key);
$names=['google'=>'Google Search Console','yandex'=>'Yandex Webmaster','bing'=>'Bing Webmaster Tools','indexnow'=>'IndexNow'];
$portals=['google'=>'https://search.google.com/search-console','yandex'=>'https://webmaster.yandex.com/','bing'=>'https://www.bing.com/webmasters/','indexnow'=>'https://www.indexnow.org/'];
$views=['index','submit','monitor','history','settings'];
$method=$_SERVER['REQUEST_METHOD']??'GET';
$view=$method==='POST'?($_POST['return_view']??'index'):($act??'index');
if (!is_string($view)||!in_array($view,$views,true)) $view='index';
$db=cms_db();$notice='';$error=false;$summary=null;$connections=[];$history=null;$notifications=null;$indexnowKey=null;$knownUrls=[];
$filter=$_GET['result']??'all';if (!in_array($filter,['all','notify','accepted','rejected'],true)) $filter='all';
$origins=cms_transaction($db,static fn(PDO $db)=>cms_active_site_hosts($db));
$origin=$method==='POST'?($_POST['origin']??null):($_GET['origin']??($_SESSION['sitemap_admin_origin']??cms_current_origin()));
if (!is_string($origin)||!isset($origins[$origin])) {
    if ($method==='POST'||array_key_exists('origin',$_GET)) {http_response_code(400);echo '<p role="alert">'.$h($t('origin_unavailable')).'</p>';return;}
    $origin=array_key_first($origins);
}
$_SESSION['sitemap_admin_origin']=$origin;
$base=sps_admin_module_url('sitemap',$view).'&origin='.rawurlencode($origin);
$actionUrl=static fn(string $name): string=>sps_admin_module_url('sitemap',$name).'&origin='.rawurlencode($origin);
$secure=sps_admin_transport_allowed(HTTPS,$_SERVER);
try {
    if ($method==='POST') {
        sps_admin_post();
        if (!$secure) throw new DomainException('HTTPS required.');
        require_once DR.'/system/content-backup.php';
        $gate=sps_backup_lock(false);
        try {
            if ($act==='save_connection') {
                $provider=$_POST['provider']??null;
                if (!is_string($provider)||!isset($names[$provider])) throw new InvalidArgumentException('Invalid provider.');
                $db=cms_module_db('sitemap');
                cms_transaction($db,static fn(PDO $db)=>mod_sitemap__save($db,$origin,$provider,$_POST));
                $notice=$t('saved_connection');
            } elseif ($act==='enqueue') {
                $providers=$_POST['providers']??null;$operation=$_POST['operation']??null;$key=$_POST['request_key']??null;
                if (!is_array($providers)||!is_string($operation)||!is_string($key)) throw new InvalidArgumentException('Invalid operation.');
                $db=cms_module_db('sitemap');
                $target=$_POST['target_url']??'';
                if ($operation==='notify'&&$target==='') $target=$_POST['known_url']??'';
                if (!is_string($target)) throw new InvalidArgumentException('Invalid target.');
                $n=cms_transaction($db,static fn(PDO $db)=>mod_sitemap__enqueue($db,$origin,$providers,$operation,$key,$target));
                $notice=sprintf($t('queued_notice'),$n);
            } elseif ($act==='cancel') {
                $id=$_POST['attempt_id']??null;
                if (!is_string($id)) throw new InvalidArgumentException('Invalid attempt.');
                $db=cms_module_db('sitemap');
                cms_transaction($db,static fn(PDO $db)=>mod_sitemap__cancel($db,$origin,$id));
                $notice=$t('state.cancelled');
            } elseif ($act==='clear_notifications') {
                if (($_POST['confirm']??null)!=='1') throw new InvalidArgumentException('Confirmation required.');
                $db=cms_module_db('sitemap');
                cms_transaction($db,static fn(PDO $db)=>mod_sitemap__clear_notifications($db,$origin));
                $notice=$t('history_cleared');
            } elseif ($act==='run') {
                // A manual poll uses exactly the same worker lock, reservation
                // and receipts as the hosting scheduler, not a second sender.
                $worked=cms_delivery_worker_next('sitemap');
                $notice=$t($worked==='sent'?'worker_progress':'worker_idle');
            } else throw new InvalidArgumentException('Unknown sitemap action.');
        } finally {fclose($gate);}
    }
    $read=static function(PDO $db)use($origin,$view,$filter): array {
        $summary=$view==='index'?mod_sitemap__map($db,$origin):null;
        $connections=str_starts_with($origin,'https://')?mod_sitemap__connections_view($db,$origin):[];
        $history=in_array($view,['history','monitor'],true)?mod_sitemap__history($db,$origin,filter_var($_GET['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1,30,$filter):null;
        $notifications=$connections&&in_array($view,['index','submit','monitor'],true)?mod_sitemap__indexnow_counts($db,$origin):null;
        $key=$view==='settings'?mod_sitemap__indexnow_key($db,$origin):null;
        $known=$view==='submit'&&!empty($connections['indexnow']['enabled'])?cms_with_public_host($db,$origin,static fn(PDO $db)=>iterator_to_array(cms_public_address_rows(),false)):[];
        return [$summary,$connections,$history,$notifications,$key,$known];
    };
    [$summary,$connections,$history,$notifications,$indexnowKey,$knownUrls]=cms_transaction($db,$read);
} catch(Throwable $e) {
    $error=true;$notice=$t('operation_unavailable');http_response_code($e instanceof InvalidArgumentException?422:409);
    error_log('CMS: sitemap administration unavailable: '.get_class($e));
}
$ready=array_filter($connections,static fn($r)=>!empty($r['enabled'])&&!empty($r['configured']));
$mapReady=array_intersect_key($ready,array_fill_keys(mod_sitemap__map_providers(),true));
$metric=static fn($v)=>$v===null?'—':(string)$v;
$stateText=static fn($r)=>is_array($r)?$t('state.'.$r['state']):$t('no_observation');
$fields=['discovered','warnings','errors','site_indexed','site_excluded','children','submitted_at','downloaded_at','pending','processing'];
?>
<section class="content">
<p><?=$h($t('description'))?></p>
<form method="get" action="module.php" class="settings-fields">
<input type="hidden" name="module" value="sitemap"><input type="hidden" name="act" value="<?=$h($view)?>">
<?php foreach(sps_admin_module_request_context('sitemap') as $key=>$value): ?><input type="hidden" name="<?=$h($key)?>" value="<?=$h($value)?>"><?php endforeach; ?>
<label><?=$h($t('origin'))?><select name="origin"><?php foreach($origins as $host=>$_): ?><option value="<?=$h($host)?>" <?=$host===$origin?'selected':''?>><?=$h($host)?></option><?php endforeach; ?></select></label>
<button><?=cms_h(cms_t('component_value_open'))?></button>
</form>
<?php if($notice!==''): ?><p role="<?=$error?'alert':'status'?>"><?=$h($notice)?></p><?php endif; ?>
<?php if($view==='index'): ?>
<?php cms_admin_copy_address($origin.'/sitemap.xml'); ?>
<?php if($summary!==null): ?>
<div class="core-grid">
<p><strong><?=$h($summary['total'])?></strong> · <?=$h($t('url_count'))?></p>
<p><strong><?=$h($summary['children'])?></strong> · <?=$h($t('child_count'))?></p>
<p><strong><?=$h($summary['parts'])?></strong> · <?=$h($t('part_count'))?></p>
<p><strong><?=$h($summary['bytes'])?></strong> · <?=$h($t('document_bytes'))?></p>
</div>
<p><?=$h($t('xml_result'))?>: <?=$h($summary['xml']==='ok'?cms_t('yes'):($summary['xml']==='error'?cms_t('no'):$t('check_unavailable')))?></p>
<p><?=$h($t('fingerprint'))?> <code><?=$h($summary['fingerprint'])?></code></p>
<?php endif; ?>
<p><?=$h($t('check_help'))?></p>
<p><a href="<?=$h($origin.'/robots.txt')?>">robots.txt</a> · <a href="core.php?view=public_addresses"><?=cms_h(cms_t('public_addresses'))?></a> · <a href="core.php?view=blocks"><?=cms_h(cms_t('blocks'))?></a></p>
<p><?=$h($t('robots_help'))?></p>
<?php endif; ?>
<?php if(in_array($view,['index','submit','monitor'],true)): ?>
<table><thead><tr><th><?=$h($t('provider'))?></th><th><?=$h($t('connection'))?></th><th><?=$h($t('technical.submit'))?></th><th><?=$h($t('technical.monitor'))?></th><th><?=$h($t('pending_jobs'))?></th></tr></thead><tbody>
<?php foreach($names as $provider=>$name):$c=$connections[$provider]??[]; ?>
<tr><td><a href="<?=$h($portals[$provider])?>" target="_blank" rel="noopener noreferrer"><?=$h($name)?></a></td><td><?=$h($t(empty($c['configured'])?'not_configured':(empty($c['enabled'])?'disabled':'configured')))?></td>
<td><?=$h($stateText($c['submit']??null))?></td><td><?=$h($stateText($c['monitor']??null))?></td><td><?=$h($c['pending']??0)?></td></tr>
<?php endforeach; ?></tbody></table>
<p><?=$h($t('indexing_help'))?></p>
<?php if(isset($connections['indexnow'])): ?>
<h3>IndexNow</h3>
<?php if($notifications!==null): ?>
<p><?=$h($t('indexnow_accepted'))?>: <?=$h($notifications['accepted'])?> · <?=$h($t('indexnow_rejected'))?>: <?=$h($notifications['rejected'])?> · <?=$h($t('indexnow_latest'))?>: <?=$h($notifications['latest_at']===null?'—':gmdate('c',$notifications['latest_at']))?></p>
<?php else: ?><p><?=$h($t('check_unavailable'))?></p><?php endif; ?>
<p><?=$h($t('indexnow_help'))?></p>
<p><a href="<?=$h($actionUrl('submit'))?>">IndexNow · <?=$h($t('technical.submit'))?></a> · <a href="<?=$h($actionUrl('history').'&result=notify')?>"><?=$h($t('technical.history'))?></a></p>
<?php endif; ?>
<?php endif; ?>
<?php if(in_array($view,['submit','monitor'],true)): ?>
<form method="post" class="settings-fields" action="<?=$h($actionUrl('enqueue'))?>">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="origin" value="<?=$h($origin)?>"><input type="hidden" name="return_view" value="<?=$h($view)?>">
<input type="hidden" name="operation" value="<?=$h($view)?>"><input type="hidden" name="request_key" value="<?=bin2hex(random_bytes(16))?>">
<fieldset><legend><?=$h($t('provider'))?></legend>
<?php foreach($names as $p=>$name): if($p==='indexnow')continue; ?><label class="core-inline"><input type="checkbox" name="providers[]" value="<?=$h($p)?>" <?=isset($ready[$p])?'checked':'disabled'?>> <?=$h($name)?></label><?php endforeach; ?>
</fieldset>
<button <?=(!$secure||!$mapReady)?'disabled':''?>><?=$h($t($view==='submit'?'submit_selected':'monitor_selected'))?></button>
</form>
<?php if(!$mapReady): ?><p><a href="<?=$h(sps_admin_module_url('sitemap','settings'))?>"><?=$h($t('technical.settings'))?></a></p><?php endif; ?>
<form method="post" action="<?=$h($actionUrl('run'))?>">
<?=sps_admin_csrf_input()?><input type="hidden" name="origin" value="<?=$h($origin)?>"><input type="hidden" name="return_view" value="<?=$h($view)?>">
<button <?=$secure?'':'disabled'?>><?=$h($t('worker_run'))?></button></form>
<p><?=$h($t('scheduler_help'))?></p>
<?php endif; ?>
<?php if($view==='submit'&&isset($connections['indexnow'])): ?>
<h3>IndexNow</h3>
<p><?=$h($t('notify_help'))?></p>
<form method="post" class="settings-fields" action="<?=$h($actionUrl('enqueue'))?>">
<?=sps_admin_csrf_input()?><input type="hidden" name="origin" value="<?=$h($origin)?>"><input type="hidden" name="return_view" value="submit">
<input type="hidden" name="operation" value="notify"><input type="hidden" name="providers[]" value="indexnow"><input type="hidden" name="request_key" value="<?=bin2hex(random_bytes(16))?>">
<label><?=cms_h(cms_t('public_addresses'))?><select name="known_url"><option value="">—</option><?php foreach($knownUrls as $row): ?><option value="<?=$h($row['url'])?>"><?=$h($row['title'].' — '.$row['url'])?></option><?php endforeach; ?></select></label>
<label><?=$h($t('notify_url'))?><input type="url" name="target_url" maxlength="2048" placeholder="<?=$h($origin.'/')?>"></label>
<button <?=(!$secure||!isset($ready['indexnow']))?'disabled':''?>><?=$h($t('technical.notify'))?></button></form>
<?php endif; ?>
<?php if($view==='monitor'): ?>
<form method="post" class="settings-fields" action="<?=$h($actionUrl('enqueue'))?>">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="origin" value="<?=$h($origin)?>"><input type="hidden" name="return_view" value="monitor">
<input type="hidden" name="operation" value="inspect"><input type="hidden" name="request_key" value="<?=bin2hex(random_bytes(16))?>">
<label><?=$h($t('inspection_url'))?><input type="url" name="target_url" maxlength="2048" placeholder="<?=$h($origin.'/')?>" required></label>
<fieldset><legend><?=$h($t('provider'))?></legend>
<?php foreach($names as $p=>$name): if($p==='indexnow')continue; ?><label class="core-inline"><input type="checkbox" name="providers[]" value="<?=$h($p)?>" <?=isset($ready[$p])?'checked':'disabled'?>> <?=$h($name)?></label><?php endforeach; ?>
</fieldset>
<button <?=(!$secure||!$mapReady)?'disabled':''?>><?=$h($t('technical.inspect'))?></button>
</form>
<p><?=$h($t('inspection_help'))?></p>
<?php foreach($connections as $provider=>$c):if(!$c['monitor'])continue; $r=$c['monitor']; ?>
<h3><?=$h($names[$provider])?></h3>
<p><?=$h($t('observed_at'))?>: <?=$h(isset($c['observed_at'])?gmdate('c',(int)$c['observed_at']):'—')?> · HTTP <?=$h($r['http']?:'—')?></p>
<table><tbody><?php foreach($fields as $field):$value=$r[$field]??null; ?>
<tr><th><?=$h($t('metric.'.$field))?></th><td><?=$h(is_bool($value)?cms_t($value?'yes':'no'):($field==='processing'&&$value!==null?$t('processing.'.$value):$metric($value)))?></td></tr>
<?php endforeach; ?></tbody></table>
<?php endforeach; ?>
<?php endif; ?>
<?php if(in_array($view,['history','monitor'],true)&&$history!==null): ?>
<h3><?=$h($t('technical.history'))?></h3>
<form method="get" action="module.php" class="settings-fields">
<input type="hidden" name="module" value="sitemap"><input type="hidden" name="act" value="<?=$h($view)?>"><input type="hidden" name="origin" value="<?=$h($origin)?>">
<label><?=$h($t('result'))?><select name="result"><?php foreach(['all'=>cms_t('all'),'notify'=>'IndexNow','accepted'=>$t('state.accepted'),'rejected'=>$t('state.rejected')] as $value=>$label): ?><option value="<?=$h($value)?>" <?=$filter===$value?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label><button><?=cms_h(cms_t('material_filter_apply'))?></button></form>
<table><thead><tr><th><?=$h($t('observed_at'))?></th><th><?=$h($t('provider'))?></th><th><?=$h($t('operation'))?></th><th><?=$h($t('result'))?></th><th>HTTP</th></tr></thead><tbody>
<?php foreach($history['items'] as $r): ?><tr>
<td><?=$h(gmdate('c',(int)$r['created_at']))?></td><td><?=$h($names[$r['provider']])?></td><td><?=$h($t('technical.'.$r['action']))?> · <?=$h($t('source.'.$r['source']))?></td>
<td><?=$h($r['result']?$stateText($r['result']):$t('state.'.$r['state']))?>
<?php if($r['target_url']!==''): ?><div class="core-break"><?=$h($r['target_url'])?></div>
<?php if($r['result']!==null&&$r['action']==='inspect'): $obs=$r['result']; ?>
<div><?=$h($t('metric.index_status'))?>: <?=$h($obs['index_status']===null?'—':$t('index_status.'.$obs['index_status']))?></div>
<div><?=$h($t('metric.crawl_at'))?>: <?=$h($obs['crawl_at']??'—')?> · HTTP <?=$h($obs['page_http']??'—')?></div>
<?php if($obs['reason']!==null): ?><div><?=$h($t('metric.reason'))?>: <code><?=$h($obs['reason'])?></code></div><?php endif; ?>
<?php endif; endif; ?>
<?php if($r['state']==='queued'&&$secure): ?><form method="post" action="<?=$h($actionUrl('cancel'))?>">
<?=sps_admin_csrf_input()?><input type="hidden" name="origin" value="<?=$h($origin)?>"><input type="hidden" name="return_view" value="<?=$h($view)?>">
<input type="hidden" name="attempt_id" value="<?=$h($r['attempt_id'])?>"><button><?=$h($t('cancel_attempt'))?></button></form><?php endif; ?>
<?php if($r['action']==='notify'&&$r['state']==='done'&&$secure&&isset($ready['indexnow'])): ?>
<form method="post" action="<?=$h($actionUrl('enqueue'))?>"><?=sps_admin_csrf_input()?>
<input type="hidden" name="origin" value="<?=$h($origin)?>"><input type="hidden" name="return_view" value="<?=$h($view)?>"><input type="hidden" name="operation" value="notify"><input type="hidden" name="providers[]" value="indexnow"><input type="hidden" name="request_key" value="<?=bin2hex(random_bytes(16))?>"><input type="hidden" name="target_url" value="<?=$h($r['target_url'])?>"><button><?=$h($t('retry_notification'))?></button></form><?php endif; ?>
</td><td><?=$h($r['result']['http']??'—')?></td>
</tr><?php endforeach; ?>
</tbody></table>
<p><?=$h($history['number'])?> / <?=$h($history['pages'])?> · <?=$h($history['total'])?></p>
<?php if($history['number']>1): ?><a href="<?=$h($base.'&result='.rawurlencode($filter).'&p='.($history['number']-1))?>"><?=$h($t('previous'))?></a><?php endif; ?>
<?php if($history['number']<$history['pages']): ?><a href="<?=$h($base.'&result='.rawurlencode($filter).'&p='.($history['number']+1))?>"><?=$h($t('next'))?></a><?php endif; ?>
<?php if($view==='history'&&$secure&&$filter!=='all'): ?>
<form method="post" action="<?=$h($actionUrl('clear_notifications'))?>"><?=sps_admin_csrf_input()?>
<input type="hidden" name="origin" value="<?=$h($origin)?>"><input type="hidden" name="return_view" value="history"><label class="core-inline"><input type="checkbox" name="confirm" value="1" required> <?=$h($t('clear_notifications'))?></label><button><?=cms_h(cms_t('save'))?></button></form><?php endif; ?>
<?php endif; ?>
<?php if($view==='settings'): ?>
<p><?=$h($t('credential_help'))?></p>
<?php if(!$connections): ?><p role="status"><?=$h($t('https_required'))?></p><?php endif; ?>
<?php foreach($connections as $provider=>$c): ?>
<fieldset><legend><?=$h($names[$provider])?></legend>
<p><a href="<?=$h($portals[$provider])?>" target="_blank" rel="noopener noreferrer"><?=$h($t('open_provider'))?></a> · <?=$h($t($c['configured']?'configured':'not_configured'))?></p>
<form method="post" class="settings-fields" action="<?=$h($actionUrl('save_connection'))?>">
<?=sps_admin_csrf_input()?><input type="hidden" name="origin" value="<?=$h($origin)?>"><input type="hidden" name="provider" value="<?=$h($provider)?>">
<input type="hidden" name="revision" value="<?=$h($c['revision'])?>"><input type="hidden" name="return_view" value="settings">
<label><?=$h($t('property'))?><input name="property" value="<?=$h($c['property'])?>" placeholder="<?=$h($origin.'/')?>" <?=$provider==='google'?'':'readonly'?> required></label>
<?php if($provider==='indexnow'): ?>
<p><?=$h($t('key_help'))?></p>
<?php if($indexnowKey!==null): ?><p><a target="_blank" rel="noopener noreferrer" href="<?=$h($origin.'/'.$indexnowKey.'.txt')?>"><?=$h($t('key_check'))?></a></p><?php endif; ?>
<?php else: foreach(mod_sitemap__secret_fields($provider) as $field): ?>
<label><?=$h($t('credential.'.$field))?><input type="password" name="<?=$h($field)?>" autocomplete="new-password" maxlength="8192" placeholder="<?=$h($t($c['configured']?'keep_credential':'enter_credential'))?>"></label>
<?php endforeach; endif; ?>
<label class="core-inline"><input type="checkbox" name="enabled" value="1" <?=$c['enabled']?'checked':''?>> <?=$h($t('enable_connection'))?></label>
<?php if($provider==='indexnow'): ?><input type="hidden" name="monitor_minutes" value="0"><?php else: ?>
<label><?=$h($t('monitor_minutes'))?><input type="number" min="0" step="1" name="monitor_minutes" value="<?=$h(intdiv((int)$c['monitor_seconds'],60))?>" required></label><?php endif; ?>
<label><?=$h($t($provider==='indexnow'?'notify_minutes':'submit_minutes'))?><input type="number" min="0" step="1" name="submit_minutes" value="<?=$h(intdiv((int)$c['submit_seconds'],60))?>" required></label>
<label class="core-inline"><input type="checkbox" name="remove" value="1"> <?=$h($t('remove_credential'))?></label>
<button <?=$secure?'':'disabled'?>><?=cms_h(cms_t('save'))?></button>
</form></fieldset>
<?php endforeach; ?>
<p><?=$h($t('scheduler_help'))?></p>
<?php endif; ?>
</section>
