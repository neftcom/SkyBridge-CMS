<?php
if (!defined('DR')||($status??'')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/core/public-addresses.php';
require_once DR.'/system/storage-atomic.php';
require_once __DIR__.'/client.php';
require_once DR.'/system/core/operation-events.php';

$directory=sps_module_data('indexnow');
if (!is_dir($directory)&&!mkdir($directory,0700,true)&&!is_dir($directory))
    throw new RuntimeException(cms_mt('indexnow','directory_unavailable'));
$storage=new EngineStorage('module.indexnow');
$readHistory=static function() use($storage): array {
    $rows=json_decode($storage->get('listHistory')?:'[]',true,512,JSON_THROW_ON_ERROR);
    if (!is_array($rows)||!array_is_list($rows)) throw new RuntimeException(cms_mt('indexnow','history_damaged'));
    return $rows;
};
$keyValid=static fn($value)=>is_string($value)&&preg_match('/^[a-zA-Z0-9-]{8,128}$/D',$value)===1;
$notice='';$historyView=$act==='history';
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    sps_admin_post();
    $guard=sps_storage_lock($directory.'/write.lock',true);
    try {
        $return=($_POST['return_view']??'')==='history'?'history':'index';
        switch($act) {
            case 'review_events':
                $expected=filter_var($_POST['acknowledged']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
                $through=filter_var($_POST['generation']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                if ($expected===false||$through===false) throw new InvalidArgumentException(cms_t('request_rejected'));
                require_once DR.'/system/content-backup.php';
                $backup=sps_backup_lock(false);
                try {cms_module_event_ack(cms_db(),'indexnow','public.catalog.changed',$expected,$through);}
                finally {fclose($backup);}
                break;
            case 'clear':
                $storage->set('listHistory','[]');$notice=cms_mt('indexnow','history_cleared');break;
            case 'add':
                $url=$_POST['indexNowUrl']??'';
                if ($url==='') $url=$_POST['known_url']??'';
                if (!is_string($url)||!filter_var($url,FILTER_VALIDATE_URL)||
                    !str_starts_with($url,cms_current_origin().'/'))
                    throw new InvalidArgumentException(cms_mt('indexnow','site_url'));
                sps_runtime_require_feature('transport');
                $key=$storage->get('key');
                if (!$keyValid($key)) {
                    $key=bin2hex(random_bytes(16));
                    if (!$storage->set('key',$key)) throw new RuntimeException(cms_mt('indexnow','key_failed'));
                }
                $history=$readHistory();
                $accepted=sps_indexnow_submit($url,$key);
                $history[]=['url'=>$url,'status'=>$accepted?'ok':'error','time'=>time()];
                if (!$storage->set('listHistory',json_encode($history,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)))
                    throw new RuntimeException(cms_mt('indexnow','history_failed'));
                $notice=$accepted?cms_mt('indexnow','accepted_notice'):cms_mt('indexnow','rejected_notice');
                break;
            default: throw new DomainException(cms_t('request_rejected'));
        }
        $_SESSION['indexnow_notice']=$notice;
        header('Location: '.sps_admin_module_url('indexnow',$return),true,303);exit;
    } catch(Throwable $e) {
        http_response_code(409);
        $notice=$e instanceof InvalidArgumentException||$e instanceof DomainException?$e->getMessage():cms_mt('indexnow','request_failed');
    } finally {fclose($guard);}
}
$history=$readHistory();$key=$storage->get('key');
if ($notice==='') $notice=(string)($_SESSION['indexnow_notice']??'');
unset($_SESSION['indexnow_notice']);
$rootUrl=sps_admin_module_url('indexnow');
$historyUrl=sps_admin_module_url('indexnow','history');
$h='cms_h';
$events=null;$eventUnavailable=false;
if (!$historyView) {
    try {$events=cms_db_exists()?cms_module_event_inbox(cms_db(),'indexnow')['public.catalog.changed']:null;}
    catch(Throwable $e) {$eventUnavailable=true;error_log('CMS: IndexNow event inbox unavailable: '.get_class($e));}
}
?>
<section class="content">
<?php if($notice!==''): ?><p role="status"><?=$h($notice)?></p><?php endif; ?>
<?php if(!$historyView): ?>
<h2><?=cms_h(cms_mt('indexnow','page_indexing'))?></h2>
<?php if($eventUnavailable): ?><p role="status"><?=cms_h(cms_mt('indexnow','request_failed'))?></p>
<?php elseif(($events['pending']??0)>0): ?>
<p role="status"><?=cms_h(sprintf(cms_mt('indexnow','pending_catalog_events'),$events['pending']))?></p>
<?=sps_admin_button($rootUrl,['act'=>'review_events','acknowledged'=>$events['acknowledged'],'generation'=>$events['generation']],cms_mt('indexnow','review_catalog_events'))?>
<?php endif; ?>
<p><?=cms_h(cms_mt('indexnow','url_help'))?></p>
<form action="<?=$h($rootUrl)?>" method="post" class="settings-fields">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="add">
<div class="settings-grid"><label><?=cms_h(cms_mt('indexnow','page_select'))?><select name="known_url"><option value="">—</option>
<?php foreach(cms_public_address_rows() as $row): ?><option value="<?=$h($row['url'])?>"><?=$h($row['title'].' — '.$row['url'])?></option><?php endforeach; ?>
</select></label><label><?=cms_h(cms_mt('indexnow','full_url'))?><input type="url" name="indexNowUrl" placeholder="<?=$h(cms_current_origin().'/')?>"></label></div>
<button><?=cms_h(cms_t('send'))?></button></form>
<p><?=cms_h(sprintf(cms_mt('indexnow','key_summary'), $keyValid($key)?cms_mt('indexnow','key_created'):cms_mt('indexnow','key_first_request'),count($history)))?></p>
<?php if($keyValid($key)): ?><p><a rel="noopener" target="_blank" href="/<?=$h($key)?>.txt"><?=cms_h(cms_mt('indexnow','check_key'))?></a></p><?php endif; ?>
<p><a href="<?=$h($historyUrl)?>"><?=cms_h(cms_mt('indexnow','request_history'))?></a></p>
<?php else:
    $filter=$_GET['result']??'all';
    if (!in_array($filter,['all','ok','error'],true)) $filter='all';
    $filtered=array_values(array_filter(array_reverse($history),static fn($row)=>$filter==='all'||($row['status']??null)===$filter));
    $pages=max(1,(int)ceil(count($filtered)/50));
    $number=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    $number=min($pages,$number);
?>
<h2><?=cms_h(cms_mt('indexnow','request_history'))?></h2>
<form action="module.php" method="get" class="settings-fields"><input type="hidden" name="module" value="indexnow"><input type="hidden" name="act" value="history">
<label><?=cms_h(cms_mt('indexnow','request_result'))?><select name="result"><?php foreach(['all'=>cms_t('all'),'ok'=>cms_mt('indexnow','accepted_filter'),'error'=>cms_mt('indexnow','error_filter')] as $value=>$label): ?><option value="<?=$h($value)?>" <?=$filter===$value?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label><button><?=cms_h(cms_t('material_filter_apply'))?></button></form>
<p><?=cms_h(sprintf(cms_mt('indexnow','history_summary'),count($history),count($filtered)))?></p>
<?php if($filtered): ?><table class="tables"><thead><tr><th><?=cms_h(cms_t('page_field_address'))?></th><th><?=cms_h(cms_mt('indexnow','request_time'))?></th><th><?=cms_h(cms_mt('indexnow','response'))?></th><th><?=cms_h(cms_mt('indexnow','retry_request'))?></th></tr></thead><tbody>
<?php foreach(array_slice($filtered,($number-1)*50,50) as $row): ?>
<tr><td style="overflow-wrap:anywhere"><?=$h($row['url'])?></td><td><?=$h(date('d.m.Y H:i',(int)$row['time']))?></td><td><?=cms_h($row['status']==='ok'?cms_mt('indexnow','accepted'):cms_mt('indexnow','error'))?></td>
<td><?=sps_admin_button($rootUrl,['act'=>'add','indexNowUrl'=>$row['url'],'return_view'=>'history'],cms_mt('indexnow','retry_request'))?></td></tr>
<?php endforeach; ?></tbody></table>
<nav aria-label="<?=cms_h(cms_mt('indexnow','history_pages'))?>"><?php foreach([$number-1=>cms_t('previous'),$number+1=>cms_t('next')] as $p=>$label): if($p>=1&&$p<=$pages): ?><a href="<?=$h($historyUrl.'&result='.$filter.'&page='.$p)?>"><?=$h($label)?></a> <?php endif; endforeach; ?><?=$number?> / <?=$pages?></nav>
<?php else: ?><p><?=cms_h(cms_mt('indexnow','empty_requests'))?></p><?php endif; ?>
<?php endif; ?>
<?php if($history) echo sps_admin_button($rootUrl,['act'=>'clear','return_view'=>$historyView?'history':'index'],cms_mt('indexnow','clear_history'),true); ?>
</section>
