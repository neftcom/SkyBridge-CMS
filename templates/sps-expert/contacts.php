<?php
if (!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/templates/sps-expert/chrome.php';
require_once DR.'/modules/sps-expert/sections.php';
require_once DR.'/modules/contact-inbox/public.php';
require_once DR.'/system/contact-topics.php';
if (($_GET['view'] ?? '')==='requisites') {
    header('Location: '.sps_site_page_path($page->id).'#requisites',true,301);
    return;
}
$record=sps_article_read(sps_data_root().'/pages/page_'.$page->id.'.dat');
$tabs=sps_site_tabs($page->id,$record);
$active=sps_site_selected_tab($tabs);
if ($tabs && !$active) {http_response_code(404);require DR.'/templates/404.html';return;}
$canonical=sps_origin().sps_site_page_path($page->id);
$title=sps_text($page->title ?: $page->name);
if ($active && $active['id']!==$tabs[0]['id']) {
    $canonical.='?tab='.rawurlencode($active['id']);
    $title=$active['title'].' · '.$title;
}
$head=preg_replace('~<link\s+rel="canonical"[^>]*>~i','',$page->headhtml ?? '');
$topics=sps_contact_topics();
$channels=sps_contact_channels(sps_contact_public_settings());
foreach (['laboratory','expertise'] as $section) if (!sps_site_page_public($section)) unset($topics[$section]);
$topic=$_GET['topic'] ?? '';
if (!is_string($topic) || !isset($topics[$topic])) $topic='consultation';
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=sps_site_h($title)?></title>
<meta name="description" content="<?=sps_site_h(sps_text($page->description))?>">
<link rel="canonical" href="<?=sps_site_h($canonical)?>"><?=sps_site_favicon_links($Config)?>
<?php echo $Config->metaY; echo $head; sps_site_head_assets(); echo $Config->blockUp; ?></head><body class="sps-layout">
<?php sps_site_header($page,$Config); ?><main class="sps-inner"><?php sps_site_title_band($page,'Контакты'); ?>
<div class="sps-contact-grid"><section><h2><?=sps_site_h(sps_text($Config->header))?></h2>
<p><?=sps_site_h(sps_text($Config->address))?></p>
<p><a href="tel:<?=sps_site_h(preg_replace('/[^+0-9]/','',$Config->numberPhone))?>"><?=sps_site_h($Config->numberPhone)?></a><br>
<a href="mailto:<?=sps_site_h($Config->emailAddress)?>"><?=sps_site_h($Config->emailAddress)?></a></p>
<?=sps_contact_public_links()?>
<?php if ($active) echo sps_site_tab_panel($page->id,$tabs,$active,$page->content);
else echo sps_site_render_blocks($record['page_blocks'] ?? [],$record['source_html']); ?>
<?php
$details=$active?'':sps_competence_public_html(sps_article_html($record));
$requisites=sps_site_requisites();
$attachment=sps_public_media_file(sps_site_picks()['requisites_file'] ?? '',['pdf','png','jpg','jpeg','webp']);
?>
<details id="requisites" class="sps-contact-requisites"><summary>Реквизиты</summary>
    <div class="sps-prose" data-copy-requisites>
        <div data-requisite-fields>
            <p data-requisite-name><strong><?=sps_site_h(sps_text($Config->header ?? ''))?></strong></p>
            <?=$requisites?>
            <dl><?php foreach (['address'=>'Адрес','numberPhone'=>'Телефон','emailAddress'=>'Электронная почта'] as $key=>$label):
                if (trim($Config->{$key} ?? '')==='') continue; ?>
                <dt><?=$label?></dt><dd><?=sps_site_h(sps_text($Config->{$key}))?></dd>
            <?php endforeach;?></dl>
        </div>
        <?=$details?>
        <?php if ($attachment): ?><p><a data-copy-document href="<?=sps_site_h($attachment)?>">Файл с реквизитами</a></p><?php endif;?>
    </div>
</details>
<?php if (trim($Config->mapsAPI ?? '')!==''): ?><details class="sps-map"><summary>Показать на карте</summary><?= $Config->mapsAPI ?></details><?php endif; ?></section>
<form class="sps-contact-form" method="post" action="/modules/sps-expert.contacts/send.php">
<input type="hidden" name="browser_form" value="1"><h2>Написать нам</h2><label>Тема обращения<select name="topic"><?php foreach ($topics as $k=>$v):?>
<option value="<?=$k?>" <?=$k===$topic?'selected':''?>><?=sps_site_h($v)?></option><?php endforeach;?></select></label>
<label>Канал обращения<select name="channel" required><?php foreach ($channels as $key=>$label): ?><option value="<?=sps_site_h($key)?>"><?=sps_site_h($label)?></option><?php endforeach; ?></select></label>
<label>Имя<input name="your_name" autocomplete="name" required maxlength="120"></label>
<label>Электронная почта<input type="email" name="your_email" autocomplete="email" required maxlength="254"></label>
<label>Телефон<input type="tel" name="your_number" autocomplete="tel" required maxlength="40"></label>
<label>Сообщение<textarea name="your_comment" rows="3" required maxlength="32000"></textarea></label>
<p>Отправляя сообщение, вы соглашаетесь с <a href="/fz152">условиями обработки персональных данных</a>.</p>
<button type="submit" class="sps-button" <?=!$channels?'disabled':''?>>Отправить</button> <output aria-live="polite" data-messages="<?=sps_site_h(json_encode(sps_contact_messages(),JSON_UNESCAPED_UNICODE))?>"></output></form>
</div></main><?php sps_site_footer($page);$page->get_endhtml();echo $Config->blockDown; ?>
<script src="/templates/sps-expert/contact-form.js?v=20261126-2" defer></script></body></html>
