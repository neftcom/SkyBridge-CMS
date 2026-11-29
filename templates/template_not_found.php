<?php
if (!defined('DR')) {http_response_code(404);exit;}
http_response_code(500);
$errorLocale=cms_locale();$errorLabel=static fn($key)=>cms_h(cms_t($key,$errorLocale));
?><!doctype html>
<html lang="<?=cms_h($errorLocale)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=$errorLabel('theme_missing')?></title></head>
<body><main><h1><?=$errorLabel('theme_missing_notice')?></h1><p><?=$errorLabel('contact_admin_error')?> <strong><?=htmlspecialchars((string)($Config->adminEmail ?? ''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></strong>.</p></main></body></html>
