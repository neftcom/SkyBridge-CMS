<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
$root=sps_media_root();$relative=ltrim(substr($dir,strlen($root)),'/');
$hidden=static fn($name,$value)=>'<input type="hidden" name="'.sps_panel_h($name).'" value="'.sps_panel_h($value).'">';
$folderFields=sps_admin_csrf_input().$hidden('dir',sps_admin_media_ref($dir));
$folderUrl=sps_admin_media_href($dir);
?>
<section class="content sps-media-panel">
<nav class="media-breadcrumbs" aria-label="Папки файлов сайта"><a href="files.php">Файлы</a>
<?php $parent=$root;foreach (array_filter(explode('/',$relative),'strlen') as $segment): $parent.='/'.$segment; ?>
<span aria-hidden="true">/</span><a href="<?=$h(sps_admin_media_href($parent))?>"><?=$h($segment)?></a>
<?php endforeach; ?></nav>
<?php if ($act==='editor' && $file!==null):
    try {$text=sps_admin_media_text($file);} catch(Throwable $error) {http_response_code(409);echo '<p role="alert">'.$h($error->getMessage()).'</p>';$text=null;}
    if ($text!==null): ?>
<h2><?=$h(basename($file))?></h2>
<?php if (!$text['writable']): ?><p role="alert">Файл доступен только для чтения.</p><?php endif; ?>
<form method="post" action="files.php" data-sps-catalog-editor>
<?=$folderFields.$hidden('act','save_file').$hidden('file',sps_admin_media_ref($file)).$hidden('file_revision',$text['revision'])?>
<div class="page-editor-toolbar"><button type="submit"<?=$text['writable']?'':' disabled'?>>Сохранить</button><a href="<?=$h($folderUrl)?>">К папке</a></div>
<label>Текст UTF-8<textarea name="editor" rows="24" class="media-text-editor" spellcheck="false"<?=$text['writable']?'':' readonly'?>><?="\n".$h($text['body'])?></textarea></label>
</form>
<?php endif; if ($failed && $savedText!==null): ?><details open><summary>Ваши несохраненные правки</summary><p>Скопируйте нужные изменения в актуальную версию файла.</p><textarea class="media-text-editor" rows="10" readonly><?="\n".$h($savedText)?></textarea></details><?php endif; ?>
<p><a href="<?=$h($folderUrl)?>">К списку файлов</a></p>
<script src="/templates/admin/assets/core/site-editor/editor-guard.js?v=3" defer></script>
<?php else:
    $q=$_GET['q'] ?? '';if (!is_string($q)||!preg_match('//u',$q)) $q='';
    try {$items=sps_admin_media_children($dir,$q);}
    catch(Throwable $error) {http_response_code(409);echo '<p role="alert">'.$h($error->getMessage()).'</p>';$items=[];}
    $options=sps_media_view_options($_GET);$available=sps_media_view_summary($items);
    $items=sps_media_view_apply($items,$options);$summary=sps_media_view_summary($items);
    $page=filter_var($_GET['page'] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: 1;
    $pageSize=$options['size'];$pages=max(1,(int)ceil(count($items)/$pageSize));$page=min($page,$pages);
    $list=array_slice($items,($page-1)*$pageSize,$pageSize);
    ?>
<div class="media-tools">
<?php if (cms_file_upload_enabled_for_request()): ?><details><summary>Загрузить файлы</summary><form method="post" action="files.php" enctype="multipart/form-data" data-resume-folder="<?=$h($relative)?>" data-block="<?=sps_resume_block_size()?>" data-limit="<?=sps_media_total_limit()?>">
<?=$folderFields.$hidden('act','upload')?><input type="file" name="userfile[]" multiple required aria-label="Выбрать файлы"><button type="submit">Загрузить</button>
<small>С дозагрузкой на файл: <?=$h(convert_size(sps_media_total_limit()))?></small></form></details><?php endif; ?>
<details><summary>Создать папку</summary><form method="post" action="files.php"><?=$folderFields.$hidden('act','new_dir')?><label>Имя <input name="new_dir_name" required></label><button type="submit">Создать</button></form></details>
<details><summary>Создать TXT</summary><form method="post" action="files.php"><?=$folderFields.$hidden('act','new_file')?><label>Имя <input name="new_file_name" placeholder="notes.txt" required></label><button type="submit">Создать</button></form></details>
<?php if ($dir!==$root): ?><details><summary>Переименовать папку</summary><form method="post" action="files.php"><?=$folderFields.$hidden('act','renamedir')?><label>Новое имя <input name="new_name_dir" required value="<?=$h(basename($dir))?>"></label><button type="submit">Переименовать</button></form></details><?php endif; ?>
</div>
<form method="get" action="files.php" class="module-list-filter"><?=$hidden('dir',sps_admin_media_ref($dir))?>
<label>Поиск<input type="search" name="q" value="<?=$h($q)?>" placeholder="В текущей папке"></label>
<label>Тип<select name="type"><?php foreach (sps_media_view_types() as $key=>$label): ?><option value="<?=$h($key)?>" <?=$options['type']===$key?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<label>Расширение<select name="ext"><option value="">Все</option><?php $extensions=$available['extensions'];if ($options['ext']!=='') $extensions+=[$options['ext']=>0];foreach ($extensions as $ext=>$n): ?><option value="<?=$h($ext)?>" <?=$options['ext']===$ext?'selected':''?>><?=$h('.'.$ext)?> (<?=$n?>)</option><?php endforeach; ?></select></label>
<label>Порядок<select name="order"><?php foreach (sps_media_view_orders() as $key=>$label): ?><option value="<?=$h($key)?>" <?=$options['order']===$key?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<label>На странице<select name="size"><?php foreach ([25,50,100,200] as $n): ?><option value="<?=$n?>" <?=$options['size']===$n?'selected':''?>><?=$n?></option><?php endforeach; ?></select></label>
<button>Показать</button><a href="<?=$h($folderUrl)?>">Сбросить</a></form>
<form id="media-batch" method="post" action="files.php"><?=$folderFields?>
<div class="page-editor-toolbar"><button name="act" value="dell" type="submit" data-confirm-trash>В корзину</button><button name="act" value="chmod" type="submit">Восстановить права чтения</button></div></form>
<p>Папок: <?=$summary['folders']?> · Файлов: <?=$summary['files']?> · Объем файлов: <?=$h(convert_size($summary['bytes']))?>. Страница <?=$page?> из <?=$pages?>.</p>
<table class="tables media-table"><thead><tr><th><input type="checkbox" data-media-select-all aria-label="Выбрать все на странице"></th><th>Имя</th><th>Размер</th><th>Изменено / права</th><th>Действия</th></tr></thead><tbody>
<?php foreach ($list as $item):
    $path=$item['path'];$name=$item['name'];$isDir=$item['directory'];
    $ref=sps_admin_media_ref($path);$url=$isDir?'':sps_admin_media_public_url($path);
    $preview='/vid/media-preview.php?path='.rawurlencode($url);
    ?>
<tr><td><input type="checkbox" form="media-batch" name="obj[]" value="<?=$h($ref)?>" aria-label="<?=$h($name)?>"></td>
<td><div class="sps-catalog-list-entry">
<?php if ($item['image']): ?><img loading="lazy" src="<?=$h($preview)?>" alt="" width="56" height="56">
<?php else: ?><img src="<?=$isDir?'/templates/admin/assets/dir.svg':'/templates/admin/assets/file.svg'?>" alt="" width="36" height="36"><?php endif; ?>
<div><a href="<?=$h($isDir?sps_admin_media_href($path):$preview)?>"<?=$isDir?'':' target="_blank" rel="noopener"'?>><?=$h($name)?></a></div></div></td>
<td><?=$isDir?'—':$h(convert_size($item['size']))?></td>
<td><?=$h(date('d.m.Y H:i',$item['modified']))?><br><small><?=sprintf('%04o',$item['mode'])?></small></td>
<td><?php if (!$isDir): ?><div class="media-row-tools"><button type="button" data-copy-media="<?=$h($url)?>">Копировать ссылку</button>
<?php if (strtolower(pathinfo($name,PATHINFO_EXTENSION))==='txt'): ?><a href="<?=$h(sps_admin_media_href($dir,['act'=>'editor','file'=>$ref]))?>">Редактировать</a><?php endif; ?></div>
<details><summary>Переименовать</summary><form method="post" action="files.php"><?=$folderFields.$hidden('act','renamefile').$hidden('file',$ref)?><input name="new_name_file" aria-label="Новое имя файла" required value="<?=$h($name)?>"><button>Применить</button></form></details>
<?php else: ?><a href="<?=$h(sps_admin_media_href($path))?>">Открыть</a><?php endif; ?></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="5">Подходящих файлов и папок нет.</td></tr><?php endif; ?>
</tbody></table>
<nav class="page-editor-toolbar" aria-label="Страницы списка"><?php if ($page>1): ?><a href="<?=$h(sps_admin_media_href($dir,['q'=>$q,'page'=>$page-1]+$options))?>">Назад</a><?php endif; ?>
<?php if ($page<$pages): ?><a href="<?=$h(sps_admin_media_href($dir,['q'=>$q,'page'=>$page+1]+$options))?>">Дальше</a><?php endif; ?></nav>
<p role="status" data-media-copy-status></p><input type="text" readonly hidden data-media-copy-fallback aria-label="Ссылка для копирования">
<script src="/templates/admin/assets/core/file_manager/resume.js?v=20261126-2" defer></script><script src="/templates/admin/assets/core/file_manager/admin-panel.js?v=1" defer></script>
<?php endif; ?></section>
