<?php
if (!defined('DR')) {http_response_code(403);exit;}
require_once dirname(__DIR__).'/publication/public-pages.php';
return sps_publication_page($page,$URI,$MODULE_URI);
