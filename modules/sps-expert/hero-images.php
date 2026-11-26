<?php
// The homepage has its own library, independent of publication covers and section images.
function sps_home_hero_catalog(): array {
    $dir='/templates/sps-expert/assets/images/';
    return [$dir.'bg1.webp',$dir.'home/underground.webp',$dir.'home/inspection.webp'];
}
function sps_home_hero_candidates(string $site): array {
    $out=[];
    $root=realpath($site);
    if ($root===false) return [];
    foreach (sps_home_hero_catalog() as $url) {
        $file=$root.$url;
        if (realpath($file)!==$file || !is_file($file) || is_link($file)) continue;
        $info=@getimagesize($file);
        if (!$info || ($info['mime'] ?? '')!=='image/webp' || $info[0]<720 || $info[1]<360 || $info[0]/$info[1]<1.35) continue;
        $out[]=$url;
    }
    return $out;
}
// Old built-in banners and all built-in covers are not custom overrides.
// An administrator can still explicitly set an independent uploaded banner.
function sps_home_hero_custom(string $url): bool {
    if ($url==='' || preg_match('~[\x00-\x20\x7f<>"\\\\]~',$url)) return false;
    $parts=parse_url($url);
    if (!$parts || isset($parts['user']) || isset($parts['pass'])) return false;
    $path=rawurldecode($parts['path'] ?? '');
    if ($path==='' || preg_match('~(?:^|/)\.\.?(/|$)|//|[\x00-\x1f\\\\]~',$path)) return false;
    $ext=strtolower(pathinfo($path,PATHINFO_EXTENSION));
    if (!in_array($ext,['webp','jpg','jpeg','png','gif'],true)) return false;
    if (preg_match('~^/(?:templates/sps-expert/assets/images|modules/sps-expert/images)/~i',$path)) return false;
    if (!isset($parts['scheme'])) return !isset($parts['host']) && str_starts_with($path,'/files/');
    return in_array(strtolower($parts['scheme']),['https','http'],true) && !empty($parts['host']);
}
function sps_home_hero_choose(string $site,string $configured='',?callable $draw=null,?array $pool=null): string {
    if (sps_home_hero_custom($configured)) return $configured;
    $pool ??= sps_home_hero_candidates($site);
    if (!$pool) return sps_home_hero_catalog()[0];
    // An explicit picker choice differs from the legacy default, which rotates.
    foreach ($pool as $url) if ($configured===$url.'?preset=1') return $url;
    $index=$draw===null?random_int(0,count($pool)-1):$draw(count($pool));
    if (!is_int($index) || !isset($pool[$index])) throw new InvalidArgumentException('Invalid homepage image index.');
    return $pool[$index];
}
function sps_home_hero_mobile(string $hero,string $configured='',?array $pool=null): string {
    if (sps_home_hero_custom($configured)) return $configured;
    // The default mobile image follows the selected desktop image. Only an
    // explicit built-in preset requires inspecting the available candidates.
    if (!str_ends_with($configured,'?preset=1')) return $hero;
    $pool ??= sps_home_hero_candidates(dirname(__DIR__,2));
    foreach ($pool as $url) if ($configured===$url.'?preset=1') return $url;
    return $hero;
}
function sps_home_hero_pair(string $site,string $desktop='',string $mobile='',?callable $draw=null): array {
    // Use a single set of available template images for both displays.
    $pool=sps_home_hero_custom($desktop) && !str_ends_with($mobile,'?preset=1')?[]:sps_home_hero_candidates($site);
    $hero=sps_home_hero_choose($site,$desktop,$draw,$pool);
    return [$hero,sps_home_hero_mobile($hero,$mobile,$pool)];
}
