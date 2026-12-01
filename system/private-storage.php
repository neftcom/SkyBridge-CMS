<?php
require_once __DIR__.'/site-maintenance.php';
sps_maintenance_gate();
require_once __DIR__.'/storage/paths.php';
// All private state stays under the protected data root. Apache must deny /data.
function sps_site_private_path($configured=null,$forWrite=true) {
    $root=sps_data_path('private');
    if ($configured && rtrim($configured,'/')!==$root)
        throw new RuntimeException('Внешнее хранилище не относится к этой чистой установке.');
    if (!$forWrite && !is_dir($root)) return null;
    return $root;
}
function sps_private_mkdir($path) {
    if (is_link($path) || (!is_dir($path) && !@mkdir($path,0700,true) && !is_dir($path))
        || realpath($path)!==$path || ((fileperms($path)&0077)!==0 && !@chmod($path,0700)))
        throw new RuntimeException('Недоступен закрытый каталог (0700).');
    clearstatcache(true,$path);
    if ((fileperms($path)&0077)!==0) throw new RuntimeException('Недопустимые права закрытого каталога.');
    return $path;
}
function sps_private_area($name) {
    if ($name==='backups') return sps_private_mkdir(sps_data_path('backups'));
    if ($name==='partial-uploads') return sps_private_mkdir(sps_data_path('temp/partial-uploads'));
    if (!preg_match('/^[a-z][a-z0-9-]*$/D',$name)) throw new InvalidArgumentException('Недопустимое имя закрытого каталога.');
    $root=sps_private_mkdir(sps_data_path('private'));
    return sps_private_mkdir($root.'/'.$name);
}
