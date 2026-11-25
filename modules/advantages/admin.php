<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/admin-catalog-editor.php';
sps_admin_catalog_screen('advantages',$act,$selectedRow ?? null);
