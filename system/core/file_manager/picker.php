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
    elseif ($item['image'] || in_array($target,['browse','file'],true)) $files[]=[$item['name'],$item['image']];
}
?>
<!doctype html><html lang="<?=cms_h(cms_ui_locale())?>" data-fm-locale="<?=cms_client_locale('file_manager')?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=cms_h(cms_t('site_files'))?></title>
<link rel="stylesheet" href="/templates/admin/assets/panel.css?v=18">
<body class="sps-picker" data-target="<?=cms_h($target)?>" data-field="<?=cms_h($field ?? '')?>">
<nav aria-label="<?=cms_h(cms_mt('file_manager','current_folder'))?>"><a href="<?=cms_h(picker_url(''))?>"><?=cms_h(cms_t('files'))?></a>
<?php $parts=[]; foreach (array_filter(explode('/',$folder),'strlen') as $segment): $parts[]=$segment; ?>
 / <a href="<?=cms_h(picker_url(implode('/',$parts)))?>"><?=cms_h($segment)?></a>
<?php endforeach; ?>
<?php if ($target==='browse'): ?> · <a href="<?=cms_h('/vid/'.sps_admin_media_href($dir))?>" target="_blank" rel="noopener"><?=cms_h(cms_mt('file_manager','manage_folder'))?></a><?php endif; ?></nav>
<?php if (cms_file_upload_enabled_for_request()): ?><form data-resume-folder="<?=cms_h($folder)?>" data-block="<?=sps_resume_block_size()?>" data-limit="<?=sps_media_total_limit()?>" action="<?=cms_h(picker_url($folder))?>" method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?=cms_h($_SESSION['csrf'])?>">
<input type="file" name="userfile[]" aria-label="<?=cms_h(cms_mt('file_manager','choose_files'))?>" required multiple>
<button><?=cms_h(cms_t('upload'))?></button><small><?=cms_h(cms_mt('file_manager','resume_limit'))?> <?=cms_h(convert_size(sps_media_total_limit()))?>. <?php if ($perFile): ?><?=cms_h(cms_mt('file_manager','normal_limit'))?> <?=cms_h(convert_size($perFile))?>. <?php endif; if ($perBatch): ?><?=cms_h(cms_mt('file_manager','request_limit'))?> <?=cms_h(convert_size($perBatch))?>.<?php endif; ?></small></form><?php else: ?><p><?=cms_h(cms_t('upload_disabled'))?></p><?php endif; ?>
<?php foreach ($notices as $notice): ?><p role="status"><?=cms_h($notice)?></p><?php endforeach; ?>
<input id="filter" type="search" aria-label="<?=cms_h(cms_mt('file_manager','find_folder'))?>" placeholder="<?=cms_h(cms_mt('file_manager','find_folder'))?>">
<ul id="entries">
<?php foreach ($dirs as $name): ?><li data-name="<?=cms_h($name)?>"><img src="/templates/admin/assets/dir.svg" alt="<?=cms_h(cms_mt('file_manager','folder'))?>"><a href="<?=cms_h(picker_url(ltrim($folder.'/'.$name,'/')))?>"><?=cms_h($name)?></a></li><?php endforeach; ?>
<?php foreach ($files as [$name,$image]):
    $url=sps_media_public_url($dir.'/'.$name); $preview='/vid/media-preview.php?path='.rawurlencode($url); ?>
<li data-name="<?=cms_h($name)?>"><img loading="lazy" src="<?=cms_h($image?$preview:'/templates/admin/assets/file.svg')?>" alt="">
<span><a target="_blank" rel="noopener" href="<?=cms_h($preview)?>"><?=cms_h($name)?></a><br><small><?=cms_h(convert_size(filesize($dir.'/'.$name)))?></small></span>
<button type="button" data-file="<?=cms_h($url)?>" data-name="<?=cms_h($name)?>"><?=cms_h(cms_mt('file_manager',$target==='browse'?'copy_link':'insert_file'))?></button></li>
<?php endforeach; ?></ul>
<p id="empty" <?=($dirs||$files)?'hidden':''?>><?=cms_h(cms_mt('file_manager','empty_folder'))?></p>
<p id="notice" role="status"></p><input id="manual" aria-label="<?=cms_h(cms_mt('file_manager','link_copy'))?>" readonly hidden>
<script src="/templates/admin/assets/core/file_manager/resume.js?v=20261126-2" defer></script><script src="/templates/admin/assets/core/file_manager/picker.js?v=2"></script></body></html>
