<?php
if (!defined('DR')) {http_response_code(404);exit;}
http_response_code(500);
?><!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Шаблон не найден</title></head>
<body><main><h1>Шаблон для вывода страницы не найден</h1><p>Сообщите об ошибке администрации сайта: <strong><?=htmlspecialchars((string)($Config->adminEmail ?? ''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></strong>.</p></main></body></html>
