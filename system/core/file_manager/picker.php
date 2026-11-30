<?php
if (($status ?? '') !== 'admin' || !isset($target)) { http_response_code(403); exit; }
require_once DR.'/system/media-scope.php';
require_once DR.'/system/media-resume.php';
require_once DR.'/system/media-admin.php';
header('Cache-Control: no-store');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/html; charset=utf-8');
try {$dir=sps_media_folder($_GET+$_POST,$_SERVER['REQUEST_METHOD']==='POST');}
catch (Throwable $error) {sps_media_denied();}
$folder=sps_media_relative($dir);
$route = '/vid/file-picker.php';
$params = $target==='browse' ? [] : ($target==='field' ? ['id'=>$field] : ['pick'=>$target]);
function picker_url($folder) {
    global $route,$params;
    return $route.'?'.http_build_query($params+['folder'=>$folder,'lang'=>cms_ui_locale()],'','&',PHP_QUERY_RFC3986);
}
[$perFile,$perBatch]=sps_media_limits();
$notices=[];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    sps_media_check_request_size();
    sps_admin_post();
    try {
        foreach (sps_media_store_batch($dir,$_FILES['userfile'] ?? []) as $entry)
            $notices[]=$entry['name'].' — '.$entry['message'];
    } catch (InvalidArgumentException|RuntimeException|DomainException $error) {$notices[]=$error->getMessage();}
    $_SESSION['picker_notice'][$route.'?'.http_build_query($params).'/'.$folder]=$notices;
    header('Location: '.picker_url($folder),true,303); exit;
}
$key=$route.'?'.http_build_query($params).'/'.$folder;
$notices=$_SESSION['picker_notice'][$key] ?? []; unset($_SESSION['picker_notice'][$key]);
$dirs=[];$files=[];
foreach (sps_admin_media_children($dir) as $item) {
    if ($item['directory']) $dirs[]=$item['name'];
    elseif ($item['image'] || in_array($target,['browse','file'],true)) {
        $url=sps_media_public_url($dir.'/'.$item['name']);
        $files[]=['name'=>$item['name'],'image'=>$item['image'],'url'=>$url,'preview'=>'/vid/media-preview.php?path='.rawurlencode($url),'size'=>convert_size($item['size'])];
    }
}
$manageUrl='/vid/'.sps_admin_media_href($dir);
$upload=['allowed'=>cms_file_upload_enabled_for_request()];
if ($upload['allowed']) {
    $limit=sps_media_total_limit();
    $upload+=['block'=>sps_resume_block_size(),'limit'=>$limit,'limit_label'=>convert_size($limit),'csrf'=>$_SESSION['csrf'],
        'per_file'=>$perFile?convert_size($perFile):'','per_batch'=>$perBatch?convert_size($perBatch):''];
}
require DR.'/templates/base-minimal/components/media-picker.php';
