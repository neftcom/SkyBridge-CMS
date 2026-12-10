<?php
// SPDX-License-Identifier: MIT
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
if (!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);exit;}
header('Cache-Control: private, no-store');
if (!HTTPS||!sps_admin_transport_allowed(HTTPS,$_SERVER)||!sps_is_admin($Config)||cms_current_origin()!==cms_primary_origin()) {http_response_code(403);exit;}
require_once __DIR__.'/document-prepare-job.php';
require_once __DIR__.'/document-prepare-view.php';
try {
    $db=cms_db();$offset=cms_document_prepare_view_offset($_GET['offset']??'0');
    $list=cms_document_prepare_list($db,cms_owner_id($db)??0,$offset);
    cms_document_prepare_view_render($list,$offset);
} catch(Throwable $e) {
    http_response_code($e instanceof DomainException?403:503);
    echo '<section class="content"><p role="alert">'.cms_h(cms_t('document_prepare_unavailable')).'</p></section>';
}
