<?php
if (!defined('DR')||($status??'')!=='admin'||($MODULE??'')!=='max'||!Module::enabled('max')) {http_response_code(403);return;}
$service='max';
require DR.'/system/messaging/admin-publication.php';
