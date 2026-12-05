<?php
require_once dirname(__DIR__,2).'/system/core/dictionary.php';
require_once dirname(__DIR__,2).'/system/core/output-format.php';
// Sitemap protocol only. Shared escaping and pagination belong to the core.
function cms_sitemap_document(iterable $rows,string $indexUrl,?int $part=null,int $size=4000): array {
    if ($size<1||$size>4000||($part!==null&&$part<1)) throw new InvalidArgumentException('Invalid sitemap part.');
    if (!preg_match('~^(https?://[a-z0-9.-]+(?::[0-9]+)?)/sitemap\.xml(?:\?lang=([^&]+))?$~iD',$indexUrl,$m)||isset($m[2])&&!cms_locale_code($m[2]))
        throw new InvalidArgumentException('Invalid sitemap origin.');
    $origin=$m[1];
    $head='<?xml version="1.0" encoding="UTF-8"?>';
    $ns=' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
    $xml=$head.'<urlset'.$ns.'>';$count=0;$selected=$part??1;$included=0;$children=0;
    $digest=hash_init('sha256');hash_update($digest,$indexUrl."\0".$size."\n");
    foreach($rows as $row) {
        $url=$row['url']??null;
        if (!is_string($url)||!str_starts_with($url,$origin.'/')||strlen($url)>2048||preg_match('/[\x00-\x20\x7f#]/',$url))
            throw new RuntimeException('Invalid public sitemap URL.');
        $group=intdiv($count,$size)+1;++$count;
        if ($part!==null&&$group>$part) break;
        hash_update($digest,json_encode([$url,(int)($row['modified']??0)],JSON_THROW_ON_ERROR)."\n");
        if (!empty($row['child'])) ++$children;
        if ($group!==$selected) continue;
        ++$included;
        $xml.='<url><loc>'.cms_xml_escape($url).'</loc>';
        if (($row['modified']??0)>0) $xml.='<lastmod>'.gmdate('c',(int)$row['modified']).'</lastmod>';
        $xml.='</url>';
    }
    if ($part!==null) {
        $body=$part>max(1,intdiv(max(0,$count-1),$size)+1)?null:$xml.'</urlset>';
        return ['body'=>$body,'kind'=>'urlset','total'=>null,'children'=>null,'parts'=>null,'included'=>$included];
    }
    $parts=max(1,intdiv(max(0,$count-1),$size)+1);
    $kind=$parts===1?'urlset':'sitemapindex';
    if ($parts>1) {
        $xml=$head.'<sitemapindex'.$ns.'>';
        for($i=1;$i<=$parts;++$i) $xml.='<sitemap><loc>'.cms_xml_escape($indexUrl.(str_contains($indexUrl,'?')?'&':'?').'part='.$i).'</loc></sitemap>';
    }
    return ['body'=>$xml.'</'.$kind.'>','kind'=>$kind,'total'=>$count,'children'=>$children,'parts'=>$parts,
        'included'=>$parts===1?$count:0,'fingerprint'=>hash_final($digest)];
}
function cms_sitemap_render(iterable $rows,string $indexUrl,?int $part=null,int $size=4000): ?string {
    return cms_sitemap_document($rows,$indexUrl,$part,$size)['body'];
}
// Operational summary of the exact document used by the public adapter.
// It supplies XML validation and fingerprint to the overview and scheduler;
// diagnostic report composition/export belongs to site-diagnostics.
// It does not claim that a search engine has fetched or indexed its URLs.
function cms_sitemap_summary(iterable $rows,string $indexUrl,int $size=4000): array {
    $document=cms_sitemap_document($rows,$indexUrl,null,$size);
    $body=$document['body'];unset($document['body']);
    $xml='unavailable';
    if (class_exists('DOMDocument')) {
        $old=libxml_use_internal_errors(true);
        try {
            $dom=new DOMDocument();
            $ok=$dom->loadXML($body,LIBXML_NONET)&&$dom->documentElement?->localName===$document['kind']&&
                $dom->documentElement?->namespaceURI==='http://www.sitemaps.org/schemas/sitemap/0.9';
            $tag=$document['kind']==='urlset'?'url':'sitemap';
            $count=$tag==='url'?$document['total']:$document['parts'];
            $xml=$ok&&$dom->getElementsByTagNameNS('http://www.sitemaps.org/schemas/sitemap/0.9',$tag)->length===$count?'ok':'error';
        } finally {libxml_clear_errors();libxml_use_internal_errors($old);}
    }
    return $document+['bytes'=>strlen($body),'xml'=>$xml];
}
