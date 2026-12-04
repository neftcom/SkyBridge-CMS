<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/sitemap.php';
return ['xml'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor!==null||$db!==cms_db()) throw new DomainException('Invalid sitemap read context.');
    return array_map('cms_sitemap_response',$inputs);
}];
