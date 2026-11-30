<?php require_once __DIR__.'/field-control.php'; ?>
<!doctype html><html lang="<?=cms_h(cms_ui_locale())?>" data-fm-locale="<?=cms_client_locale('file_manager')?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=cms_h(cms_t('site_files'))?></title>
<link rel="stylesheet" href="/templates/admin/assets/panel.css?v=18">
<body class="sps-picker" data-target="<?=cms_h($target)?>" data-field="<?=cms_h($field ?? '')?>">
<nav aria-label="<?=cms_h(cms_mt('file_manager','current_folder'))?>"><a href="<?=cms_h(picker_url(''))?>"><?=cms_h(cms_t('files'))?></a>
<?php $parts=[]; foreach (array_filter(explode('/',$folder),'strlen') as $segment): $parts[]=$segment; ?>
 / <a href="<?=cms_h(picker_url(implode('/',$parts)))?>"><?=cms_h($segment)?></a>
<?php endforeach; ?>
<?php if ($target==='browse'): ?> · <a href="<?=cms_h($manageUrl)?>" target="_blank" rel="noopener"><?=cms_h(cms_mt('file_manager','manage_folder'))?></a><?php endif; ?></nav>
<?php if ($upload['allowed']): ?><form data-resume-folder="<?=cms_h($folder)?>" data-block="<?=cms_h($upload['block'])?>" data-limit="<?=cms_h($upload['limit'])?>" action="<?=cms_h(picker_url($folder))?>" method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?=cms_h($upload['csrf'])?>">
<?=cms_file_input(['name'=>'userfile[]','required'=>true,'multiple'=>true,'label'=>cms_mt('file_manager','choose_files')])?>
<button><?=cms_h(cms_t('upload'))?></button><small><?=cms_h(cms_mt('file_manager','resume_limit'))?> <?=cms_h($upload['limit_label'])?>. <?php if ($upload['per_file']): ?><?=cms_h(cms_mt('file_manager','normal_limit'))?> <?=cms_h($upload['per_file'])?>. <?php endif; if ($upload['per_batch']): ?><?=cms_h(cms_mt('file_manager','request_limit'))?> <?=cms_h($upload['per_batch'])?>.<?php endif; ?></small></form><?php else: ?><p><?=cms_h(cms_t('upload_disabled'))?></p><?php endif; ?>
<?php foreach ($notices as $notice): ?><p role="status"><?=cms_h($notice)?></p><?php endforeach; ?>
<input id="filter" type="search" aria-label="<?=cms_h(cms_mt('file_manager','find_folder'))?>" placeholder="<?=cms_h(cms_mt('file_manager','find_folder'))?>">
<ul id="entries">
<?php foreach ($dirs as $name): ?><li data-name="<?=cms_h($name)?>"><img src="/templates/admin/assets/dir.svg" alt="<?=cms_h(cms_mt('file_manager','folder'))?>"><a href="<?=cms_h(picker_url(ltrim($folder.'/'.$name,'/')))?>"><?=cms_h($name)?></a></li><?php endforeach; ?>
<?php foreach ($files as $item): ['name'=>$name,'image'=>$image,'url'=>$url,'preview'=>$preview,'size'=>$size]=$item; ?>
<li data-name="<?=cms_h($name)?>"><img loading="lazy" src="<?=cms_h($image?$preview:'/templates/admin/assets/file.svg')?>" alt="">
<span><a target="_blank" rel="noopener" href="<?=cms_h($preview)?>"><?=cms_h($name)?></a><br><small><?=cms_h($size)?></small></span>
<button type="button" data-file="<?=cms_h($url)?>" data-name="<?=cms_h($name)?>"><?=cms_h(cms_mt('file_manager',$target==='browse'?'copy_link':'insert_file'))?></button></li>
<?php endforeach; ?></ul>
<p id="empty" <?=($dirs||$files)?'hidden':''?>><?=cms_h(cms_mt('file_manager','empty_folder'))?></p>
<p id="notice" role="status"></p><input id="manual" aria-label="<?=cms_h(cms_mt('file_manager','link_copy'))?>" readonly hidden>
<script src="/templates/admin/assets/core/file_manager/resume.js?v=20261126-2" defer></script><script src="/templates/admin/assets/core/file_manager/picker.js?v=2"></script></body></html>
