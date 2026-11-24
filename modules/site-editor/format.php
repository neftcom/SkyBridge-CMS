<?php
require dirname(__DIR__,2).'/system/global.dat';
Module::guardHttp(__FILE__,$status);
require_once __DIR__.'/formatting.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($status!=='admin') {http_response_code(403);exit;}
sps_admin_post();
session_write_close();
try {
    $source=$_POST['source'] ?? null;
    if (!is_string($source)) throw new RuntimeException('Отсутствует текст.');
    if (($_POST['action'] ?? '')==='suggest') {
        $result=sps_article_suggest($source,$_POST['title'] ?? '',$_POST['kind'] ?? '');
    } elseif (($_POST['action'] ?? '')==='preview') {
        $record=sps_article_from_form($source,['article_layout'=>$_POST['layout'] ?? '']);
        $result=['html'=>sps_article_html($record)];
    } else throw new RuntimeException('Неизвестное действие.');
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode(['error'=>$e instanceof RuntimeException?$e->getMessage():'Не удалось обработать материал.'],JSON_INVALID_UTF8_SUBSTITUTE);
}
