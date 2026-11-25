<?php
// A single, randomly chosen editorial photograph per homepage response.
// This library is deliberately independent of the AI publication catalog.
function sps_home_hero_catalog(): array {
    $dir='/templates/sps-expert/assets/images/';
    return [$dir.'bg1.webp',$dir.'quarry.webp',$dir.'jobs/mines.webp',
        $dir.'jobs/shafts.webp',$dir.'jobs/tailings.webp',$dir.'jobs/industry.webp',
        $dir.'ultrasonic-testing.webp',$dir.'jobs/other.webp',$dir.'expertise.webp'];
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
function sps_home_hero_choose(string $site,string $configured='',?callable $draw=null): string {
    $pool=sps_home_hero_candidates($site);
    if ($configured!=='' && !in_array($configured,$pool,true) && !in_array($configured,sps_home_hero_catalog(),true)) {
        // A custom administrator-selected banner remains a deliberate override.
        return $configured;
    }
    if (!$pool) return $configured!==''?$configured:sps_home_hero_catalog()[0];
    $index=$draw===null?random_int(0,count($pool)-1):$draw(count($pool));
    if (!is_int($index) || !isset($pool[$index])) throw new InvalidArgumentException('Invalid homepage image index.');
    return $pool[$index];
}
