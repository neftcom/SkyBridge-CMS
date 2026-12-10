<?php
// SPDX-License-Identifier: MIT
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
$method=$_SERVER['REQUEST_METHOD']??'';
if (!in_array($method,['GET','HEAD','POST'],true)) {header('Allow: GET, HEAD, POST');http_response_code(405);exit;}
header('Cache-Control: private, no-store');
if (!HTTPS||!sps_admin_transport_allowed(HTTPS,$_SERVER)||!sps_is_admin($Config)||cms_current_origin()!==cms_primary_origin()) {http_response_code(403);exit;}
require_once __DIR__.'/document-prepare-actions.php';
require_once __DIR__.'/document-prepare-view.php';
$notice='';$error='';
if ($method==='POST') sps_admin_post();
try {
    $db=cms_db();$actor=cms_owner_id($db)??0;$offset=cms_document_prepare_view_offset($_GET['offset']??'0');
    if ($method==='POST') {
        try {
            cms_document_prepare_admin_action($db,$actor,$_POST,time());
            $_SESSION['document_prepare_updated']=true;
            header('Location: core.php?view=document_prepare&offset='.$offset,true,303);exit;
        } catch(InvalidArgumentException|DomainException) {
            http_response_code(409);$error=cms_t('document_prepare_action_error');
        } catch(Throwable) {
            http_response_code(503);$error=cms_t('document_prepare_action_error');
            error_log('CMS: document preparation control unavailable');
        }
    }
    $list=cms_document_prepare_list($db,$actor,$offset);
    if ($method==='GET'&&!empty($_SESSION['document_prepare_updated'])) {
        unset($_SESSION['document_prepare_updated']);$notice=cms_t('document_prepare_updated');
    }
    cms_document_prepare_view_render($list,$offset,$notice,$error,bin2hex(random_bytes(16)));
} catch(Throwable $e) {
    http_response_code($e instanceof DomainException?403:503);
    echo '<section class="content"><p role="alert">'.cms_h(cms_t('document_prepare_unavailable')).'</p></section>';
}
