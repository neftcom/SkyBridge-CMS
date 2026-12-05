<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/sitemap.php';
return ['/sitemap.xml'=>static fn(array $query): array=>cms_sitemap_response($query),
    '/{key}.txt'=>static function(array $query,array $params,?PDO $db): array {
        require_once __DIR__.'/indexnow.php';
        return mod_sitemap__indexnow_key_response($db,cms_current_origin(),$params['key']);
    }];
