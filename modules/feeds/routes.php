<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/system/core/content-feeds.php';
require_once __DIR__.'/rss.php';
require_once __DIR__.'/json.php';

// Module owns the output format. Kernel supplies authorized data in the
// route's guarded snapshot and handles transport of the staged document.
require_once __DIR__.'/document.php';

return [
    '/feeds/block-{id}/rss.xml'=>static fn(array $query,array $params,?PDO $db): array=>mod_feeds__document($params,$db,'rss'),
    '/feeds/block-{id}/feed.json'=>static fn(array $query,array $params,?PDO $db): array=>mod_feeds__document($params,$db,'json')
];
