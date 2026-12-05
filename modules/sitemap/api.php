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
},'observations'=>static function(PDO $db,array $inputs,?int $actor): array {
    require_once __DIR__.'/state.php';
    $out=[];$cache=[];
    foreach($inputs as $input) {
        $key=serialize([$input['origin'],$input['number'],$input['size']]);
        $out[]=$cache[$key]??=mod_sitemap__observations($db,$input['origin'],$input['number'],$input['size']);
    }
    return $out;
},'summary'=>static function(PDO $db,array $inputs,?int $actor): array {
    require_once __DIR__.'/state.php';
    $out=[];$cache=[];
    foreach($inputs as $input) {
        $origin=$input['origin'];
        if (!isset($cache[$origin])) {
            mod_sitemap__registered($db,$origin);
            $s=mod_sitemap__map($db,$origin);
            $cache[$origin]=['origin'=>$origin,'total'=>$s['total'],'children'=>$s['children'],'parts'=>$s['parts'],
                'bytes'=>$s['bytes'],'xml'=>$s['xml'],'fingerprint'=>$s['fingerprint']];
        }
        $out[]=$cache[$origin];
    }
    return $out;
}];
