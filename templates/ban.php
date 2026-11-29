<?php
if (!defined('DR')) {http_response_code(404);exit;}
http_response_code(403);
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$errorLocale=cms_locale();$errorLabel=static fn($key)=>cms_h(cms_t($key,$errorLocale));
?><!doctype html>
<html lang="<?=cms_h($errorLocale)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=$errorLabel('ban_title')?></title></head>
<body><main><h1><?=$errorLabel('ban_temporary')?></h1><h2><?=$errorLabel('ban_reason')?></h2><p><?=nl2br($h(($User->causeBan ?? '') ?: cms_t('ban_unspecified',$errorLocale)))?></p>
<p><?=$errorLabel('ban_remaining')?> <?=$h(human_time(max(0,($User->timeBan ?? 0)-time()),$errorLocale))?></p></main></body></html>
