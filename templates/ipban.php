<?php
if (!defined('DR')) {http_response_code(404);exit;}
http_response_code(403);
?><!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Ваш IP заблокирован</title></head>
<body><main><h1>Ваш IP заблокирован</h1><p>Доступ с этого IP ограничен.</p><p>Если произошла ошибка, свяжитесь с администратором сайта: <strong><?=htmlspecialchars((string)($Config->adminEmail ?? ''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></strong>.</p></main></body></html>
