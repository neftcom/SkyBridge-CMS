<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
$kind=$MODULE ?? null;
if (!in_array($kind,['documents','experts','advantages','gratitude'],true)) {http_response_code(404);exit;}
require_once __DIR__.'/admin-catalog-editor.php';
sps_admin_catalog_screen($kind,$act,$selectedRow ?? null);
