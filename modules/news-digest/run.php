<?php
require dirname(__DIR__,2).'/system/global.dat';
Module::guardHttp(__FILE__,$status);
require_once __DIR__.'/actions.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if($status!=='admin'){http_response_code(403);exit;}
sps_admin_post();
session_write_close();
try {
    if (isset($_POST['source'])) $result=['added'=>sps_digest_refresh($_POST['source'])];
    elseif (($_POST['phase'] ?? '')==='draft') $result=['title'=>sps_digest_draft_next()];
    else $result=['title'=>sps_digest_score_next()];
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {http_response_code(422);echo json_encode(['error'=>$e->getMessage()],JSON_INVALID_UTF8_SUBSTITUTE);}
