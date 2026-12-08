<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/model.php';
require_once __DIR__.'/panchang.php';
require_once __DIR__.'/months.php';
return ['render_window'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor!==null||!$db->inTransaction()) throw new DomainException('Invalid calendar context.');
    $out=[];foreach($inputs as $input) $out[]=mod_astro_calendar__render($input['window'],$input['zone']);
    return $out;
},'render_panchang'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor!==null||!$db->inTransaction()) throw new DomainException('Invalid calendar context.');
    $out=[];foreach($inputs as $input) $out[]=mod_astro_calendar__panchang($input['window']);
    return $out;
},'render_month'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor!==null||!$db->inTransaction()) throw new DomainException('Invalid calendar context.');
    $out=[];foreach($inputs as $input) $out[]=mod_astro_calendar__month_render($input['window'],$input['zone']);
    return $out;
}];
