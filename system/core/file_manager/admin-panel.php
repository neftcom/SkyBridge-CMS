<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
$root=sps_media_root();$relative=ltrim(substr($dir,strlen($root)),'/');
$hidden=static fn($name,$value)=>'<input type="hidden" name="'.cms_h($name).'" value="'.cms_h($value).'">';
$folderFields=sps_admin_csrf_input().$hidden('dir',sps_admin_media_ref($dir));
$folderUrl=sps_admin_media_href($dir);
?>
<section class="content sps-media-panel">
<nav class="media-breadcrumbs" aria-label="<?=cms_h(cms_mt('file_manager','folders_site'))?>"><a href="files.php"><?=cms_h(cms_t('files'))?></a>
<?php $parent=$root;foreach (array_filter(explode('/',$relative),'strlen') as $segment): $parent.='/'.$segment; ?>
<span aria-hidden="true">/</span><a href="<?=$h(sps_admin_media_href($parent))?>"><?=$h($segment)?></a>
<?php endforeach; ?></nav>
<?php if ($act==='editor' && $file!==null):
    try {$text=sps_admin_media_text($file);} catch(Throwable $error) {http_response_code(409);echo '<p role="alert">'.$h($error->getMessage()).'</p>';$text=null;}
    if ($text!==null): ?>
<h2><?=$h(basename($file))?></h2>
<?php if (!$text['writable']): ?><p role="alert"><?=cms_h(cms_mt('file_manager','read_only'))?></p><?php endif; ?>
<form method="post" action="files.php" data-sps-catalog-editor>
<?=$folderFields.$hidden('act','save_file').$hidden('file',sps_admin_media_ref($file)).$hidden('file_revision',$text['revision'])?>
<div class="page-editor-toolbar"><button type="submit"<?=$text['writable']?'':' disabled'?>><?=cms_h(cms_t('save'))?></button><a href="<?=$h($folderUrl)?>"><?=cms_h(cms_mt('file_manager','back_folder'))?></a></div>
<label><?=cms_h(cms_mt('file_manager','utf8_text'))?><textarea name="editor" rows="24" class="media-text-editor" spellcheck="false"<?=$text['writable']?'':' readonly'?>><?="\n".$h($text['body'])?></textarea></label>
</form>
<?php endif; if ($failed && $savedText!==null): ?><details open><summary><?=cms_h(cms_mt('file_manager','unsaved_edits'))?></summary><p><?=cms_h(cms_mt('file_manager','copy_edits'))?></p><textarea class="media-text-editor" rows="10" readonly><?="\n".$h($savedText)?></textarea></details><?php endif; ?>
<p><a href="<?=$h($folderUrl)?>"><?=cms_h(cms_mt('file_manager','back_files'))?></a></p>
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
<?php if (cms_file_upload_enabled_for_request()): ?><details><summary><?=cms_h(cms_t('file_upload'))?></summary><form method="post" action="files.php" enctype="multipart/form-data" data-resume-folder="<?=$h($relative)?>" data-block="<?=sps_resume_block_size()?>" data-limit="<?=sps_media_total_limit()?>">
<?=$folderFields.$hidden('act','upload')?><input type="file" name="userfile[]" multiple required aria-label="<?=cms_h(cms_mt('file_manager','choose_files'))?>"><button type="submit"><?=cms_h(cms_t('upload'))?></button>
<small><?=cms_h(cms_mt('file_manager','resume_limit'))?> <?=$h(convert_size(sps_media_total_limit()))?></small></form></details><?php endif; ?>
<details><summary><?=cms_h(cms_mt('file_manager','create_folder'))?></summary><form method="post" action="files.php"><?=$folderFields.$hidden('act','new_dir')?><label><?=cms_h(cms_t('name'))?> <input name="new_dir_name" required></label><button type="submit"><?=cms_h(cms_t('structure_create'))?></button></form></details>
<details><summary><?=cms_h(cms_mt('file_manager','create_txt'))?></summary><form method="post" action="files.php"><?=$folderFields.$hidden('act','new_file')?><label><?=cms_h(cms_t('name'))?> <input name="new_file_name" placeholder="notes.txt" required></label><button type="submit"><?=cms_h(cms_t('structure_create'))?></button></form></details>
<?php if ($dir!==$root): ?><details><summary><?=cms_h(cms_mt('file_manager','rename_folder'))?></summary><form method="post" action="files.php"><?=$folderFields.$hidden('act','renamedir')?><label><?=cms_h(cms_mt('file_manager','new_name'))?> <input name="new_name_dir" required value="<?=$h(basename($dir))?>"></label><button type="submit"><?=cms_h(cms_mt('file_manager','rename'))?></button></form></details><?php endif; ?>
</div>
<form method="get" action="files.php" class="module-list-filter"><?=$hidden('dir',sps_admin_media_ref($dir))?>
<label><?=cms_h(cms_t('search'))?><input type="search" name="q" value="<?=$h($q)?>" placeholder="<?=cms_h(cms_mt('file_manager','find_folder'))?>"></label>
<label><?=cms_h(cms_mt('file_manager','type'))?><select name="type"><?php foreach (sps_media_view_types() as $key=>$label): ?><option value="<?=$h($key)?>" <?=$options['type']===$key?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<label><?=cms_h(cms_mt('file_manager','extension'))?><select name="ext"><option value=""><?=cms_h(cms_t('all'))?></option><?php $extensions=$available['extensions'];if ($options['ext']!=='') $extensions+=[$options['ext']=>0];foreach ($extensions as $ext=>$n): ?><option value="<?=$h($ext)?>" <?=$options['ext']===$ext?'selected':''?>><?=$h('.'.$ext)?> (<?=$n?>)</option><?php endforeach; ?></select></label>
<label><?=cms_h(cms_t('position'))?><select name="order"><?php foreach (sps_media_view_orders() as $key=>$label): ?><option value="<?=$h($key)?>" <?=$options['order']===$key?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<label><?=cms_h(cms_mt('file_manager','per_page'))?><select name="size"><?php foreach ([25,50,100,200] as $n): ?><option value="<?=$n?>" <?=$options['size']===$n?'selected':''?>><?=$n?></option><?php endforeach; ?></select></label>
<button><?=cms_h(cms_mt('file_manager','show'))?></button><a href="<?=$h($folderUrl)?>"><?=cms_h(cms_t('material_filter_reset'))?></a></form>
<form id="media-batch" method="post" action="files.php"><?=$folderFields?>
<div class="page-editor-toolbar"><button name="act" value="dell" type="submit" data-confirm-trash><?=cms_h(cms_mt('file_manager','move_trash'))?></button><button name="act" value="chmod" type="submit"><?=cms_h(cms_mt('file_manager','restore_permissions'))?></button></div></form>
<p><?=cms_h(sprintf(cms_mt('file_manager','listing_summary'),$summary['folders'],$summary['files'],convert_size($summary['bytes']),$page,$pages))?></p>
<table class="tables media-table"><thead><tr><th><input type="checkbox" data-media-select-all aria-label="<?=cms_h(cms_mt('file_manager','select_page'))?>"></th><th><?=cms_h(cms_t('name'))?></th><th><?=cms_h(cms_t('component_size'))?></th><th><?=cms_h(cms_mt('file_manager','modified_mode'))?></th><th><?=cms_h(cms_t('structure_actions'))?></th></tr></thead><tbody>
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
<td><?php if (!$isDir): ?><div class="media-row-tools"><button type="button" data-copy-media="<?=$h($url)?>"><?=cms_h(cms_mt('file_manager','copy_link'))?></button>
<?php if (strtolower(pathinfo($name,PATHINFO_EXTENSION))==='txt'): ?><a href="<?=$h(sps_admin_media_href($dir,['act'=>'editor','file'=>$ref]))?>"><?=cms_h(cms_t('edit'))?></a><?php endif; ?></div>
<details><summary><?=cms_h(cms_mt('file_manager','rename'))?></summary><form method="post" action="files.php"><?=$folderFields.$hidden('act','renamefile').$hidden('file',$ref)?><input name="new_name_file" aria-label="<?=cms_h(cms_mt('file_manager','new_file_name'))?>" required value="<?=$h($name)?>"><button><?=cms_h(cms_t('material_filter_apply'))?></button></form></details>
<?php else: ?><a href="<?=$h(sps_admin_media_href($path))?>"><?=cms_h(cms_t('component_value_open'))?></a><?php endif; ?></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="5"><?=cms_h(cms_mt('file_manager','empty_folder'))?></td></tr><?php endif; ?>
</tbody></table>
<nav class="page-editor-toolbar" aria-label="<?=cms_h(cms_mt('file_manager','pagination'))?>"><?php if ($page>1): ?><a href="<?=$h(sps_admin_media_href($dir,['q'=>$q,'page'=>$page-1]+$options))?>"><?=cms_h(cms_t('previous'))?></a><?php endif; ?>
<?php if ($page<$pages): ?><a href="<?=$h(sps_admin_media_href($dir,['q'=>$q,'page'=>$page+1]+$options))?>"><?=cms_h(cms_t('next'))?></a><?php endif; ?></nav>
<p role="status" data-media-copy-status></p><input type="text" readonly hidden data-media-copy-fallback aria-label="<?=cms_h(cms_mt('file_manager','link_copy'))?>">
<script src="/templates/admin/assets/core/file_manager/resume.js?v=20261126-2" defer></script><script src="/templates/admin/assets/core/file_manager/admin-panel.js?v=1" defer></script>
<?php endif; ?></section>
