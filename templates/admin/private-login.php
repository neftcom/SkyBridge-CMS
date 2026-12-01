<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/chrome.php';
?><!doctype html><html lang="<?=cms_h(cms_locale())?>"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="referrer" content="strict-origin">
<meta name="robots" content="noindex,nofollow"><title><?=cms_h(cms_t('j0383'))?></title>
<link rel="stylesheet" href="/templates/admin/assets/style.min.css"><link rel="stylesheet" href="/templates/admin/assets/panel.css"></head>
<body class="sps-panel"><?php sps_panel_login($notice,$entry,$entry.'/recover'); ?></body></html>
