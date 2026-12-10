<?php
require dirname(__DIR__).'/system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/media-resume.php';
require_once DR.'/system/media-admin.php';
require_once DR.'/system/core/file_manager/maintenance.php';
require_once DR.'/templates/admin/chrome.php';
$method=$_SERVER['REQUEST_METHOD']??'GET';
$readActions=['index','editor','audit','trash'];
$writeActions=['save_file','new_file','new_dir','upload','renamefile','renamedir','dell','chmod','trash_restore'];
$writing=in_array($act,$writeActions,true);
if (!$writing&&!in_array($act,$readActions,true)) {http_response_code(404);exit;}
if ($method==='POST') sps_media_check_request_size();
if ($writing) sps_admin_post();
elseif (!in_array($method,['GET','HEAD'],true)) {http_response_code(405);exit;}

$dir=sps_media_root();$file=null;$savedText=null;$notice='';$failed=false;$resultLinks=[];
$back=static function(string $href,string $message): never {
    $_SESSION['media_notice']=$message;
    header('Location: '.$href,true,303);exit;
};
$args=$writing?$_POST:$_GET;
try {
    if ($act==='trash_restore') {
        $number=filter_var($args['trash_page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
        $_GET['page']=(string)$number;
        if (($args['confirm']??null)!=='1'||!is_array($args['trash_selection']??null)||isset($args['trash_id'])||isset($args['trash_kind']))
            throw new InvalidArgumentException(cms_mt('file_manager','select_trash'));
        $restored=sps_trash_restore($args['trash_selection']);
        // Notifications are informational and follow the committed restore;
        // a logging failure must never report the batch itself as rolled back.
        foreach($restored as $path) try {System::notification(sprintf(cms_mt('file_manager','event_restore'),$path));}
        catch(Throwable) {error_log('CMS files: restoration notification unavailable');}
        $back('files.php?act=trash&page='.$number,sprintf(cms_mt('file_manager','trash_restored_count'),count($restored)));
    }
    $dir=sps_media_folder($args,$writing);
    if (in_array($act,['editor','save_file','renamefile'],true)) {
        $file=sps_media_resolve_ref($args['file']??null,'file',false);
        if (dirname($file)!==$dir) throw new InvalidArgumentException(cms_mt('file_manager','file_in_folder'));
    }
    switch($act) {
        case 'save_file':
            $savedText=is_string($args['editor']??null)?$args['editor']:null;
            $changed=sps_admin_media_save_text($file,$args['file_revision']??null,$args['editor']??null,sps_media_total_limit());
            if ($changed) System::notification(sprintf(cms_mt('file_manager','event_save'),sps_media_public_url($file)));
            $back(sps_admin_media_href($dir,['act'=>'editor','file'=>sps_media_relative($file)]),$changed?cms_mt('file_manager','file_saved'):cms_mt('file_manager','no_changes'));
        case 'new_file':
            $created=sps_admin_media_create_text($dir,$args['new_file_name']??null);
            $back(sps_admin_media_href($dir,['act'=>'editor','file'=>sps_media_relative($created)]),cms_mt('file_manager','file_created'));
        case 'new_dir':
            try {$created=sps_admin_media_create_folder($dir,$args['new_dir_name']??null);}
            catch(RuntimeException $e) {throw new DomainException(cms_mt('file_manager','name_or_folder'),0,$e);}
            $back(sps_admin_media_href($created),cms_mt('file_manager','folder_created'));
        case 'renamefile':
        case 'renamedir':
            $folder=$act==='renamedir';$path=$folder?$dir:$file;
            $name=$args[$folder?'new_name_dir':'new_name_file']??null;
            if ($folder&&$name!==basename($path)&&cms_media_record_controlled_root(sps_media_relative($path))&&dirname(sps_media_relative($path))==='.')
                throw new DomainException('System media folder cannot be renamed.');
            $result=sps_admin_media_rename($path,$name,$folder);
            $back(sps_admin_media_href($folder?$result:$dir,$folder?[]:sps_media_view_return($args)),cms_mt('file_manager','renamed'));
        case 'upload':
            $messages=[];$ok=true;
            foreach(sps_media_store_batch($dir,$_FILES['userfile']??[]) as $item) {
                $messages[]=$item['name'].' — '.$item['message'];
                $ok=$ok&&(bool)$item['saved'];
            }
            $notice=implode("\n",$messages);
            if ($ok) $back(sps_admin_media_href($dir),$notice);
            $failed=true;http_response_code(422);$act='index';break;
        case 'dell':
        case 'chmod':
            $selected=$args['obj']??null;
            if (!is_array($selected)||!$selected) throw new InvalidArgumentException(cms_mt('file_manager','select_items'));
            $paths=[];
            foreach($selected as $reference) $paths[sps_media_resolve_ref($reference,'any',false)]=true;
            $paths=array_keys($paths);
            $row=($args['row_action']??null)==='1';
            if($row&&($act!=='dell'||($args['confirm']??null)!=='1'||count($paths)!==1||dirname($paths[0])!==$dir))
                throw new InvalidArgumentException(cms_mt('file_manager','select_items'));
            if ($act==='chmod') {
                $errors=0;
                foreach($paths as $path) if (cms_media_admin_node($path)===null) ++$errors;
                // The authoritative bytes are private SQLite records; per-file chmod is no longer applicable.
                if ($errors) throw new DomainException(sprintf(cms_mt('file_manager','permissions_count'),$errors));
                $back(sps_admin_media_href($dir),cms_mt('file_manager','permissions_restored'));
            }
            $result=sps_trash_move($paths);
            foreach($result['moved'] as $id) System::notification(sprintf(cms_mt('file_manager','event_trash'),sps_trash_read($id)['relative']));
            $notice=sprintf(cms_mt('file_manager','moved_count'),count($result['moved']));
            if ($result['error']==='') $back($row?sps_admin_media_href($dir,sps_media_view_return($args)):'files.php?act=trash',$notice);
            $notice.=' '.$result['error'];$failed=true;http_response_code(409);
            $resultLinks[]=[cms_t('trash'),'files.php?act=trash'];$act='index';break;
    }
} catch(Throwable $failure) {
    $expected=$failure instanceof InvalidArgumentException||$failure instanceof DomainException||
        ($failure instanceof RuntimeException&&!($failure instanceof PDOException));
    http_response_code($failure instanceof InvalidArgumentException?422:($expected?409:500));
    $notice=$expected?$failure->getMessage():cms_t('block_error');
    if (!$expected) error_log('CMS files: '.get_class($failure));
    $failed=true;
    if(($args['row_action']??null)==='1'||$act==='renamefile')$_GET=sps_media_view_return($args)+$_GET;
    $act=$act==='trash_restore'?'trash':(in_array($act,['editor','save_file'],true)&&$file!==null?'editor':'index');
}
if ($notice==='') $notice=(string)($_SESSION['media_notice']??'');
unset($_SESSION['media_notice']);
$h='cms_h';
if(in_array($act,['index','editor'],true)) {
    try {
        $treeQuery=array_replace($_GET,['act'=>$act]);
        if($act==='editor'&&$file!==null)$treeQuery['file']=sps_media_relative($file);
        if ($act==='index') $mediaFolderSnapshot=sps_admin_media_snapshot($dir);
        $folderTree=sps_admin_media_tree($dir,$treeQuery,$mediaFolderSnapshot??null);
    } catch(Throwable $e) {error_log('CMS folder tree: '.get_class($e));}
}
require DR.'/templates/admin/start.php';
if ($notice!=='') echo '<p role="'.($failed?'alert':'status').'" class="media-notice">'.$h($notice).'</p>';
foreach($resultLinks as [$label,$href]) echo '<p><a href="'.$h($href).'">'.$h($label).'</a></p>';
try {
    if ($act==='audit') sps_file_audit_view();
    elseif ($act==='trash') sps_file_trash_view();
    else require DR.'/system/core/file_manager/admin-panel.php';
} catch(Throwable $failure) {
    http_response_code(409);echo '<p role="alert">'.cms_h(cms_mt('file_manager','storage_read_failed')).'</p>';
}
require DR.'/templates/admin/end.php';
