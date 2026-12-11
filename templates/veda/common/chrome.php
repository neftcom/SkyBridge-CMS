<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once DR.'/system/site-templates.php';
require_once DR.'/system/site-origin.php';
require_once DR.'/system/core/locale.php';
require_once DR.'/system/core/plain-text.php';
require_once DR.'/system/core/navigation-view.php';
require_once DR.'/system/core/branding.php';
require_once DR.'/system/core/login-policy.php';
require_once DR.'/system/core/account-appearance.php';
require_once __DIR__.'/surfaces.php';
require_once dirname(__DIR__).'/site/workspaces.php';
function base_minimal_branding(): array {static $model=null;return $model??=cms_branding_public();}
function base_minimal_h($v): string {return cms_h($v);}
function base_minimal_name(object $config): string {
    return cms_html_plain_text((string)($config->header ?? '')) ?: cms_t('site');
}
function base_minimal_head(object $config,string $title,string $description='',?string $canonical=null,bool $noindex=false): void {
    $h='cms_h';$name=base_minimal_name($config);$appearance=cms_account_appearance_current();
    ?><!doctype html><html lang="<?=cms_h(cms_locale())?>" data-ui-theme="<?=$h($appearance['ui_theme'])?>" data-ui-density="<?=$h($appearance['ui_density'])?>" data-ui-scale="<?=$h($appearance['ui_scale'])?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=$h($title!=='' && $title!==$name?$title.' · '.$name:$name)?></title>
<?php if ($description!==''): ?><meta name="description" content="<?=$h($description)?>"><?php endif; ?>
<?php if ($canonical!==null): ?><link rel="canonical" href="<?=$h($canonical)?>"><?php endif; ?>
<?php if ($noindex): ?><meta name="robots" content="noindex,follow"><?php endif; ?>
<meta name="color-scheme" content="<?=$h($appearance['ui_theme']==='system'?'light dark':$appearance['ui_theme'])?>"><link rel="icon" href="<?=cms_h(base_minimal_branding()['icon_path']?:'/templates/'.basename(dirname(__DIR__)).'/components/icons/site.svg')?>"><link rel="stylesheet" href="/templates/<?=cms_h(basename(dirname(__DIR__)))?>/style.css?v=<?=defined('BUILD_ID')?(int)BUILD_ID:0?>"><script src="/templates/<?=cms_h(basename(dirname(__DIR__)))?>/author-picker.js" defer></script><script src="/templates/<?=cms_h(basename(dirname(__DIR__)))?>/account-menu.js" defer></script><script src="/templates/<?=cms_h(basename(dirname(__DIR__)))?>/surface-tabs.js" defer></script></head><body class="base-minimal">
<?php
}
function base_minimal_header(object $config,object $page,?string &$currentLabel=null,?array $navigation=null,array $surfaces=[],?array $accountTabs=null): void {
    $navigation??=cms_nav_projection($page,$config);
    ?><a class="base-skip" href="#main"><?=cms_h(cms_tt(basename(dirname(__DIR__)),'skip_to_content'))?></a>
<header class="base-header"><div class="base-frame base-header-inner">
<a class="base-brand" href="<?=cms_h((!empty($GLOBALS['cms_host'])&&empty($GLOBALS['cms_host']['primary'])&&empty($GLOBALS['cms_host']['home_uid'])?cms_primary_origin():'').cms_local_path('/'))?>"><?php if($logo=base_minimal_branding()['logo_path']): ?><img class="base-brand-logo" src="<?=cms_h($logo)?>" alt="" decoding="async"><?php endif; ?><?=cms_h(base_minimal_name($config))?></a>
<details class="veda-site-nav"><summary><?=cms_h(cms_tt('veda','menu'))?></summary><div class="veda-site-nav-items"><?=cms_nav_block($page,$config,'gorizont',null,$currentLabel,$navigation['model'])?></div></details>
<div class="base-user-tools"><?=cms_header_search($page,$config,null,$navigation['context'])?><?php base_minimal_account_menu($config,$accountTabs); ?><?=cms_language_switch()?></div>
</div><?php if(!empty($surfaces['header'])): ?><div class="base-frame base-surface-strip"><?php base_minimal_surface_groups($surfaces['header']); ?></div><?php endif; ?></header><?php
}
// The menu uses the identity already authenticated by the common bootstrap.
function base_minimal_account_menu(object $config,?array $accountTabs=null): void {
    $owner=($GLOBALS['status']??'')==='admin';
    $user=$GLOBALS['User']??null;$authorized=$owner||($user->authorized??false);
    if (!$owner&&!cms_login_public_accounts($config)) return;
    $label=cms_t('account');$account=static fn(string $query='')=>cms_h(cms_ui_path('/account.php'.$query));
    ?><details class="base-account" data-account-menu><summary aria-label="<?=cms_h($label)?>" title="<?=cms_h($label)?>"><?php if($authorized): ?><img class="base-account-menu-avatar" src="/account.php?avatar=1" alt="" width="32" height="32"><?php else: ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M4.5 21v-2a7.5 7.5 0 0 1 15 0v2"/></svg><?php endif; ?></summary>
<nav class="base-account-menu" aria-label="<?=cms_h($label)?>">
<?php if($authorized): ?>
<a href="<?=$account('?tab=profile')?>"><?=cms_h(cms_t('account_profile'))?></a>
<a href="<?=$account('?tab=preferences')?>"><?=cms_h(cms_t('settings'))?></a>
<a href="<?=$account('?tab=security')?>"><?=cms_h(cms_t('account_security'))?></a>
<?php if($owner): ?><a href="<?=$account('?tab=chat')?>"><?=cms_h(cms_t('chat'))?></a><?php elseif(cms_db_exists()): ?>
<?php require_once dirname(__DIR__,3).'/system/core/account-links.php';
foreach($accountTabs??cms_account_module_tabs(cms_db(),$user,$config) as $entry): ?>
<a href="<?=cms_h($entry['href'])?>"><?=cms_h($entry['title'])?></a><?php endforeach; endif; ?>
<?php if($owner): ?><a href="/vid/index.php"><?=cms_h(cms_t('account_admin_panel'))?></a><?php endif; ?>
<form method="post" action="<?=cms_h(cms_ui_path($owner?'/vid/out.php':'/account.php'))?>">
<input type="hidden" name="act" value="logout"><input type="hidden" name="csrf" value="<?=cms_h($owner?($_SESSION['csrf']??''):cms_user_csrf())?>">
<button type="submit"><?=cms_h(cms_t('logout'))?></button></form>
<?php else: ?>
<a href="<?=$account()?>"><?=cms_h(cms_t('login'))?></a>
<?php foreach(['register'=>'account_register','reset'=>'account_reset'] as $kind=>$key): if(!cms_account_challenge_allowed($kind,$config)) continue; ?>
<a href="<?=$account('#account-'.$kind)?>"><?=cms_h(cms_t($key))?></a><?php endforeach; ?>
<?php endif; ?>
</nav></details><?php
}
function base_minimal_footer(object $config,array $surfaces=[]): void {
    $links=cms_site_footer_links(base_minimal_branding()['feeds']);
    ?><footer class="base-footer"><div class="base-frame base-footer-inner"><span>© <?=date('Y')?> <?=cms_h(base_minimal_name($config))?></span>
<nav aria-label="<?=cms_h(cms_t('links'))?>"><a href="<?=cms_h(cms_local_path('/search'))?>"><?=cms_h(cms_t('search'))?></a>
<?php foreach (['rss'=>'RSS','json'=>'JSON Feed','telegram'=>'Telegram','max'=>'MAX'] as $key=>$label): if (!isset($links[$key])) continue; ?><a class="cms-channel-link" href="<?=cms_h($links[$key])?>" title="<?=$label?>" aria-label="<?=$label?>"><svg aria-hidden="true" focusable="false" width="21" height="21"><use href="/templates/<?=cms_h(basename(dirname(__DIR__)))?>/components/icons/channels.svg#<?=$key?>"/></svg></a><?php endforeach; ?>
</nav></div><?php if(!empty($surfaces['footer'])): ?><div class="base-frame base-surface-strip"><?php base_minimal_surface_groups($surfaces['footer']); ?></div><?php endif; ?></footer></body></html><?php
}
