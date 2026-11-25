<?php
require '../system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/content-trash.php';
$kind=$_GET['module']??'';
if (!in_array($kind,['newstape','jobs','scientific','events','advantages','documents','experts','gratitude'],true)) {http_response_code(404);exit;}
$dir=sps_module_data($kind);$method=$_SERVER['REQUEST_METHOD']??'';
if (!in_array($method,['GET','HEAD','POST'],true)) {http_response_code(405);exit;}
if ($method==='POST') {
    sps_admin_post();
    $lock=sps_storage_lock($dir.'/write.lock',true);
    try {
        if (!is_string($_POST['token']??null)) throw new InvalidArgumentException('Выберите запись.');
        sps_content_trash_restore($kind,$dir,$_POST['token'],$_POST['revision']??null);
        header('Location: content-trash.php?module='.rawurlencode($kind),true,303);exit;
    } catch (Throwable $e) {http_response_code(409);$message='Восстановление не выполнено. Проверьте адрес и целостность записи.';}
    finally {fclose($lock);}
}
require DR.'/templates/admin/start.php';
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
echo '<section class="content"><h2>Корзина материалов</h2><p><a href="module.php?module='.$h($kind).'">К списку раздела</a></p>';
if(isset($message)) echo '<p role="alert">'.$h($message).'</p>';
$lock=sps_storage_lock($dir.'/write.lock',false);
try {
    foreach(array_reverse(glob(sps_content_trash_root($dir).'/*.json')?:[]) as $path) {
        try {
            $r=sps_content_trash_read($kind,$dir,basename($path,'.json'));
            echo '<p>'.$h($r['id']).' · '.$h(date('d.m.Y H:i',$r['removed'])).' '.sps_admin_button('content-trash.php?module='.$kind,['token'=>$r['token'],'revision'=>$r['revision']],'Восстановить',true).'</p>';
        } catch(Throwable $e) {echo '<p role="alert">Поврежденная запись корзины: '.$h(basename($path)).'</p>';}
    }
} finally {fclose($lock);}
echo '</section>';
require DR.'/templates/admin/end.php';
