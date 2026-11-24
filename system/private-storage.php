<?php
// Files here are never served by the site. Keep the existing DeepSeek directory on upgrades.
function sps_site_private_path($configured,$forWrite=true) {
    $dir=$configured ?: dirname(DR).'/.sps-ai-'.substr(hash('sha256',DR),0,12);
    $parent=realpath(dirname($dir));
    if (!$parent || !str_starts_with($dir,'/') || in_array(basename($dir),['.','..'],true) || is_link($dir))
        throw new RuntimeException('Проверьте путь к закрытому каталогу на хостинге.');
    $dir=rtrim($parent,'/').'/'.basename($dir);
    foreach ([DR,$_SERVER['DOCUMENT_ROOT'] ?? ''] as $root) {
        if ($root==='' || ($root=realpath($root))===false) continue;
        if ($dir===$root || str_starts_with($dir.'/',rtrim($root,'/').'/')) {
            if (!$forWrite && !$configured) return null;
            throw new RuntimeException('Закрытый каталог должен находиться вне корня веб-сервера.');
        }
    }
    return $dir;
}
function sps_private_mkdir($path) {
    if (is_link($path) || (!is_dir($path) && !@mkdir($path,0700) && !is_dir($path)) || (fileperms($path)&0077)!==0)
        throw new RuntimeException('Проверьте доступ PHP к закрытому каталогу с правами 0700.');
    return $path;
}
function sps_private_area($name) {
    $root=sps_site_private_path(getenv('SPS_SITE_PRIVATE_DIR') ?: getenv('SPS_AI_PRIVATE_DIR'));
    sps_private_mkdir($root);
    return sps_private_mkdir($root.'/'.$name);
}
