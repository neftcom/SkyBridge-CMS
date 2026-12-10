<?php
require __DIR__.'/../system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
if (!in_array($_SERVER['REQUEST_METHOD'] ?? '',['GET','HEAD'],true)) {http_response_code(405);exit;}
if (!sps_admin_transport_allowed(HTTPS,$_SERVER)) {http_response_code(403);exit;}
if (array_key_exists('document_page_preview',$_GET)) {
    header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');header('Cross-Origin-Resource-Policy: same-origin');
    try {
        if (!HTTPS||cms_current_origin()!==cms_primary_origin()||!sps_is_admin($Config)) throw new DomainException('Preview denied.');
        require_once DR.'/system/core/site-editor/document-vision.php';
        $db=cms_db();$image=cms_document_vision_preview($db,cms_owner_id($db)??0,cms_current_origin(),
            $_SESSION['document_vision_ticket']??null,$_GET['document_page_preview'],cms_document_vision_current_access(),time());
        session_write_close();
        header('Content-Type: image/png');header('Content-Length: '.strlen($image['bytes']));
        if (($_SERVER['REQUEST_METHOD']??'')==='GET') echo $image['bytes'];
    } catch(Throwable) {http_response_code(404);}
    exit;
}
$path=$_GET['path'] ?? null;
if (!is_string($path) || !str_starts_with($path,'/files/')) {http_response_code(404);exit;}
session_write_close();
require_once DR.'/system/storage/media-http.php';
sps_serve_media(DR,$path,true);
