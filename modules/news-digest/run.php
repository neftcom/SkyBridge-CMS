<?php
require dirname(__DIR__,2).'/system/global.dat';
Module::guardHttp(__FILE__,$status);
require_once __DIR__.'/actions.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if($status!=='admin'){http_response_code(403);exit;}
sps_admin_post();
session_write_close();
try {
    $phase=$_POST['phase'] ?? '';
    $target=$_POST['target'] ?? null;
    if ($target!==null && (!is_string($target) || !preg_match('/^[a-f0-9]{64}$/D',$target)))
        throw new InvalidArgumentException('Неизвестный материал.');
    if ($phase==='probe') $result=sps_digest_probe_source($_POST['source'] ?? null);
    elseif ($phase==='scan') $result=sps_digest_scan_source($_POST['source'] ?? null,sps_digest_scan_limit($_POST['limit'] ?? null));
    elseif ($phase==='scan-telegram') $result=sps_digest_scan_telegram(sps_digest_scan_limit($_POST['limit'] ?? null));
    elseif ($phase==='item-status' && $target!==null) $result=sps_digest_scan_item_status($target);
    elseif (isset($_POST['source'])) $result=sps_digest_scan_source($_POST['source'],null);
    elseif ($phase==='draft') $result=['title'=>sps_digest_draft_next(null,$target)];
    else $result=['title'=>sps_digest_score_next(null,$target)];
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {http_response_code(422);echo json_encode(['error'=>$e->getMessage()],JSON_INVALID_UTF8_SUBSTITUTE);}
