<?php
require_once dirname(__DIR__,2).'/modules/publication/covers.php';
// Immutable deployment catalog. Return only choices present in the section's
// own registry and on disk; the model never supplies a path.
function sps_ai_illustrations(string $kind): array {
    if (!in_array($kind,['newstape','jobs','scientific','events'],true)) return [];
    $root=dirname(__DIR__,2);
    $raw=file_get_contents(__DIR__.'/publication-illustrations.json');
    $catalog=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (($catalog['schema'] ?? '')!=='sps.ai.publication-illustrations' || ($catalog['version'] ?? null)!==1)
        throw new RuntimeException('Неизвестный каталог иллюстраций.');
    $registry=sps_pub_cover_options($kind);
    $out=[];
    foreach ($catalog['illustrations'] as $entry) {
        if (!is_array($entry) || !is_array($entry['modules'] ?? null) || !in_array($kind,$entry['modules'],true)) continue;
        $path=$entry['path'] ?? null;$key=$entry['key'] ?? null;$id=$entry['id'] ?? null;
        // A catalog can be uploaded before its image files or registry update.
        // Do not expose an unknown path to the model or break all other choices.
        if (!is_string($path) || !is_string($key) || !is_string($id) ||
            !isset($registry[$key]) || $registry[$key]['image']!==$path || !preg_match('/^[a-z]+\\.[a-z-]+$/D',$id)) continue;
        if (!is_file($root.$path) || is_link($root.$path) || realpath($root.$path)!==$root.$path) continue;
        if (isset($out[$id])) throw new RuntimeException('Повтор идентификатора иллюстрации.');
        $out[$id]=$entry;
    }
    return $out;
}
function sps_ai_illustration_input(array $options): array {
    return array_values(array_map(static fn($item)=>array_intersect_key($item,array_flip(['id','label','description','use_when','avoid'])),$options));
}
function sps_ai_illustration_pick(string $kind,array $options,$id,string $title): ?array {
    if (!is_string($id) || ($id!=='' && !isset($options[$id])))
        throw new RuntimeException('ИИ вернул неизвестную иллюстрацию.');
    if (!$options) return null;
    // In news the issuer and document type must agree with the actual source title.
    if ($kind==='newstape') $path=sps_news_cover_auto($title);
    elseif ($id!=='') return $options[$id];
    elseif ($kind==='scientific') $path=sps_science_cover_auto($title);
    else $path=sps_job_topics()[sps_job_topic(['',$title])]['image'];
    foreach ($options as $entry) if ($entry['path']===$path) return $entry;
    return null;
}
