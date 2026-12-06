<?php
if (!defined('DR')||($status??'')!=='admin'||($MODULE??'')!=='max'||!Module::enabled('max')) {http_response_code(403);return;}
if(in_array($act,['forum','saveforum'],true)) {require_once __DIR__.'/forum-panel.php';sps_max_forum_panel();return;}
$service='max';
require DR.'/system/messaging/admin-publication.php';
