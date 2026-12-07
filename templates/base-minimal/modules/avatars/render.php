<?php
// SPDX-License-Identifier: MIT
// Base-minimal artwork. The caller supplies only the chosen collection and key.
// These are deployment-owned SVG assets, not uploaded user content.
return static function(string $collection,string $key): ?string {
    if (!in_array($collection,['gender','decade','generation','zodiac','planet'],true)||
        !preg_match('/^[a-z0-9][a-z0-9_-]*$/D',$key)) return null;
    $file=__DIR__.'/'.$collection.'/'.$key.'.svg';
    if (file_exists($file)||is_link($file)) {
        if (realpath($file)!==$file||!is_file($file)||!is_readable($file)) return null;
        $svg=file_get_contents($file,false,null,0,65537);
        return is_string($svg)&&strlen($svg)<=65536?$svg:null;
    }
    // Preserve all valid decades beyond the fixed historical illustrations.
    // The logical decade key is validated by the module, not chosen here.
    if ($collection!=='decade'||!preg_match('/^decade-([0-9]{1,4})$/D',$key,$m)) return null;
    $year=(int)$m[1];
    if ($year%10!==0||$year>(int)gmdate('Y')) return null;
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="16" fill="#f0f1f2"/><g fill="none" color="#666b73" stroke="#666b73" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round"><text x="16" y="18" font-size="8" text-anchor="middle" fill="currentColor" stroke="none" font-family="sans-serif">'.$year.'</text></g></svg>';
};
