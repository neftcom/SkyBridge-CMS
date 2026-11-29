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
if ($status === 'admin' && $activ!=='module' && $_SERVER['REQUEST_METHOD'] === 'GET'
    && !in_array($act, ['index','info','cfg','editor','add_block','sorting','pass','search','ai','factor','backups','history','text-files','storage','theme','access','new_link','editor_link','new_blok','editor_blok','audit','trash'],true)
    && !sps_same_origin()) { http_response_code(403); exit(cms_t('request_rejected')); }
?>
<!doctype html><html lang="<?=cms_h(cms_ui_locale())?>" data-fm-locale="<?=cms_h(json_encode(array_map(static fn($key)=>cms_mt('file_manager',$key),array_combine(['pick_image','pick_file','close_dialog','copied','copy_manual','select_items','trash_confirm','pause','size_check','checking_file','login_again','save_failed','bad_response','chunk_unconfirmed','paused','connection_lost','resume_help','current_folder','manage_folder','choose_files','resume_limit','normal_limit','request_limit','find_folder','folder','copy_link','insert_file','empty_folder','link_copy'],['pick_image','pick_file','close_dialog','copied','copy_manual','select_items','trash_confirm','pause','size_check','checking_file','login_again','save_failed','bad_response','chunk_unconfirmed','paused','connection_lost','resume_help','current_folder','manage_folder','choose_files','resume_limit','normal_limit','request_limit','find_folder','folder','copy_link','insert_file','empty_folder','link_copy'])),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))?>"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=cms_h((($activ==='module' && isset(Module::registry()[$MODULE]['title']))?Module::registry()[$MODULE]['title']:cms_t('panel')).' · '.sps_panel_site_name())?></title>
<link rel="icon" type="image/svg+xml" href="/templates/components/icons/site.svg"><link rel="stylesheet" href="/templates/admin/assets/style.min.css?v=20261128-1">
<script src="/templates/admin/assets/slug.js" data-lower="<?=empty($Config->idToLowerCase)?'0':'1'?>" data-space="<?=cms_h($Config->spaceCharacter==='-'?'-':'_')?>"></script>
<?php
if ($status==='admin') {
    echo $ADMIN_HEAD_HTML;
    echo '<script type="module" src="/templates/admin/assets/file-fields.js?v=1"></script>';
}
?>
<link rel="stylesheet" href="/templates/admin/assets/panel.css?v=20261129-2">
</head><body class="sps-panel" id="body" data-upload-enabled="<?=($status==='admin' && cms_file_upload_enabled_for_request())?'1':'0'?>">
<?php
if ($status!=='admin') {
    if ($activ!=='index' && http_response_code()<400) http_response_code(403);
    sps_panel_login($loginNotice ?? '');echo '</body></html>';exit;
}
$panelActive=sps_panel_active($activ,$MODULE ?? null,$_GET['kind'] ?? null,$act);
require DR.'/templates/admin/components/photo-dialog.php';
?>
<a class="skip-nav" href="#main"><?=cms_h(cms_t('content'))?></a>
<header class="panel-top">
<div><a class="panel-brand" href="/" target="_blank" rel="noopener"><?=cms_h(cms_t('site_link'))?> <?=cms_admin_icon('external')?></a> <small>SkyBridge CMS <?=cms_h(VERSION)?></small></div>
<div class="panel-actions"><?=cms_language_switch()?>
<form id="admin-logout" action="out.php" method="post"><?=sps_admin_csrf_input()?><button type="submit"<?=cms_admin_icon_control('logout',cms_t('logout'))?>><?=cms_admin_icon('logout')?></button></form></div>
</header>
<div class="panel-frame"><nav class="panel-nav" aria-label="<?=cms_h(cms_t('panel'))?>">
<?php foreach (sps_panel_links() as $key=>[$title,$href,$icon]): ?>
<a href="<?=cms_h($href)?>" <?=$panelActive===$key?'aria-current="page"':''?>><?=cms_admin_icon($icon)?><?=cms_h($title)?></a>
<?php endforeach;?></nav><main class="panel-main" id="main" tabindex="-1">
<?=sps_panel_context_html(sps_panel_context($activ,$act,$MODULE ?? null,$_GET['kind'] ?? null))?>
