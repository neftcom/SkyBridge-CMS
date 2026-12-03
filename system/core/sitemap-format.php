<?php
require_once __DIR__.'/dictionary.php';
// The protocol's per-document limits are handled by parts, never truncation.
function cms_sitemap_escape(string $value): string {
    return htmlspecialchars($value,ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE|ENT_DISALLOWED,'UTF-8');
}
// Each requested slice retains only its selected and current final page.
// A single traversal handles different page sizes and out-of-range numbers.
function cms_sitemap_pages(iterable $rows,array $inputs): array {
    $out=[];$last=[];$count=0;
    foreach($inputs as $i=>$input) {
        if (!is_int($input['number']??null)||$input['number']<1||!is_int($input['size']??null)||$input['size']<1)
            throw new InvalidArgumentException('Invalid sitemap page.');
        $out[$i]=['items'=>[],'number'=>$input['number'],'pages'=>1];$last[$i]=[];
    }
    if (!$out) return [];
    foreach($rows as $row) {
        foreach($inputs as $i=>$input) {
            $size=$input['size'];$group=intdiv($count,$size)+1;
            if ($count%$size===0) $last[$i]=[];
            $last[$i][]=$row;
            if ($group===$input['number']) $out[$i]['items'][]=$row;
        }
        ++$count;
    }
    foreach($inputs as $i=>$input) {
        $pages=max(1,intdiv(max(0,$count-1),$input['size'])+1);$out[$i]['pages']=$pages;
        if ($input['number']>$pages) {$out[$i]['number']=$pages;$out[$i]['items']=$last[$i];}
    }
    return $out;
}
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
        $xml.='<url><loc>'.cms_sitemap_escape($url).'</loc>';
        if (($row['modified']??0)>0) $xml.='<lastmod>'.gmdate('c',(int)$row['modified']).'</lastmod>';
        $xml.='</url>';
    }
    if ($part!==null) return $part>max(1,intdiv(max(0,$count-1),$size)+1)?null:$xml.'</urlset>';
    if ($count<=$size) return $xml.'</urlset>';
    $xml=$head.'<sitemapindex'.$ns.'>';
    $parts=intdiv($count-1,$size)+1;
    for($i=1;$i<=$parts;++$i) $xml.='<sitemap><loc>'.cms_sitemap_escape($indexUrl.(str_contains($indexUrl,'?')?'&':'?').'part='.$i).'</loc></sitemap>';
    return $xml.'</sitemapindex>';
}
