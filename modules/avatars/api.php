<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/model.php';
return ['image'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor!==null||$db!==cms_db()) throw new DomainException('Invalid avatar read context.');
    $mode=cms_avatars_settings($db)['mode'];
    $keys=array_map(static fn(array $input)=>cms_avatars_key($mode,$input['gender'],$input['birthday']),$inputs);
    $svg=cms_avatars_svgs(array_values(array_filter($keys,static fn($key)=>$key!==null)));
    return array_map(static fn($key): array=>['svg'=>$key===null?'':($svg[$key]??'')],$keys);
}];
