<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/model.php';
return ['image'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor!==null||$db!==cms_db()) throw new DomainException('Invalid avatar read context.');
    $mode=cms_avatars_settings($db)['mode'];
    return array_map(static fn(array $input): array=>['svg'=>cms_avatars_image($mode,$input['gender'],$input['birthday'])??''],$inputs);
}];
