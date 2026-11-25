<?php
require_once dirname(__DIR__,2).'/system/storage/paths.php';

// Historical addresses contain data, not executable scripts in user storage.
function sps_expert_legacy_target(string $site,string $path): ?string {
    $path=rawurldecode($path);
    if (!preg_match('~^/expert/([\p{L}\p{N}-]+)(?:/index\.php|/)?$~uD',$path,$match)) return null;
    $state=sps_storage_json_read(sps_data_path('modules/experts/legacy-routes.json',$site));
    if (($state['schema'] ?? null)!=='sps.experts.redirects' || ($state['version'] ?? null)!==1 || !is_array($state['routes'] ?? null)) return null;
    $target=$state['routes'][$match[1]] ?? null;
    return is_string($target) && preg_match('~^/experts(?:/[a-z0-9]+(?:-[a-z0-9]+)*)?$~D',$target)?$target:null;
}
