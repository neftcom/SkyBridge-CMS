<?php
if (!defined('DR')) {http_response_code(404);exit;}
ob_start();
?>
<article class="sps-story<?= $related!==''?' with-related':'' ?><?= $jobTopic!==''?' sps-story-job':'' ?>">
<div class="sps-story-main">
<?php if (trim($date)!==''): ?><p class="sps-date"><?=sps_site_h($date)?></p><?php endif;?>
<?php if ($photo!==''): ?><figure class="sps-story-photo<?= $jobIllustration?' sps-thematic-photo':'' ?>"><img src="<?=sps_site_h(sps_image_variant_url($photo,'large'))?>" alt="" decoding="async"><?php if ($module==='scientific' && in_array($photo,array_column(sps_science_cover_catalog(),'image'),true)): ?><figcaption>Демонстрационная иллюстрация, не результаты исследования.</figcaption><?php endif;?></figure><?php endif;?>
<div class="sps-story-text" data-teaser="<?=sps_site_h($teaser)?>"><?=$body?></div>
<?php if ($video!==''): ?><p><a href="<?=$video?>">Смотреть видео</a></p><?php endif;?>
<?php foreach (array_unique(array_filter(array_map('sps_site_file_url',$files))) as $file):
    $name=rawurldecode(basename(parse_url($file,PHP_URL_PATH) ?? ''));
    $label=$name ?: 'Открыть приложение';
    if (preg_match('/^(?:news|article)_[a-z0-9_]+\.[a-z0-9]+$/iD',$name)) {
        $label=$key==='scientific'?'Полный текст статьи':'Приложение к новости';
        if (preg_match('/^Письмо\s.+?\sот\s+(\d{2}\.\d{2}\.\d{4}\s+№\s*.+)$/uD',sps_text($page->name),$letter))
            $label='Письмо от '.$letter[1];
    }
    $format=strtoupper(pathinfo($name,PATHINFO_EXTENSION));
    if ($format==='' && strtolower($name)==='pdf') {
        $format='PDF';$label='Документ к публикации';
    }
    ?>
<a class="sps-file-link" href="<?=sps_site_h($file)?>"><span><?=sps_site_h($format ?: 'Файл')?></span> <?=sps_site_h($label)?> <small>Открыть ↗</small></a>
<?php endforeach; ?>
<?php if ($source!==''): ?><p><a href="<?=sps_site_h($source)?>"><?=str_starts_with($source,'/files/')?'Документ к публикации':'Источник · '.sps_site_h(parse_url($source,PHP_URL_HOST) ?: 'Открыть')?></a></p><?php endif;?>
<p class="sps-back"><a href="<?=$base?>">← <?=sps_site_h(sps_site_pub_choices()[$key][1])?></a></p>
</div><?=$related?></article>
<?php $html=ob_get_clean();
