<?php
if (!defined('DR')||($status??'')!=='admin') {http_response_code(403);exit;}
require_once __DIR__.'/model.php';
$notice='';$error=false;$album=filter_var($_GET['album']??$_POST['album']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])?:0;
try {
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
        sps_admin_post();
        if ($act==='save_album') $album=cms_gallery_save_album($_POST);
        elseif ($act==='save_item') cms_gallery_save_item($_POST);
        elseif ($act==='delete_item') cms_gallery_delete_item($_POST);
        else throw new InvalidArgumentException('Unknown action.');
        header('Location: module.php?module=gallery&album='.$album,true,303);exit;
    }
} catch(Throwable $e) {$notice=cms_t('block_error');$error=true;http_response_code(409);}
try {
    $db=cms_gallery_db();$albums=cms_gallery_albums();$selected=$album?cms_gallery_album($db,$album):null;
    $page=$selected?cms_gallery_items($db,$album,cms_block_number(0,'g'),40):['items'=>[],'pages'=>1,'number'=>1];
    if ($selected) $selected['translations']=cms_text_versions_read($selected['title_i18n'],4096);
    $vm=['albums'=>$albums,'selected'=>$selected,'album'=>$album,'page'=>$page,'languages'=>cms_languages(),'locale'=>cms_locale(),'csrf'=>$_SESSION['csrf'],'notice'=>$notice,'error'=>$error];
} catch(Throwable $e) {$vm=['notice'=>cms_t('unavailable'),'error'=>true];http_response_code(503);}
require DR.'/templates/admin/gallery.php';
