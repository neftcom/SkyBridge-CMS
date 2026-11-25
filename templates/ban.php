<?php
if (!defined('DR')) {http_response_code(404);exit;}
http_response_code(403);
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?><!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Вы заблокированы</title></head>
<body><main><h1>Вы временно заблокированы</h1><h2>Причина блокировки</h2><p><?=nl2br($h(($User->causeBan ?? '') ?: 'Не указано'))?></p>
<p>Осталось <?=$h(human_time(max(0,($User->timeBan ?? 0)-time())))?></p></main></body></html>
