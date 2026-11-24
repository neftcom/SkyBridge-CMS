<?php
if (($status ?? '') !== 'admin' || !isset($target)) { http_response_code(403); exit; }
require_once DR.'/system/media-scope.php';
require_once DR.'/system/media-upload.php';
header('Cache-Control: no-store');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/html; charset=utf-8');
$root = realpath(DR.'/files');
$input = $_GET['folder'] ?? $_POST['folder'] ?? '';
if (isset($_GET['dir']) || isset($_POST['dir'])) {
    $legacy = $_GET['dir'] ?? $_POST['dir'];
    if (!is_string($legacy) || !preg_match('~^(?:\.\./){1,2}files(?:/(.*))?$~D',$legacy,$parts)) sps_media_denied();
    $input = $parts[1] ?? '';
}
if (!is_string($input) || !$root) sps_media_denied();
$dir = $root;
foreach (explode('/',$input) as $piece) {
    if ($piece === '') continue;
    if ($piece[0] === '.' || str_contains($piece,"\0")) sps_media_denied();
    $dir .= '/'.$piece;
    if (is_link($dir) || !is_dir($dir)) sps_media_denied();
}
$folder = ltrim(substr($dir,strlen($root)),'/');
$route = $target==='browse' ? '/modules/file_manager/index.php' : '/vid/iframefiles.php';
$params = $target==='browse' ? [] : ($target==='field' ? ['id'=>$field] : ['pick'=>$target]);
function picker_h($v) { return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function picker_url($folder) {
    global $route,$params;
    return $route.'?'.http_build_query($params+['folder'=>$folder],'','&',PHP_QUERY_RFC3986);
}
[$perFile,$perBatch]=sps_media_limits();
$notices=[];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    sps_media_check_request_size();
    sps_admin_post();
    $batch=$_FILES['userfile'] ?? [];
    $names=(array)($batch['name'] ?? []);
    $sizes=(array)($batch['size'] ?? []);
    $errors=(array)($batch['error'] ?? []);
    $temps=(array)($batch['tmp_name'] ?? []);
    if (!$names || ($perBatch && array_sum($sizes)>$perBatch)) $notices[]='Проверьте выбранные файлы и размер загрузки.';
    else foreach ($names as $i=>$name) {
        $saved=($errors[$i] ?? null)===UPLOAD_ERR_OK && sps_store_upload($dir,$name,$temps[$i] ?? '');
        $notices[]=$name.' — '.($saved?'загружен':(file_exists($dir.'/'.basename($name))?'имя уже занято':(in_array($errors[$i] ?? null,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)?'файл превышает предел сервера':'проверьте формат и размер файла')));
    }
    $_SESSION['picker_notice'][$route.'?'.http_build_query($params).'/'.$folder]=$notices;
    header('Location: '.picker_url($folder),true,303); exit;
}
$key=$route.'?'.http_build_query($params).'/'.$folder;
$notices=$_SESSION['picker_notice'][$key] ?? []; unset($_SESSION['picker_notice'][$key]);
$dirs=[]; $files=[];
foreach (scandir($dir) ?: [] as $name) {
    if ($name[0]==='.' || $name==='Thumbs.db' || is_link($dir.'/'.$name)) continue;
    if (is_dir($dir.'/'.$name)) $dirs[]=$name;
    elseif (is_file($dir.'/'.$name)) {
        $image=(bool)preg_match('/\.(png|gif|webp|jpe?g|ico|svg)$/iD',$name);
        if ($image || in_array($target,['browse','file'],true)) $files[] = [$name,$image];
    }
}
?>
<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Файлы сайта</title>
<style>
body{font:14px system-ui,sans-serif;color:#26303c;margin:12px}nav,form,.actions{display:flex;align-items:center;flex-wrap:wrap;gap:.5rem;margin:.5rem 0}input,button{font:inherit}button,a{cursor:pointer}a{color:#176394}ul{padding:0;list-style:none}li{display:flex;gap:.6rem;align-items:center;padding:.45rem;border-bottom:1px solid #ddd}li[hidden]{display:none}li img{width:45px;height:32px;object-fit:contain}li span{flex:1;overflow-wrap:anywhere}small{color:#556}#manual{width:min(90%,35em)}
</style>
<body data-target="<?=picker_h($target)?>" data-field="<?=picker_h($field ?? '')?>">
<nav aria-label="Текущая папка"><a href="<?=picker_h(picker_url(''))?>">Файлы</a>
<?php $parts=[]; foreach (array_filter(explode('/',$folder),'strlen') as $segment): $parts[]=$segment; ?>
 / <a href="<?=picker_h(picker_url(implode('/',$parts)))?>"><?=picker_h($segment)?></a>
<?php endforeach; ?>
<?php if ($target==='browse'): ?> · <a href="/vid/files.php?dir=<?=rawurlencode('../files'.($folder===''?'':'/'.$folder))?>" target="_blank" rel="noopener">Управление папкой</a><?php endif; ?></nav>
<form action="<?=picker_h(picker_url($folder))?>" method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?=picker_h($_SESSION['csrf'])?>">
<input type="file" name="userfile[]" aria-label="Выбрать файлы" required multiple>
<button>Загрузить</button><small><?php if ($perFile): ?>На файл <?=picker_h(convert_size($perFile))?>. <?php endif; if ($perBatch): ?>На запрос <?=picker_h(convert_size($perBatch))?>.<?php endif; ?></small></form>
<?php foreach ($notices as $notice): ?><p role="status"><?=picker_h($notice)?></p><?php endforeach; ?>
<input id="filter" type="search" aria-label="Найти в папке" placeholder="Найти в этой папке">
<ul id="entries">
<?php foreach ($dirs as $name): ?><li data-name="<?=picker_h($name)?>"><img src="/modules/file_manager/dir.svg" alt="Папка"><a href="<?=picker_h(picker_url(ltrim($folder.'/'.$name,'/')))?>"><?=picker_h($name)?></a></li><?php endforeach; ?>
<?php foreach ($files as [$name,$image]):
    $raw='/files/'.ltrim($folder.'/'.$name,'/'); $url=implode('/',array_map('rawurlencode',explode('/',$raw))); ?>
<li data-name="<?=picker_h($name)?>"><img loading="lazy" src="<?=picker_h($image?$url:'/modules/file_manager/file.svg')?>" alt="">
<span><a target="_blank" rel="noopener" href="<?=picker_h($url)?>"><?=picker_h($name)?></a><br><small><?=picker_h(convert_size(filesize($dir.'/'.$name)))?></small></span>
<button type="button" data-file="<?=picker_h($url)?>" data-name="<?=picker_h($name)?>"><?=$target==='browse'?'Копировать ссылку':'Вставить'?></button></li>
<?php endforeach; ?></ul>
<p id="empty" <?=($dirs||$files)?'hidden':''?>>В этой папке нет подходящих файлов или папок.</p>
<p id="notice" role="status"></p><input id="manual" aria-label="Ссылка для копирования" readonly hidden>
<script src="/modules/file_manager/picker.js"></script></body></html>
