<?php
require_once __DIR__.'/storage/paths.php';
// Installation profile governs content defaults and compatibility, not the
// visual theme. An explicitly marked neutral site never imports company seeds.
function sps_site_installation_profile(?string $site=null): string {
    $site ??= defined('DR')?DR:dirname(__DIR__);
    $marker=sps_storage_json_read(sps_data_path('config/site-profile.json',$site));
    if (!$marker) return 'legacy'; // only pre-separation installations
    if (($marker['schema'] ?? null)!=='cms.site-profile' || ($marker['version'] ?? null)!==1
        || !in_array($marker['profile'] ?? null,['generic','legacy'],true))
        throw new RuntimeException('Неизвестный профиль установки.');
    return $marker['profile'];
}
function sps_site_is_generic(?string $site=null): bool {
    return sps_site_installation_profile($site)==='generic';
}
