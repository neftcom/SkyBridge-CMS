<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/storage-atomic.php';
if ($status!=='admin') {http_response_code(403);return;}
$filename=sps_data_path('logs/notifications.dat');
$method=$_SERVER['REQUEST_METHOD']??'GET';
if ($act==='clear') {
    sps_admin_post();
    $guard=sps_storage_lock($filename.'.lock',true);
    try {sps_storage_atomic($filename,'',true);}
    finally {fclose($guard);}
    System::notification('Журнал очищен.','y');
    header('Location: notifications.php',true,303);exit;
}
if ($act!=='index') {http_response_code(404);return;}
if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);return;}

$entries=[];
$guard=sps_storage_lock($filename.'.lock',false);
try {
    if (is_file($filename)&&!is_link($filename)) {
        $handle=fopen($filename,'rb');
        if (!$handle) throw new RuntimeException('Cannot open journal.');
        try {
            while(($line=fgets($handle))!==false) {
                $parts=explode('|',rtrim($line,"\r\n"),3);
                if (count($parts)!==3) continue;
                $entries[]=['color'=>preg_match('/^#[a-f0-9]{6}$/iD',$parts[0])?$parts[0]:'#333333',
                    'time'=>$parts[1],'text'=>html_entity_decode($parts[2],ENT_QUOTES|ENT_HTML5,'UTF-8')];
            }
        } finally {fclose($handle);}
    }
} finally {fclose($guard);}
require DR.'/templates/admin/start.php';
?>
<section class="content">
<h2>Журнал уведомлений</h2>
<div class="slog" role="log" tabindex="0">
<?php foreach($entries as $event): ?><div style="color:<?=cms_h($event['color'])?>"><time><?=cms_h($event['time'])?></time> — <?=cms_h($event['text'])?></div><?php endforeach; ?>
</div>
<?=sps_admin_button('notifications.php',['act'=>'clear'],'Очистить журнал',true)?>
</section>
<?php require DR.'/templates/admin/end.php';
