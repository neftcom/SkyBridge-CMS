<?php
require_once dirname(__DIR__,2).'/system/core/public-addresses.php';
require_once __DIR__.'/format.php';

// Format-specific adapter, shared by HTTP and the module's registered API.
function cms_sitemap_response(array $query): array {
    $part=null;
    if (array_key_exists('part',$query)) {
        $raw=$query['part'];
        $part=(is_int($raw)||is_string($raw))?filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):false;
        if ($part===false) return ['status'=>400,'body'=>''];
    }
    $xml=cms_sitemap_render(cms_public_address_rows(),cms_current_origin().cms_local_path('/sitemap.xml'),$part);
    return ['status'=>$xml===null?404:200,'body'=>$xml??''];
}
