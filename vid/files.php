<?php
require dirname(__DIR__).'/system/global.dat';
if ($status!=='admin') {http_response_code(403);exit('Требуется вход в панель управления.');}
require_once DR.'/system/media-resume.php';
require_once DR.'/system/media-admin.php';
require_once DR.'/modules/file_manager/maintenance.php';
require_once DR.'/templates/admin/chrome.php';
$method=$_SERVER['REQUEST_METHOD'] ?? '';
$views=['index','editor','audit','trash'];
$writes=['save_file','new_file','new_dir','upload','renamefile','renamedir','dell','chmod','trash_restore'];
if (!in_array($act,array_merge($views,$writes),true)) {http_response_code(404);exit('Действие не найдено.');}
if ($method==='POST') sps_media_check_request_size();
if (in_array($act,$writes,true)) sps_admin_post();
elseif (!in_array($method,['GET','HEAD'],true)) {http_response_code(405);exit('Действие недоступно.');}
$dir=sps_media_root();$file=null;$notice='';$failed=false;$savedText=null;$resultLinks=[];
$redirect=static function(string $url,string $message): void {
    $_SESSION['media_notice']=$message;header('Location: '.$url,true,303);exit;
};
try {
    if ($act==='trash_restore') {
        if (!is_string($_POST['trash_id'] ?? null)) throw new InvalidArgumentException('Выберите запись корзины.');
        if (isset($_POST['trash_kind'])) {
            $kind=$_POST['trash_kind'];
            if (!in_array($kind,sps_content_trash_kinds(),true)) throw new InvalidArgumentException('Неизвестный раздел материалов.');
            $section=sps_module_data($kind);$lock=sps_storage_lock($section.'/write.lock',true);
            try {$restored=sps_content_trash_restore($kind,$section,$_POST['trash_id'],$_POST['revision']??null);}
            finally {fclose($lock);}
            System::notification('Восстановлен материал: '.$kind.'/'.$restored,'g');
        } else {
            $restored=sps_trash_restore($_POST['trash_id']);
            System::notification('Восстановлен файл: '.$restored,'g');
        }
        $redirect('files.php?act=trash','Объект восстановлен.');
    }
    $dir=sps_admin_media_resolve($_POST['dir'] ?? $_GET['dir'] ?? $dir,'dir');
    if (in_array($act,['editor','save_file','renamefile'],true)) {
        $file=sps_admin_media_resolve($_POST['file'] ?? $_GET['file'] ?? null,'file',false);
        if (dirname($file)!==$dir) throw new InvalidArgumentException('Выберите файл из текущей папки.');
    }
    if ($act==='save_file') {
        $savedText=is_string($_POST['editor'] ?? null)?$_POST['editor']:null;
        $changed=sps_admin_media_save_text($file,$_POST['file_revision'] ?? null,$_POST['editor'] ?? null,sps_media_total_limit());
        if ($changed) System::notification('Отредактирован файл '.sps_admin_media_public_url($file),'g');
        $redirect(sps_admin_media_href($dir,['act'=>'editor','file'=>sps_admin_media_ref($file)]),$changed?'Файл сохранен.':'Файл не изменился.');
    }
    if ($act==='new_file') {
        $file=sps_admin_media_create_text($dir,$_POST['new_file_name'] ?? null);
        $redirect(sps_admin_media_href($dir,['act'=>'editor','file'=>sps_admin_media_ref($file)]),'Файл создан.');
    }
    if ($act==='new_dir') {
        $name=sps_admin_media_name($_POST['new_dir_name'] ?? null,true);$path=$dir.'/'.$name;
        if (!@mkdir($path,0755)) throw new RuntimeException('Имя уже занято или папка недоступна для записи.');
        $redirect(sps_admin_media_href($path),'Папка создана.');
    }
    if ($act==='renamefile' || $act==='renamedir') {
        $directory=$act==='renamedir';$path=$directory?$dir:$file;
        $name=$_POST[$directory?'new_name_dir':'new_name_file'] ?? null;
        if ($name!==basename($path)) sps_usage_assert_movable(DR,[$path]);
        $target=sps_admin_media_rename($path,$name,$directory);
        $redirect(sps_admin_media_href($directory?$target:$dir),'Имя сохранено.');
    }
    if ($act==='upload') {
        $batch=sps_media_store_batch($dir,$_FILES['userfile'] ?? []);
        $errors=0;$lines=[];
        foreach ($batch as $entry) {
            if (!$entry['saved']) ++$errors;
            $lines[]=$entry['name'].' — '.$entry['message'];
        }
        $notice=implode("\n",$lines);
        if (!$errors) $redirect(sps_admin_media_href($dir),$notice);
        http_response_code(422);$failed=true;$act='index';
    }
    if ($act==='dell' || $act==='chmod') {
        $selected=$_POST['obj'] ?? [];
        if (!is_array($selected) || !$selected) throw new InvalidArgumentException('Выберите файлы или папки.');
        $paths=[];
        foreach ($selected as $value) $paths[]=sps_admin_media_resolve($value,'any',false);
        $paths=array_values(array_unique($paths));
        if ($act==='chmod') {
            $errors=0;
            foreach ($paths as $path) if (!@chmod($path,is_dir($path)?0755:0644)) ++$errors;
            if (!$errors) $redirect(sps_admin_media_href($dir),'Права чтения восстановлены.');
            throw new RuntimeException('Не удалось восстановить права '.$errors.' объектов.');
        }
        $result=sps_trash_move($paths);
        foreach ($result['moved'] as $id) System::notification('Объект перемещен в корзину: '.sps_trash_read($id)['relative'],'g');
        $notice='Перемещено в корзину: '.count($result['moved']).'.';
        if ($result['error']!=='') {$notice.=' '.$result['error'];$failed=true;http_response_code(409);}
        $resultLinks[]=['Открыть корзину','files.php?act=trash'];
        if (!$failed) $redirect('files.php?act=trash',$notice);
        $act='index';
    }
} catch (Throwable $error) {
    $known=$error instanceof RuntimeException || $error instanceof InvalidArgumentException;
    http_response_code($error instanceof InvalidArgumentException?422:($known?409:500));
    $notice=$known?$error->getMessage():'Не удалось выполнить операцию.';
    if (!$known) error_log('SPS: file management operation failed: '.get_class($error));
    $failed=true;$act=$act==='trash_restore'?'trash':(in_array($act,['editor','save_file'],true)&&$file!==null?'editor':'index');
}
if ($notice==='' && isset($_SESSION['media_notice'])) {$notice=$_SESSION['media_notice'];unset($_SESSION['media_notice']);}
require DR.'/templates/admin/start.php';
$h='sps_panel_h';
sps_file_maintenance_nav(in_array($act,['audit','trash'],true)?$act:'index');
if ($notice!=='') echo '<p role="'.($failed?'alert':'status').'" class="media-notice">'.$h($notice).'</p>';
foreach ($resultLinks as [$label,$url]) echo '<p><a href="'.$h($url).'">'.$h($label).'</a></p>';
if (in_array($act,['audit','trash'],true)) {
    try {if ($act==='audit') sps_file_audit_view();else sps_file_trash_view();}
    catch(Throwable $error) {http_response_code(409);echo '<p role="alert">'.$h($error->getMessage()).'</p>';}
    require DR.'/templates/admin/end.php';return;
}
require DR.'/modules/file_manager/admin-panel.php';
require DR.'/templates/admin/end.php';
