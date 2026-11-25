<?php
require_once __DIR__.'/hero-images.php';
function sps_theme_settings_fields(string $group): array {
    return match($group) {
        'main'=>['metaY','linkFavicon1','linkFavicon2','linkLogo','headerBanner','titrBanner','txtBtn','imgBanner1','imgBanner2','address','numberPhone','emailAddress','mapsAPI','txtBtn2'],
        'advanced'=>['blockUp','blockDown'],
        default=>throw new InvalidArgumentException('Неизвестная группа настроек.')
    };
}
function sps_theme_settings_revision(object $config,string $group): string {
    $values=[];
    foreach (sps_theme_settings_fields($group) as $field) $values[$field]=(string)($config->$field ?? '');
    return hash('sha256',json_encode($values,JSON_THROW_ON_ERROR));
}
function sps_theme_settings_raw(string $field): bool {
    return in_array($field,['metaY','headerBanner','titrBanner','mapsAPI','blockUp','blockDown'],true);
}
function sps_theme_settings_display(object $config,string $field): string {
    $value=(string)($config->$field ?? '');
    return sps_theme_settings_raw($field)?$value:html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8');
}
function sps_theme_settings_image(string $field,string $value): string {
    $value=trim($value);
    if ($value==='') return '';
    if (preg_match('~[\x00-\x20\x7f<>"\\\\]~',$value) || str_starts_with($value,'//'))
        throw new InvalidArgumentException('Проверьте адрес изображения.');
    $parts=parse_url($value);
    if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) throw new InvalidArgumentException('Проверьте адрес изображения.');
    $path=rawurldecode($parts['path'] ?? '');
    if ($path==='' || preg_match('~(?:^|/)\.{1,2}(?:/|$)|//|[\x00-\x1f\\\\]~',$path)) throw new InvalidArgumentException('Недопустимый путь изображения.');
    $banner=in_array($field,['imgBanner1','imgBanner2'],true);
    if ($banner && in_array($value,array_map(static fn($url)=>$url.'?preset=1',sps_home_hero_catalog()),true)) return $value;
    $extensions=$banner?['jpg','jpeg','png','webp','gif']:['jpg','jpeg','png','webp','gif','svg','ico'];
    if (!in_array(strtolower(pathinfo($path,PATHINFO_EXTENSION)),$extensions,true)) throw new InvalidArgumentException('Выберите изображение подходящего формата.');
    if (isset($parts['scheme'])) {
        if (!in_array(strtolower($parts['scheme']),['https','http'],true) || empty($parts['host']))
            throw new InvalidArgumentException('Допустимы адреса HTTP и HTTPS.');
        return $value;
    }
    if (!str_starts_with($path,'/') || isset($parts['host']) || isset($parts['query']) || isset($parts['fragment']))
        throw new InvalidArgumentException('Выберите изображение из файлов сайта.');
    if (str_starts_with($path,'/files/')) {
        require_once dirname(__DIR__,2).'/system/public-media.php';
        $file=sps_public_media_file($value,$extensions,true);
        if ($file==='') throw new InvalidArgumentException('Файл изображения отсутствует или имеет другой формат.');
        return $file;
    }
    // Only shipped design assets can be selected by a local path.
    if (in_array($path,['/favicon.svg','/sps-favicon-1.png'],true)) $path='/templates/sps-expert/assets/images'.$path;
    if (!str_starts_with($path,'/templates/sps-expert/assets/images/') || !is_file(DR.$path) || realpath(DR.$path)!==DR.$path)
        throw new InvalidArgumentException('Изображение отсутствует в каталоге оформления.');
    if ($banner && !in_array($path,sps_home_hero_catalog(),true))
        throw new InvalidArgumentException('Для баннера выберите иллюстрацию главной или собственное фото.');
    return $banner?$path.'?preset=1':$path;
}
function sps_theme_settings_update(object $config,string $group,array $post): object {
    $revision=$post['theme_revision'] ?? null;
    if (!is_string($revision) || !hash_equals(sps_theme_settings_revision($config,$group),$revision))
        throw new RuntimeException('Настройки оформления изменились. Откройте форму заново.');
    $next=clone $config;
    foreach (sps_theme_settings_fields($group) as $field) {
        $value=$post[$field] ?? null;
        if (!is_string($value) || !preg_match('//u',$value) || str_contains($value,"\0"))
            throw new InvalidArgumentException('Проверьте поле «'.$field.'».');
        if ($value===sps_theme_settings_display($config,$field)) continue; // Preserve existing serialized values.
        if (sps_theme_settings_raw($field)) {$next->$field=$value;continue;}
        if (in_array($field,['linkFavicon1','linkFavicon2','linkLogo','imgBanner1','imgBanner2'],true))
            $value=sps_theme_settings_image($field,$value);
        elseif ($field==='emailAddress' && $value!=='' && !filter_var($value,FILTER_VALIDATE_EMAIL))
            throw new InvalidArgumentException('Проверьте email компании.');
        elseif (preg_match('/[\x00-\x1f\x7f]/',$value))
            throw new InvalidArgumentException('Недопустимый символ в поле «'.$field.'».');
        $next->$field=htmlspecialchars(trim($value),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }
    return $next;
}
