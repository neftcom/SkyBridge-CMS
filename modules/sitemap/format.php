<?php
require_once dirname(__DIR__,2).'/system/core/dictionary.php';
require_once dirname(__DIR__,2).'/system/core/output-format.php';
// Sitemap protocol only. Shared escaping and pagination belong to the core.
// Render a batch of requested parts against one ordered public-address
// snapshot. Repeated parts share their bytes; the index alone needs a full
// traversal and digest. Numbered parts retain exact 404 semantics.
function cms_sitemap_documents(iterable $rows,string $indexUrl,array $requested,int $size=4000): array {
    if($size<1||$size>4000||!array_is_list($requested)) throw new InvalidArgumentException('Invalid sitemap part list.');
    if(!preg_match('~^(https?://[a-z0-9.-]+(?::[0-9]+)?)/sitemap\.xml(?:\?lang=([^&]+))?$~iD',$indexUrl,$m)||isset($m[2])&&!cms_locale_code($m[2]))
        throw new InvalidArgumentException('Invalid sitemap origin.');
    if(!$requested) return [];
    $origin=$m[1];$wantIndex=false;$wanted=[];$last=0;
    foreach($requested as $part) {
        if($part===null) {$wantIndex=true;$wanted[1]=true;continue;}
        if(!is_int($part)||$part<1) throw new InvalidArgumentException('Invalid sitemap part.');
        $wanted[$part]=true;$last=max($last,$part);
    }
    $head='<?xml version="1.0" encoding="UTF-8"?>';
    $ns=' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
    $bodies=[];$included=[];$count=0;$children=0;
    $digest=$wantIndex?hash_init('sha256'):null;
    if($digest!==null) hash_update($digest,$indexUrl."\0".$size."\n");
    foreach($rows as $row) {
        $url=$row['url']??null;
        if(!is_string($url)||!str_starts_with($url,$origin.'/')||strlen($url)>2048||preg_match('/[\x00-\x20\x7f#]/',$url))
            throw new RuntimeException('Invalid public sitemap URL.');
        $group=intdiv($count,$size)+1;++$count;
        if($digest!==null) {
            hash_update($digest,json_encode([$url,(int)($row['modified']??0)],JSON_THROW_ON_ERROR)."\n");
            if(!empty($row['child'])) ++$children;
        }
        if(isset($wanted[$group])) {
            $bodies[$group]??='';$included[$group]=($included[$group]??0)+1;
            $bodies[$group].='<url><loc>'.cms_xml_escape($url).'</loc>';
            if(($row['modified']??0)>0) $bodies[$group].='<lastmod>'.gmdate('c',(int)$row['modified']).'</lastmod>';
            $bodies[$group].='</url>';
        }
        if(!$wantIndex&&$group===$last&&$count%$size===0) break;
    }
    $parts=max(1,intdiv(max(0,$count-1),$size)+1);
    $makePart=static fn(int $part): ?string=>$part>$parts?null:$head.'<urlset'.$ns.'>'.($bodies[$part]??'').'</urlset>';
    $results=[];$index=null;$partDocs=[];
    foreach($requested as $part) {
        if($part!==null) {
            if(!isset($partDocs[$part])) $partDocs[$part]=['body'=>$makePart($part),'kind'=>'urlset','total'=>null,'children'=>null,'parts'=>null,'included'=>$included[$part]??0];
            $results[]=$partDocs[$part];
            continue;
        }
        if($index===null) {
            $kind=$parts===1?'urlset':'sitemapindex';
            $xml=$parts===1?$makePart(1):$head.'<sitemapindex'.$ns.'>';
            if($parts>1) {
                for($p=1;$p<=$parts;++$p) $xml.='<sitemap><loc>'.cms_xml_escape($indexUrl.(str_contains($indexUrl,'?')?'&':'?').'part='.$p).'</loc></sitemap>';
                $xml.='</sitemapindex>';
            }
            $index=['body'=>$xml,'kind'=>$kind,'total'=>$count,'children'=>$children,'parts'=>$parts,
                'included'=>$parts===1?$count:0,'fingerprint'=>hash_final($digest)];
        }
        $results[]=$index;
    }
    return $results;
}
function cms_sitemap_document(iterable $rows,string $indexUrl,?int $part=null,int $size=4000): array {
    return cms_sitemap_documents($rows,$indexUrl,[$part],$size)[0];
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
