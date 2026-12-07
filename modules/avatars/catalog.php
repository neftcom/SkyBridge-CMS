<?php
// SPDX-License-Identifier: MIT
// Selection is module-owned. All artwork and its rendering belong to a
// registered site's template. No request can choose a PHP file or asset path.
require_once __DIR__.'/planets.php';

function cms_avatars_collection_for_key(string $key): ?string {
    foreach(cms_avatars_collections() as $collection=>$items)
        if (array_key_exists($key,$items)) return $collection;
    if (preg_match('/^decade-([0-9]{1,4})$/D',$key,$m)) {
        $year=(int)$m[1];
        if ($year%10===0&&$year<=(int)gmdate('Y')) return 'decade';
    }
    return null;
}
// Internal helper; the root comes from the core's registered theme resolver.
// A theme with no artwork for the key leaves the existing neutral fallback
// to the core. Never silently substitute artwork from a different theme.
function cms_avatars_theme_svg(string $root,string $key): ?string {
    $collection=cms_avatars_collection_for_key($key);
    if ($collection===null) return null;
    require_once dirname(__DIR__,2).'/system/core/theme-contract.php';
    $file=cms_theme_file($root,'modules/avatars/render.php');
    if ($file===null) return null;
    $level=ob_get_level();ob_start();
    try {
        $render=(static fn(string $file)=>require $file)($file);
        if (!$render instanceof Closure) return null;
        $svg=$render($collection,$key);
        // Templates are trusted deployment code. These checks enforce the
        // response contract, not a sanitizer for arbitrary uploaded SVG.
        if (ob_get_level()!==$level+1||ob_get_contents()!==''||!is_string($svg)||
            strlen($svg)>65536||!preg_match('//u',$svg)) return null;
        $svg=trim($svg);
        return str_starts_with($svg,'<svg ')&&str_ends_with($svg,'</svg>')?$svg:null;
    } catch(Throwable $e) {
        error_log('CMS: avatar theme renderer unavailable: '.get_class($e));
        return null;
    } finally {while(ob_get_level()>$level) ob_end_clean();}
}
function cms_avatars_svg(string $key): ?string {
    require_once dirname(__DIR__,2).'/system/core/theme-contract.php';
    try {return cms_avatars_theme_svg(cms_active_theme_root(),$key);}
    catch(RuntimeException $e) {return null;}
}
