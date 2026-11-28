<?php
if (!defined('DR')) {http_response_code(404);exit;}
ob_start();?>
<article class="base-story">
<?php if (trim($date)!==''): ?><p class="sps-date"><?=sps_site_h($date)?></p><?php endif; ?>
<div class="base-prose"><?=$body?></div>
<?php if ($video!==''): ?><p><a href="<?=sps_site_h($video)?>">Смотреть видео</a></p><?php endif; ?>
<?php $attachments=array_unique(array_filter(array_map('sps_site_file_url',$files))); if ($attachments): ?>
<section><h2>Приложения</h2><ul><?php foreach ($attachments as $file): ?>
<li><a href="<?=sps_site_h($file)?>"><?=sps_site_h(rawurldecode(basename(parse_url($file,PHP_URL_PATH) ?? '')) ?: 'Открыть файл')?></a></li>
<?php endforeach; ?></ul></section><?php endif; ?>
<?php if ($source!==''): ?><p><a href="<?=sps_site_h($source)?>">Источник</a></p><?php endif; ?>
<p><a href="<?=sps_site_h($base)?>">← К списку материалов</a></p>
<?=$related?></article>
<?php $html=ob_get_clean();
