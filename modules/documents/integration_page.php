<?php
if (!defined('DR')) {http_response_code(403);exit;}
if (isset($URI[2])) {http_response_code(404);require DR.'/pages/404.html';exit;}
require_once DR.'/modules/sps-expert/sections.php';
$group=$_GET['group'] ?? 'all';
if ($group!=='all' && (!is_string($group) || !isset(sps_site_public_doc_groups()[$group]))) {
    http_response_code(404);require DR.'/pages/404.html';exit;
}
return sps_site_documents($group,true);
