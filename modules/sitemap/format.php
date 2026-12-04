<?php
require_once dirname(__DIR__,2).'/system/core/dictionary.php';
require_once dirname(__DIR__,2).'/system/core/output-format.php';
// Sitemap protocol only. Shared escaping and pagination belong to the core.
function cms_sitemap_render(iterable $rows,string $indexUrl,?int $part=null,int $size=4000): ?string {
    if ($size<1||$size>4000||($part!==null&&$part<1)) throw new InvalidArgumentException('Invalid sitemap part.');
    if (!preg_match('~^(https?://[a-z0-9.-]+(?::[0-9]+)?)/sitemap\.xml(?:\?lang=([^&]+))?$~iD',$indexUrl,$m)||isset($m[2])&&!cms_locale_code($m[2]))
        throw new InvalidArgumentException('Invalid sitemap origin.');
    $origin=$m[1];
    $head='<?xml version="1.0" encoding="UTF-8"?>';
    $ns=' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
    $xml=$head.'<urlset'.$ns.'>';$count=0;$selected=$part??1;
    foreach($rows as $row) {
        $url=$row['url']??null;
        if (!is_string($url)||!str_starts_with($url,$origin.'/')||strlen($url)>2048||preg_match('/[\x00-\x20\x7f#]/',$url))
            throw new RuntimeException('Invalid public sitemap URL.');
        $group=intdiv($count,$size)+1;++$count;
        if ($part!==null&&$group>$part) break;
        if ($group!==$selected) continue;
        $xml.='<url><loc>'.cms_xml_escape($url).'</loc>';
        if (($row['modified']??0)>0) $xml.='<lastmod>'.gmdate('c',(int)$row['modified']).'</lastmod>';
        $xml.='</url>';
    }
    if ($part!==null) return $part>max(1,intdiv(max(0,$count-1),$size)+1)?null:$xml.'</urlset>';
    if ($count<=$size) return $xml.'</urlset>';
    $xml=$head.'<sitemapindex'.$ns.'>';
    $parts=intdiv($count-1,$size)+1;
    for($i=1;$i<=$parts;++$i) $xml.='<sitemap><loc>'.cms_xml_escape($indexUrl.(str_contains($indexUrl,'?')?'&':'?').'part='.$i).'</loc></sitemap>';
    return $xml.'</sitemapindex>';
}
