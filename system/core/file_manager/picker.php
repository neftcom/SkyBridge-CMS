<?php
if (($status ?? '') !== 'admin' || !isset($target)) { http_response_code(403); exit; }
require_once DR.'/system/media-scope.php';
require_once DR.'/system/media-resume.php';
require_once DR.'/system/media-admin.php';
header('Cache-Control: no-store');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/html; charset=utf-8');
$root=sps_media_root();
$input=$_GET['folder'] ?? $_POST['folder'] ?? '';
if (isset($_GET['dir']) || isset($_POST['dir'])) {
    $legacy=$_GET['dir'] ?? $_POST['dir'];
    if (!is_string($legacy) || !preg_match('~^(?:\.\./){1,2}(?:files|data/media)(?:/(.*))?$~D',$legacy,$parts)) sps_media_denied();
    $input=$parts[1] ?? '';
}
try {
    if (!is_string($input)) throw new InvalidArgumentException('Недопустимая папка.');
    $dir=sps_admin_media_resolve($root.($input!==''?'/'.$input:''),'dir');
} catch (Throwable $error) {sps_media_denied();}
$folder = ltrim(substr($dir,strlen($root)),'/');
$route = '/vid/file-picker.php';
$params = $target==='browse' ? [] : ($target==='field' ? ['id'=>$field] : ['pick'=>$target]);
function picker_url($folder) {
    global $route,$params;
    return $route.'?'.http_build_query($params+['folder'=>$folder],'','&',PHP_QUERY_RFC3986);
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
<!doctype html><html lang="<?=cms_h(cms_ui_locale())?>" data-fm-locale="<?=cms_h(json_encode(array_map(static fn($key)=>cms_mt('file_manager',$key),array_combine(['pick_image','pick_file','close_dialog','copied','copy_manual','select_items','trash_confirm','pause','size_check','checking_file','login_again','save_failed','bad_response','chunk_unconfirmed','paused','connection_lost','resume_help','current_folder','manage_folder','choose_files','resume_limit','normal_limit','request_limit','find_folder','folder','copy_link','insert_file','empty_folder','link_copy'],['pick_image','pick_file','close_dialog','copied','copy_manual','select_items','trash_confirm','pause','size_check','checking_file','login_again','save_failed','bad_response','chunk_unconfirmed','paused','connection_lost','resume_help','current_folder','manage_folder','choose_files','resume_limit','normal_limit','request_limit','find_folder','folder','copy_link','insert_file','empty_folder','link_copy'])),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=cms_h(cms_t('site_files'))?></title>
<link rel="stylesheet" href="/templates/admin/assets/panel.css?v=18">
<body class="sps-picker" data-target="<?=cms_h($target)?>" data-field="<?=cms_h($field ?? '')?>">
<nav aria-label="<?=cms_h(cms_mt('file_manager','current_folder'))?>"><a href="<?=cms_h(picker_url(''))?>"><?=cms_h(cms_t('files'))?></a>
<?php $parts=[]; foreach (array_filter(explode('/',$folder),'strlen') as $segment): $parts[]=$segment; ?>
 / <a href="<?=cms_h(picker_url(implode('/',$parts)))?>"><?=cms_h($segment)?></a>
<?php endforeach; ?>
<?php if ($target==='browse'): ?> · <a href="/vid/files.php?dir=<?=rawurlencode('../data/media'.($folder===''?'':'/'.$folder))?>" target="_blank" rel="noopener"><?=cms_h(cms_mt('file_manager','manage_folder'))?></a><?php endif; ?></nav>
<?php if (cms_file_upload_enabled_for_request()): ?><form data-resume-folder="<?=cms_h($folder)?>" data-block="<?=sps_resume_block_size()?>" data-limit="<?=sps_media_total_limit()?>" action="<?=cms_h(picker_url($folder))?>" method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?=cms_h($_SESSION['csrf'])?>">
<input type="file" name="userfile[]" aria-label="<?=cms_h(cms_mt('file_manager','choose_files'))?>" required multiple>
<button><?=cms_h(cms_t('upload'))?></button><small><?=cms_h(cms_mt('file_manager','resume_limit'))?> <?=cms_h(convert_size(sps_media_total_limit()))?>. <?php if ($perFile): ?><?=cms_h(cms_mt('file_manager','normal_limit'))?> <?=cms_h(convert_size($perFile))?>. <?php endif; if ($perBatch): ?><?=cms_h(cms_mt('file_manager','request_limit'))?> <?=cms_h(convert_size($perBatch))?>.<?php endif; ?></small></form><?php else: ?><p><?=cms_h(cms_t('upload_disabled'))?></p><?php endif; ?>
<?php foreach ($notices as $notice): ?><p role="status"><?=cms_h($notice)?></p><?php endforeach; ?>
<input id="filter" type="search" aria-label="<?=cms_h(cms_mt('file_manager','find_folder'))?>" placeholder="<?=cms_h(cms_mt('file_manager','find_folder'))?>">
<ul id="entries">
<?php foreach ($dirs as $name): ?><li data-name="<?=cms_h($name)?>"><img src="/templates/admin/assets/dir.svg" alt="<?=cms_h(cms_mt('file_manager','folder'))?>"><a href="<?=cms_h(picker_url(ltrim($folder.'/'.$name,'/')))?>"><?=cms_h($name)?></a></li><?php endforeach; ?>
<?php foreach ($files as [$name,$image]):
    $raw='/files/'.ltrim($folder.'/'.$name,'/'); $url=implode('/',array_map('rawurlencode',explode('/',$raw))); $preview='/vid/media-preview.php?path='.rawurlencode($url); ?>
<li data-name="<?=cms_h($name)?>"><img loading="lazy" src="<?=cms_h($image?$preview:'/templates/admin/assets/file.svg')?>" alt="">
<span><a target="_blank" rel="noopener" href="<?=cms_h($preview)?>"><?=cms_h($name)?></a><br><small><?=cms_h(convert_size(filesize($dir.'/'.$name)))?></small></span>
<button type="button" data-file="<?=cms_h($url)?>" data-name="<?=cms_h($name)?>"><?=cms_h(cms_mt('file_manager',$target==='browse'?'copy_link':'insert_file'))?></button></li>
<?php endforeach; ?></ul>
<p id="empty" <?=($dirs||$files)?'hidden':''?>><?=cms_h(cms_mt('file_manager','empty_folder'))?></p>
<p id="notice" role="status"></p><input id="manual" aria-label="<?=cms_h(cms_mt('file_manager','link_copy'))?>" readonly hidden>
<script src="/templates/admin/assets/core/file_manager/resume.js?v=20261126-2" defer></script><script src="/templates/admin/assets/core/file_manager/picker.js?v=2"></script></body></html>
