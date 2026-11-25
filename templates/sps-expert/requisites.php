<?php
if (!defined('DR')) {http_response_code(404);exit;}
$details=sps_site_requisites();
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Справка с реквизитами · <?=sps_site_h(sps_text($Config->header))?></title>
<link rel="canonical" href="<?=sps_site_h(sps_origin().sps_site_page_path($page->id).'?view=requisites')?>">
<link rel="stylesheet" href="/templates/sps-expert/compact.css"></head><body class="sps-layout"><?php sps_site_header($page,$Config); ?>
<main class="sps-inner sps-requisites"><?php sps_site_title_band($page,'Справка с реквизитами',[sps_site_page_path($page->id)=>'Контакты']); ?>
<h2><?=sps_site_h(sps_text($Config->header))?></h2><?=$details?>
<dl><?php foreach (['address'=>'Адрес','numberPhone'=>'Телефон','emailAddress'=>'Электронная почта'] as $key=>$label):
    if (trim($Config->{$key} ?? '')==='') continue; ?>
<dt><?=$label?></dt><dd><?=sps_site_h(sps_text($Config->{$key}))?></dd><?php endforeach;?></dl>
<nav><a href="<?=sps_site_h(sps_site_page_path($page->id))?>">Контакты</a> <button type="button" onclick="window.print()">Распечатать или сохранить в PDF</button></nav>
</main><?php sps_site_footer($page); ?></body></html>
