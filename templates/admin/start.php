<?php
if (!defined('DR')) {http_response_code(404);exit;}
foreach (['Cache-Control: private, no-store','Content-Type: text/html; charset=utf-8'] as $responseHeader) header($responseHeader);
$activ = basename(SELF, '.php');
require_once DR.'/system/core/login-policy.php';
if ($status!=='admin'&&cms_owner_row()!==null) {
    if (cms_login_owner_public($Config)) {http_response_code(403);exit;}
    if (!cms_login_owner_entry_allowed('direct',$Config)) {http_response_code(404);exit;}
}
require_once __DIR__.'/chrome.php';
require_once DR.'/system/core/file-policy.php';
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
require_once DR.'/system/core/browser-security.php';
if ($status==='admin') cms_browser_security_observe('admin');
if ($status === 'admin' && $activ!=='module' && $_SERVER['REQUEST_METHOD'] === 'GET'
    && !in_array($act, ['index','info','cfg','editor','add_block','sorting','pass','search','ai','factor','backups','history','text-files','storage','theme','access','new_link','editor_link','new_blok','editor_blok','audit','trash'],true)
    && !sps_same_origin()) { http_response_code(403); exit(cms_t('request_rejected')); }
?>
<!doctype html><html lang="<?=cms_h(cms_ui_locale())?>" data-fm-locale="<?=cms_client_locale('file_manager')?>" data-digest-locale="<?=cms_client_locale('news-digest')?>" data-editor-locale="<?=cms_client_locale('site-editor',['close'=>cms_mt('file_manager','close_dialog')])?>"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=cms_h((($activ==='module' && isset(Module::registry()[$MODULE]['title']))?Module::registry()[$MODULE]['title']:cms_t('panel')).' · '.sps_panel_site_name())?></title>
<link rel="icon" type="image/svg+xml" href="/templates/base-minimal/components/icons/site.svg"><link rel="stylesheet" href="/templates/admin/assets/style.min.css?v=20261128-1">
<script src="/templates/admin/assets/slug.js" data-lower="<?=empty($Config->idToLowerCase)?'0':'1'?>" data-space="<?=cms_h($Config->spaceCharacter==='-'?'-':'_')?>"></script>
<?php
if ($status==='admin') {
    echo $ADMIN_HEAD_HTML;
    echo '<script type="module" src="/templates/admin/assets/file-fields.js?v=2"></script><script type="module" src="/templates/admin/assets/workspace.js?v=2"></script><script type="module" src="/templates/admin/assets/disclosures.js?v=1"></script><script type="module" src="/templates/admin/assets/copy-address.js?v=1"></script>';
}
?>
<link rel="stylesheet" href="/templates/admin/assets/panel.css?v=20261204-code1">
</head><body class="sps-panel" id="body" data-upload-enabled="<?=($status==='admin' && cms_file_upload_enabled_for_request())?'1':'0'?>">
<?php
if ($status!=='admin') {
    if ($activ!=='index' && http_response_code()<400) http_response_code(403);
    sps_panel_login($loginNotice ?? '');echo '</body></html>';exit;
}
$panelActive=sps_panel_active($activ,$MODULE ?? null,$_GET['kind'] ?? null,$act);
$panelContext=sps_panel_context($activ,$act,$MODULE ?? null,$_GET['kind'] ?? null);
$scopedNavigation=$activ==='bloks'&&isset($vm['panel_section']);
$panelLayout=sps_panel_layout($panelActive,$panelContext,$activ==='core'?($vm['structures']??null):null,
    $activ==='core'||$scopedNavigation?($vm['panel_section']??null):null,$scopedNavigation?'navigation':($activ==='core'?($vm['view']??null):null));
$panelAreas=sps_panel_links();
$contextTitle=$panelLayout['context']['title']??null;
$panelLayout['context']['compact_title']=$contextTitle!==null&&in_array($contextTitle,[
    $panelAreas[$panelActive][0]??null,
    $panelLayout['children'][$panelLayout['current']][0]??null,
    $panelLayout['routes'][$panelLayout['routeActive']][0]??null,
    $panelLayout['context']['tabs'][$panelLayout['context']['active']??''][0]??null
],true);
if ($activ==='core'&&isset($vm['structures'])) $vm['structure_tabs_in_chrome']=true;
require DR.'/templates/base-minimal/components/photo-dialog.php';
?>
<a class="skip-nav" href="#main"><?=cms_h(cms_t('content'))?></a>
<header class="panel-top">
<div class="panel-identity"><img src="/templates/base-minimal/components/icons/site.svg" alt="" width="30" height="30"><div class="panel-identity-text"><a class="panel-identity-name" href="index.php"><?=cms_h(sps_panel_site_name())?></a><small>SkyBridge CMS <?=cms_h(VERSION)?> · <?=cms_h(BUILD_ID)?></small></div></div>
<div class="panel-actions"><a class="panel-site-link" aria-label="<?=cms_h(cms_t('site_link'))?>" href="/" target="_blank" rel="noopener"><?=cms_admin_icon('external')?><span><?=cms_h(cms_t('site_link'))?></span></a><?=cms_language_switch()?>
<form id="admin-logout" action="out.php" method="post"><?=sps_admin_csrf_input()?><button type="submit"<?=cms_admin_icon_control('logout',cms_t('logout'))?>><?=cms_admin_icon('logout')?></button></form></div>
</header>
<div class="panel-frame"><?php require __DIR__.'/components/panel-navigation.php'; ?><main class="panel-main" id="main" tabindex="-1">
<?=sps_panel_context_html($panelLayout['context'])?>
