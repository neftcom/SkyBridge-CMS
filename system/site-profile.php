<?php
require_once __DIR__.'/storage/paths.php';
// Installation profile governs content defaults and compatibility, not the
// visual theme. An explicitly marked neutral site never imports company seeds.
function sps_site_profile_record(?string $site=null): array {
    $site ??= defined('DR')?DR:dirname(__DIR__);
    $path=sps_data_path('config/site-profile.json',$site);
    if (!file_exists($path)) return ['schema'=>'cms.site-profile','version'=>1,'profile'=>'generic','origin'=>'']; // safe default for an independent installation
    $marker=sps_storage_json_read($path);
    if (($marker['schema'] ?? null)!=='cms.site-profile' || ($marker['version'] ?? null)!==1
        || ($marker['profile'] ?? null)!=='generic')
        throw new RuntimeException('Неизвестный профиль установки.');
    if (isset($marker['origin']) && !is_string($marker['origin'])) throw new RuntimeException('Некорректный адрес установки.');
    return $marker+['origin'=>''];
}
function sps_site_installation_profile(?string $site=null): string {
    return sps_site_profile_record($site)['profile'];
}
function sps_site_is_generic(?string $site=null): bool {
    return sps_site_installation_profile($site)==='generic';
}
