<?php
// SPDX-License-Identifier: MIT
// Selection is module-owned; rendering and artwork are theme-owned.
require_once __DIR__.'/planets.php';

function cms_avatars_collection_for_key(string $key): ?string {
    static $index=[],$year=null;
    $now=(int)gmdate('Y');
    if($year!==$now) {
        $index=[];
        foreach(cms_avatars_collections() as $collection=>$items)
            foreach($items as $item=>$label) $index[$item]=$collection;
        $year=$now;
    }
    if(isset($index[$key])) return $index[$key];
    if(preg_match('/^decade-(0|[1-9][0-9]{0,3})$/D',$key,$m)) {
        $decade=(int)$m[1];
        if($decade%10===0&&$decade<=$now&&($decade<1900||$decade>2020)) return 'decade';
    }
    return null;
}
// Trusted template execution must not emit side effects into the response.
// This is a response contract, not an arbitrary PHP/SVG sandbox.
function cms_avatars_render_guard(callable $run): mixed {
    $level=ob_get_level();ob_start();
    try {
        $value=$run();
        return ob_get_level()===$level+1&&ob_get_contents()===''?$value:null;
    } catch(Throwable $e) {
        error_log('CMS: avatar theme renderer unavailable: '.get_class($e));
        return null;
    } finally {while(ob_get_level()>$level) ob_end_clean();}
}
// One renderer load and one render per distinct valid key in this call.
// No cached asset, failure, closure or active theme survives the call.
function cms_avatars_theme_svgs(string $root,array $keys): array {
    $out=[];$valid=[];
    foreach($keys as $key) {
        if(!is_string($key)) throw new InvalidArgumentException('Invalid avatar key.');
        if(array_key_exists($key,$out)) continue;
        $out[$key]=null;
        $collection=cms_avatars_collection_for_key($key);
        if($collection!==null) $valid[$key]=$collection;
    }
    if(!$valid) return $out;
    require_once dirname(__DIR__,2).'/system/core/theme-contract.php';
    $file=cms_theme_file($root,'modules/avatars/render.php');
    if($file===null) return $out;
    $render=cms_avatars_render_guard(static fn()=>require $file);
    if(!$render instanceof Closure) return $out;
    foreach($valid as $key=>$collection) {
        $svg=cms_avatars_render_guard(static fn()=>$render($collection,(string)$key));
        if(!is_string($svg)||strlen($svg)>65536||!preg_match('//u',$svg)) continue;
        $svg=trim($svg);
        if(str_starts_with($svg,'<svg ')&&str_ends_with($svg,'</svg>')) $out[$key]=$svg;
    }
    return $out;
}
function cms_avatars_theme_svg(string $root,string $key): ?string {
    return cms_avatars_theme_svgs($root,[$key])[$key];
}
function cms_avatars_svgs(array $keys): array {
    require_once dirname(__DIR__,2).'/system/core/theme-contract.php';
    try {return cms_avatars_theme_svgs(cms_active_theme_root(),$keys);}
    catch(RuntimeException $e) {return array_fill_keys($keys,null);}
}
function cms_avatars_svg(string $key): ?string {
    return cms_avatars_svgs([$key])[$key];
}
