<?php
require dirname(__DIR__).'/system/global.dat';
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');http_response_code(405);exit;}
if ($status!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/core/site-editor/formatting.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
sps_admin_post();
session_write_close();
try {
    $action=$_POST['action'] ?? '';
    if (in_array($action,['translate-label','translate-theme-label'],true)) {
        if (!sps_admin_transport_allowed(HTTPS,$_SERVER)) throw new DomainException(cms_t('request_rejected'));
        require_once DR.'/system/core/site-editor/translate-label.php';
        $targets=null;
        if ($action==='translate-theme-label') {
            require_once DR.'/system/core/theme-contract.php';
            $targets=array_map(static fn($file)=>basename($file,'.txt'),array_slice(cms_theme_locale_files(true),1));
        }
        $result=cms_label_translation($_POST['source']??null,$_POST['source_locale']??null,null,$targets);
        echo json_encode(['translations'=>$result],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);return;
    }
    if ($action==='preview-record') {
        require_once DR.'/system/core/site-editor/preview-record.php';
        $result=sps_preview_from_request($_POST['context'] ?? null,$_POST['data'] ?? null,$_POST['selected'] ?? 0);
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);return;
    }
    $source=$_POST['source'] ?? null;
    if (!is_string($source)) throw new RuntimeException(cms_mt('site-editor','source_empty'));
    if ($action==='suggest') {
        $result=sps_article_suggest($source,$_POST['title'] ?? '',$_POST['kind'] ?? '','cms_article_ai',$_POST['ai_language'] ?? null);
    } elseif (($_POST['action'] ?? '')==='preview') {
        $record=sps_article_from_form($source,['article_layout'=>$_POST['layout'] ?? '']);
        $result=['html'=>sps_article_html($record)];
    } else throw new RuntimeException(cms_t('request_rejected'));
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code($e instanceof SpsDraftConflictException?409:422);
    echo json_encode(['error'=>$e instanceof RuntimeException?$e->getMessage():cms_mt('site-editor','material_process_failed')],JSON_INVALID_UTF8_SUBSTITUTE);
}
