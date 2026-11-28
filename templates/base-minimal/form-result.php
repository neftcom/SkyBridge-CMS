<?php if (!defined('DR')) {http_response_code(404);exit;} ?>
<!doctype html><html lang="<?=cms_h(cms_locale())?>"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?=cms_h(cms_t('message'))?></title><link rel="icon" href="/templates/components/icons/site.svg">
<link rel="stylesheet" href="/templates/base-minimal/style.css?v=2"></head><body class="base-minimal">
<main class="base-frame base-main" id="main"><h1><?=cms_h($message)?></h1>
<p><a href="<?=cms_h(cms_local_path($back))?>"><?=cms_h(cms_t('previous'))?></a></p></main></body></html>
