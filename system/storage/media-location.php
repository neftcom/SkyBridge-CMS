<?php
require_once __DIR__.'/paths.php';
require_once __DIR__.'/file-identity.php';
require_once __DIR__.'/file-tree-disk.php';

// The only root-relative media address resolver. Resolving a location does
// not authorize access, publish a file or require that its target exists.
function cms_media_location(string $relative,?string $site=null,string $profile='media-public',bool $allowRoot=false): string {
    if (!cms_file_relative_valid($relative,$profile,$allowRoot)) throw new InvalidArgumentException('Invalid media location.');
    return sps_data_path('media'.($relative===''?'':'/'.$relative),$site);
}
function cms_media_relative_path($path,?string $site=null,bool $allowRoot=false): string {
    return cms_file_relative_to_root(sps_data_path('media',$site),$path,$allowRoot);
}
function cms_media_existing(string $relative,?string $site=null,string $profile='media-public',string $kind='file',bool $allowRoot=false): ?string {
    if (!in_array($kind,['file','directory','any'],true)) throw new LogicException('Invalid resource kind.');
    $path=cms_media_location($relative,$site,$profile,$allowRoot);
    $trail=cms_file_disk_lineage(sps_data_path('media',$site),$path);
    if ($trail===null) return null;
    $actual=$trail[array_key_last($trail)]['kind'];
    return $kind==='any'||$actual===($kind==='directory'?'folder':$kind)?$path:null;
}
