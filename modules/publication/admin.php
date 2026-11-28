<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
$kind=$MODULE??null;
if (!in_array($kind,['newstape','jobs','scientific','events'],true)) {http_response_code(404);return;}
require_once __DIR__.'/admin-editor.php';
sps_admin_publication_screen($kind,$act,$selectedRow??null);
