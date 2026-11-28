<?php
require_once dirname(__DIR__).'/core/module-store.php';
require_once __DIR__.'/paths.php';

// Exact migration aliases only. Never let an alias escape its section, shadow a real
// file, introduce a chain, or bypass the authorization check on the canonical resource.
// Optional lazy snapshot is scoped to one authorization pass by its caller.
function sps_media_alias_target(string $site,string $relative,?array &$map=null): string {
    if (!preg_match('~^news/news_[0-9]+(?:_[a-zA-Z0-9]+)?\.(pdf|png|jpe?g|webp|gif|txt|zip)$~D',$relative,$old)) return $relative;
    $source=sps_data_path('media/'.$relative,$site);
    if (cms_record_exists($source) || is_link($source)) return $relative;
    $map ??= sps_storage_json_read(sps_data_path('modules/newstape/media-aliases.json',$site));
    if (!$map) return $relative;
    if (($map['schema'] ?? '')!=='sps.media.aliases' || ($map['version'] ?? null)!==1 || !is_array($map['aliases'] ?? null))
        throw new RuntimeException('Некорректная таблица совместимости вложений.');
    $target=$map['aliases'][$relative] ?? null;
    if (!is_string($target) ||
        !preg_match('~^news/news_[a-zA-Z0-9_-]+__(?:[a-f0-9]{32}|[a-f0-9]{64})(?:_[1-9][0-9]*)?\.(pdf|png|jpe?g|webp|gif|txt|zip)$~D',$target,$new) ||
        $new[1]!==$old[1] || isset($map['aliases'][$target])) return $relative;
    $file=sps_data_path('media/'.$target,$site);
    return cms_record_is_file($file) && realpath($file)===$file?$target:$relative;
}
