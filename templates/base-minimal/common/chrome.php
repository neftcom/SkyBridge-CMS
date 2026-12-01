<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once DR.'/system/site-templates.php';
require_once DR.'/system/site-origin.php';
require_once DR.'/system/core/locale.php';
require_once DR.'/system/core/branding.php';
require_once DR.'/system/core/login-policy.php';
function base_minimal_branding(): array {static $model=null;return $model??=cms_branding_public();}
function base_minimal_h($v): string {return cms_h($v);}
function base_minimal_plain($v): string {
    return trim(html_entity_decode(strip_tags((string)$v),ENT_QUOTES|ENT_HTML5,'UTF-8'));
}
function base_minimal_name(object $config): string {
    return base_minimal_plain($config->header ?? '') ?: cms_t('site');
}
function base_minimal_head(object $config,string $title,string $description='',?string $canonical=null,bool $noindex=false): void {
    $h='cms_h';$name=base_minimal_name($config);
    ?><!doctype html><html lang="<?=cms_h(cms_locale())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=$h($title!=='' && $title!==$name?$title.' · '.$name:$name)?></title>
<?php if ($description!==''): ?><meta name="description" content="<?=$h($description)?>"><?php endif; ?>
<?php if ($canonical!==null): ?><link rel="canonical" href="<?=$h($canonical)?>"><?php endif; ?>
<?php if ($noindex): ?><meta name="robots" content="noindex,follow"><?php endif; ?>
<meta name="color-scheme" content="light"><link rel="icon" href="<?=cms_h(base_minimal_branding()['icon_path']?:'/templates/base-minimal/components/icons/site.svg')?>"><link rel="stylesheet" href="/templates/base-minimal/style.css?v=20261201-2"><script src="/templates/base-minimal/author-picker.js" defer></script></head><body class="base-minimal">
<?php
}
function base_minimal_header(object $config,object $page): void {
    ?><a class="base-skip" href="#main"><?=cms_h(cms_tt('base-minimal','skip_to_content'))?></a>
<header class="base-header"><div class="base-frame base-header-inner">
<a class="base-brand" href="<?=cms_h((!empty($GLOBALS['cms_host'])&&empty($GLOBALS['cms_host']['primary'])&&empty($GLOBALS['cms_host']['home_uid'])?cms_primary_origin():'').cms_local_path('/'))?>"><?php if($logo=base_minimal_branding()['logo_path']): ?><img class="base-brand-logo" src="<?=cms_h($logo)?>" alt="" decoding="async"><?php endif; ?><?=cms_h(base_minimal_name($config))?></a>
<nav class="base-nav" aria-label="<?=cms_h(cms_tt('base-minimal','menu'))?>"><ul><?php foreach($page->menuModel($config) as $entry): ?><li><a href="<?=cms_h($entry['href'])?>" <?=$entry['current']?'class="active" aria-current="page"':''?>><?=cms_h($entry['label'])?></a></li><?php endforeach; ?>
<?php if (!Page::exists('search')): ?><li><a href="<?=cms_h(cms_local_path('/search'))?>"<?=$page->id==='search'?' aria-current="page"':''?>><?=cms_h(cms_t('search'))?></a></li><?php endif; ?></ul></nav>
<?php if(cms_login_public_accounts($config)): ?><a href="<?=cms_h(cms_local_path('/account.php'))?>"><?=cms_h(cms_t('account'))?></a><?php endif; ?>
<?=cms_language_switch()?>
</div></header><?php
}
function base_minimal_footer(object $config): void {
    $links=base_minimal_branding()['feeds'];
    if (function_exists('sps_module_data')) foreach (['telegram'=>'Telegram','max'=>'MAX'] as $service=>$label) {
        try {
            require_once DR.'/modules/contact-inbox/public.php';
            $settings=sps_storage_json_read(sps_module_data($service).'/settings.dat');
            $url=sps_contact_public_url($service,$settings['public_url'] ?? '');
            if ($url!=='') $links[$service]=$url;
        } catch (Throwable $e) {}
    }
    ?><footer class="base-footer"><div class="base-frame base-footer-inner"><span>© <?=date('Y')?> <?=cms_h(base_minimal_name($config))?></span>
<nav aria-label="<?=cms_h(cms_t('links'))?>"><a href="<?=cms_h(cms_local_path('/search'))?>"><?=cms_h(cms_t('search'))?></a>
<?php foreach (['rss'=>'RSS','json'=>'JSON','telegram'=>'Telegram','max'=>'MAX'] as $key=>$label): if (!isset($links[$key])) continue; ?><a href="<?=cms_h($links[$key])?>"><?=$label?></a><?php endforeach; ?>
</nav></div></footer></body></html><?php
}
