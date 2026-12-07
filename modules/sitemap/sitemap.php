<?php
require_once dirname(__DIR__,2).'/system/core/public-addresses.php';
require_once __DIR__.'/format.php';

// HTTP and typed API share the exact validation and document projection.
// Only valid requests participate in the single public catalogue traversal.
function cms_sitemap_response_many(array $queries): array {
    $out=[];$parts=[];$slots=[];
    foreach($queries as $slot=>$query) {
        $part=null;$out[$slot]=['status'=>400,'body'=>''];
        if(array_key_exists('part',$query)) {
            $raw=$query['part'];
            $part=(is_int($raw)||is_string($raw))?filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):false;
            if($part===false) continue;
        }
        $slots[]=$slot;$parts[]=$part;
    }
    if(!$parts) return $out;
    $docs=cms_sitemap_documents(cms_public_address_rows(),cms_current_origin().cms_local_path('/sitemap.xml'),$parts);
    foreach($docs as $i=>$doc) {
        $body=$doc['body'];
        $out[$slots[$i]]=['status'=>$body===null?404:200,'body'=>$body??''];
    }
    return $out;
}
function cms_sitemap_response(array $query): array {return cms_sitemap_response_many([$query])[0];}
