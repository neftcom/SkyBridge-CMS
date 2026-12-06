<?php
if(!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/browse.php';
return ['browse'=>static function(PDO $db,array $inputs,?int $actor): array {
    if($actor!==null) throw new DomainException('Invalid public library context.');
    $out=[];$cache=[];
    foreach($inputs as $input) {
        $key=serialize($input);
        if(!isset($cache[$key])) {
            $m=mod_text_library__browse($db,$input);
            foreach(['work','edition','section'] as $k) $m[$k]=$m[$k]===null?[]:[$m[$k]];
            $cache[$key]=$m;
        }
        $out[]=$cache[$key];
    }
    return $out;
}];
