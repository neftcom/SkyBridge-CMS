<?php
require dirname(__DIR__).'/system/global.dat';
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');http_response_code(405);exit;}
if ($status!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/editor-drafts.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!sps_same_origin()) {http_response_code(403);exit;}
sps_admin_post();
session_write_close();
try {
    $raw=$_POST['context'] ?? null;
    if (!is_string($raw) || strlen($raw)>2048) throw new InvalidArgumentException(cms_mt('site-editor','unknown_editor'));
    $context=sps_editor_draft_context(json_decode($raw,true,8,JSON_THROW_ON_ERROR));
    $action=$_POST['action'] ?? '';
    if ($action==='read') $result=sps_editor_draft_read($context);
    elseif ($action==='save') {
        $raw=$_POST['data'] ?? null;
        if (!is_string($raw) || strlen($raw)>12500000) throw new InvalidArgumentException(cms_mt('site-editor','draft_rejected'));
        if ($context['kind']==='material') sps_editor_material_draft_base(cms_db(),$context);
        $result=sps_editor_draft_put($context,json_decode($raw,true,32,JSON_THROW_ON_ERROR),$_POST['revision'] ?? null);
    } elseif ($action==='discard') {
        sps_editor_draft_drop($context,$_POST['revision'] ?? null);$result=['revision'=>''];
    } else throw new InvalidArgumentException(cms_t('request_rejected'));
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    http_response_code($error instanceof SpsDraftConflictException?409:422);
    echo json_encode(['error'=>$error instanceof RuntimeException || $error instanceof InvalidArgumentException?$error->getMessage():cms_mt('site-editor','draft_process_failed')],JSON_INVALID_UTF8_SUBSTITUTE);
}
