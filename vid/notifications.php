<?php
require dirname(__DIR__).'/system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
if (!in_array($act,['index','clear'],true)) {http_response_code(404);exit;}
require_once DR.'/system/storage-atomic.php';
$path=sps_data_path('logs/notifications.dat');
if ($act==='clear') {
    sps_admin_post();
    $lock=sps_storage_lock($path.'.lock',true);
    try {sps_storage_atomic($path,'',true);}
    finally {fclose($lock);}
    System::notification('Журнал уведомлений очищен','y');
    header('Location: notifications.php',true,303);exit;
}
if (!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) {
    header('Allow: GET, HEAD');http_response_code(405);exit;
}
$rows=[];
$lock=sps_storage_lock($path.'.lock',false);
try {if (is_file($path)&&!is_link($path)) $rows=file($path,FILE_IGNORE_NEW_LINES)?:[];}
finally {fclose($lock);}
require DR.'/templates/admin/start.php';
?>
<div class="header"><h2>Уведомления системы</h2></div>
<div class="content">
<div class="slog" role="log" tabindex="0">
<?php foreach($rows as $line):
    $entry=explode('|',$line,3);
    if (count($entry)!==3) continue;
    $color=preg_match('/^#[0-9a-f]{6}$/iD',$entry[0])?$entry[0]:'#333333';
    ?><div style="color: <?=cms_h($color)?>"><?=cms_h($entry[1])?> — <?=cms_h(html_entity_decode($entry[2],ENT_QUOTES|ENT_HTML5,'UTF-8'))?></div>
<?php endforeach; ?>
</div>
<?=sps_admin_button('notifications.php',['act'=>'clear'],'Очистить уведомления',true)?>
</div>
<?php require DR.'/templates/admin/end.php';
