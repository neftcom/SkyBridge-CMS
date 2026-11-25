<?php
// Compatibility for bookmarks created before merging the two trash views.
require '../system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
if (!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true)) {http_response_code(405);exit('Обновите страницу корзины.');}
header('Location: files.php?act=trash',true,303);
exit;
