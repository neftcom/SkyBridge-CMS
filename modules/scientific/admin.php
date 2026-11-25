<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once DR.'/modules/publication/admin-editor.php';
sps_admin_publication_screen('scientific',$act,$selectedRow ?? null);
