<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/sitemap.php';
return ['xml'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor!==null||$db!==cms_db()) throw new DomainException('Invalid sitemap read context.');
    return array_map('cms_sitemap_response',$inputs);
},'links'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor!==null||$db!==cms_db()) throw new DomainException('Invalid sitemap read context.');
    $item=['label'=>cms_mt('sitemap','title'),'value'=>'','href'=>cms_local_path('/sitemap.xml')];
    return array_fill(0,count($inputs),['items'=>[$item]]);
}];
