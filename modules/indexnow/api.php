<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/observations.php';
return ['observations'=>static function(PDO $db,array $inputs,?int $actor): array {
    $out=[];$cache=[];
    foreach($inputs as $input) {
        $origin=$input['origin'];
        $out[]=$cache[$origin]??=mod_indexnow__observations($db,$origin);
    }
    return $out;
}];
