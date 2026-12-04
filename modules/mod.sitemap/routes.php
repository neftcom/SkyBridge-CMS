<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/sitemap.php';
return ['/sitemap.xml'=>static fn(array $query): array=>cms_sitemap_response($query)];
