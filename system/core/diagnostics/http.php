<?php
// Anonymous, bounded measurements; no credentials, arbitrary private URLs,
// automatic redirects, raw response bodies or headers in the history.
require_once __DIR__.'/format.php';
require_once dirname(__DIR__).'/security.php';
require_once dirname(__DIR__,2).'/network/transport.php';
function cms_diag_url(string $raw,string $base,bool $queries=false): ?string {
    $raw=trim(explode('#',$raw,2)[0]);
    if ($raw===''||strlen($raw)>8192||preg_match('~[\x00-\x20\x7f\\\\<>"\x27]~',$raw)) return null;
    $b=parse_url($base);$origin=cms_security_origin($base,true);
    if ($origin===null) return null;
    if (str_starts_with($raw,'//')) $raw='https:'.$raw;
    elseif (!preg_match('~^[a-z][a-z0-9+.-]*:~i',$raw)) {
        $path=$b['path']??'/';
        $raw=$origin.(str_starts_with($raw,'/')?$raw:(str_starts_with($raw,'?')?$path.$raw:substr($path,0,(int)strrpos($path,'/')+1).$raw));
    }
    try {$p=cms_net_url_parts($raw);cms_net_public_host($raw);}catch(Throwable){return null;}
    if (isset($p['query'])&&!$queries) return null;
    $path=$p['path']??'/';$segments=[];
    foreach(explode('/',substr($path,1)) as $segment) {
        if ($segment==='.') continue;
        if ($segment==='..') {array_pop($segments);continue;}
        $segments[]=$segment;
    }
    $path='/'.implode('/',$segments);
    if (!cms_security_request_path($path)||preg_match('~%(?:25|3f|23)~i',$path)) return null;
    $decoded=rawurldecode($path);
    if (preg_match('~(?:^|/)(?:\.|data(?:/|$)|system(?:/|$)|vid(?:/|$)|install(?:/|$)|update(?:/|$)|modules(?:/|$)|vendor(?:/|$)|tests(?:/|$)|docs(?:/|$))~i',$decoded)||preg_match('~\.(?:php\d*|phar|phtml|dat|ini|sql|key|pem|log)(?:/|$)~i',$decoded)) return null;
    // Query strings are admitted only from the authoritative catalogue or an
    // exact known route; never copy arbitrary link query values into reports.
    if (isset($p['query'])&&preg_match('~%(?![0-9a-f]{2})|[\x00-\x20\x7f]~i',$p['query'])) return null;
    return 'https://'.strtolower($p['host']).$path.(isset($p['query'])?'?'.$p['query']:'');
}
function cms_diag_origin_url(string $origin): string {
    if (cms_security_origin($origin)!==$origin||!str_starts_with($origin,'https://')) throw new InvalidArgumentException('Invalid diagnostic origin.');
    cms_net_public_host($origin.'/');return $origin;
}
function cms_diag_crawl_target(string $raw,string $base,array|callable $known,bool $external): ?string {
    $url=cms_diag_url($raw,$base,true);
    if ($url===null) return null;
    if (is_array($known)?isset($known[$url]):$known($url)) return $url;
    if (str_contains($url,'?')) return null;
    return cms_security_origin($url,true)===cms_security_origin($base,true)||$external?$url:null;
}
function cms_diag_http_request(string $url,string $method,int $budget): array {
    $ips=cms_net_public_dns($url);
    return cms_net_attempt($url,$method,['Accept: */*'],null,['trust'=>'public-dns','ips'=>$ips,'connect_ms'=>min(2000,$budget),'timeout_ms'=>$budget,
        'limit'=>2097152,'decode'=>true,'agent'=>'SkyBridge-CMS-Diagnostics/1','capture'=>['content-length','content-security-policy','content-security-policy-report-only','strict-transport-security','x-content-type-options','x-robots-tag']]);
}
// HEAD for discovered links/assets, GET for catalogued documents. An external
// redirect is never followed; query-bearing redirects must be known public URLs.
function cms_diag_http_probe(string $url,string $method,array|callable $known,?callable $request=null): array {
    if (!in_array($method,['GET','HEAD'],true)||cms_diag_url($url,$url,true)!==$url) throw new InvalidArgumentException('Invalid probe target.');
    $request??='cms_diag_http_request';$started=hrtime(true);$current=$url;$seen=[];$codes=[];$r=null;$reason='response';
    $result=['url'=>$url,'status'=>'unavailable','http'=>null,'tls'=>null,'reason'=>'transport','elapsed_ms'=>0,'bytes'=>null,'declared_bytes'=>null,'redirects'=>[],'final_url'=>null,'headers'=>[],'body'=>null,'type'=>''];
    for($hop=0;$hop<=5;++$hop) {
        if (isset($seen[$current])) {$reason='redirect-loop';break;}
        $remaining=8000-(int)((hrtime(true)-$started)/1000000);
        if ($remaining<1) {$reason='timeout';break;}
        $seen[$current]=true;
        try {$r=$request($current,$method,$remaining);}
        catch(Throwable) {$reason='transport';$r=null;break;}
        if (!is_array($r)||!is_int($r['http']??null)||!is_int($r['errno']??null)||!is_bool($r['ok']??null)||!is_array($r['headers']??null)) {$reason='transport';$r=null;break;}
        if (!$r['ok']) {$reason=!empty($r['oversize'])?'response-budget':(in_array($r['errno'],[35,51,58,60,77,83,90,91],true)?'tls':($r['errno']===28?'timeout':'transport'));break;}
        $code=$r['http'];
        if (!in_array($code,[301,302,303,307,308],true)) break;
        $codes[]=$code;
        $next=is_string($r['redirect']??null)?cms_diag_crawl_target($r['redirect'],$current,$known,false):null;
        if ($next===null||cms_security_origin($next,true)!==cms_security_origin($url,true)||
            ($method==='GET'&&!(is_array($known)?isset($known[$next]):$known($next)))) {$reason='redirect-unverified';break;}
        if (isset($seen[$next])) {$reason='redirect-loop';break;}
        if ($hop===5) {$reason='redirect-budget';break;}
        $current=$next;$r=null;
    }
    $result['elapsed_ms']=(int)round((hrtime(true)-$started)/1000000);$result['redirects']=$codes;$result['reason']=$reason;
    if ($r!==null) {
        $result['http']=$r['http']>0?$r['http']:null;
        $result['tls']=$reason==='tls'?false:($r['http']>0?true:null);
        if ($r['ok']&&$reason==='response'&&$r['http']>=200&&$r['http']<300) {
            $result['status']='ok';$result['final_url']=$current;
            $result['bytes']=$method==='GET'?(int)($r['bytes']??0):null;
            $headers=$r['headers'];$len=$headers['content-length']??null;
            if (is_string($len)&&preg_match('/^[0-9]+$/D',$len)&&($n=filter_var($len,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]))!==false) $result['declared_bytes']=$n;
            $csp=(string)($headers['content-security-policy']??'');
            $result['headers']=['csp_present'=>$csp!=='','csp_report_only'=>!empty($headers['content-security-policy-report-only']),
                'trusted_types_declared'=>preg_match('~(?:^|;)\s*require-trusted-types-for\s+[^;]*\x27script\x27~i',$csp)===1,
                'hsts_present'=>!empty($headers['strict-transport-security']),'nosniff'=>strtolower((string)($headers['x-content-type-options']??''))==='nosniff',
                'robots_noindex'=>cms_diag_noindex((string)($headers['x-robots-tag']??''))];
            $mime=strtolower(trim(explode(';',(string)($r['type']??''),2)[0]));
            $result['type']=preg_match('~^[a-z0-9.+-]{1,64}/[a-z0-9.+-]{1,64}$~D',$mime)?$mime:'';
            $result['body']=$method==='GET'&&is_string($r['body']??null)?$r['body']:null;
        } elseif ($reason==='response'&&$r['http']>0) {
            $result['status']=in_array($r['http'],[404,410],true)||$r['http']>=500?'error':'warning';
            if ($method==='HEAD'&&in_array($r['http'],[405,501],true)) {$result['reason']='head-unsupported';$result['status']='unavailable';}
            elseif (in_array($r['http'],[401,403,429],true)) {$result['reason']='access-or-rate';$result['status']='unavailable';}
        } elseif ($reason==='response') $result['reason']='transport';
    }
    if (in_array($reason,['tls','redirect-loop'],true)) $result['status']='error';
    elseif ($reason==='redirect-unverified'||$reason==='redirect-budget') $result['status']='warning';
    return $result;
}
function cms_diag_noindex(string $value): bool {return preg_match('/(?:^|[\s,:;])(?:noindex|none)(?:$|[\s,;])/i',$value)===1;}
function cms_diag_text_fingerprint(string $value): array {
    $value=trim((string)preg_replace('/\s+/u',' ',$value));
    return ['length'=>function_exists('mb_strlen')?mb_strlen($value,'UTF-8'):preg_match_all('/./us',$value),'hash'=>$value===''?null:hash('sha256',$value)];
}
// Use a real HTML parser. No regex pseudo-browser, no execution, no loading
// referenced assets/DTD. The result contains only counts and safe URLs.
function cms_diag_srcset(string $text): array {
    $out=[];$invalid=0;$i=0;$n=strlen($text);
    $space=" \t\n\r\f";
    while($i<$n) {
        while($i<$n&&str_contains($space.',',$text[$i])) ++$i;
        if($i===$n) break;
        $start=$i;while($i<$n&&!str_contains($space,$text[$i])) ++$i;
        $url=substr($text,$start,$i-$start);
        if(str_ends_with($url,',')) {
            $url=rtrim($url,',');
            if($url!=='') $out[]=$url;else ++$invalid;
            continue;
        }
        $start=$i;while($i<$n&&$text[$i]!==',') ++$i;
        $desc=trim(substr($text,$start,$i-$start),$space);
        if($i<$n) ++$i;
        if($url===''||($desc!==''&&!preg_match('/^(?:[1-9][0-9]*w|(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)x)$/D',$desc))||
            (str_ends_with($desc,'x')&&(float)substr($desc,0,-1)<=0)) {++$invalid;continue;}
        $out[]=$url;
    }
    return ['urls'=>$out,'invalid'=>$invalid];
}
function cms_diag_html_facts(string $body,string $url,array|callable $known,bool $external): ?array {
    if (!class_exists('DOMDocument')||$body==='') return null;
    $old=libxml_use_internal_errors(true);
    try {
        $dom=new DOMDocument();if (!$dom->loadHTML('<?xml encoding="UTF-8">'.$body,LIBXML_NONET)) return null;
        $meta=$dom->getElementsByTagName('meta');$titles=$dom->getElementsByTagName('title');$desc=[];$noindex=false;$canonical=[];$langLinks=0;$invalidLang=0;
        foreach($meta as $m) {
            $name=strtolower(trim($m->getAttribute('name')));
            if ($name==='description') $desc[]=$m->getAttribute('content');
            if (in_array($name,['robots','googlebot','bingbot','yandex'],true)&&cms_diag_noindex($m->getAttribute('content'))) $noindex=true;
        }
        $base=$url;$baseTags=$dom->getElementsByTagName('base');$baseInvalid=false;
        if ($baseTags->length) {
            $candidate=cms_diag_crawl_target($baseTags->item(0)->getAttribute('href'),$url,$known,false);
            if ($candidate===null||cms_security_origin($candidate,true)!==cms_security_origin($url,true)) $baseInvalid=true;
            else $base=$candidate;
        }
        foreach($dom->getElementsByTagName('link') as $l) {
            $rel=preg_split('/\s+/',strtolower(trim($l->getAttribute('rel'))));
            if (in_array('canonical',$rel,true)) $canonical[]=cms_diag_crawl_target($l->getAttribute('href'),$base,$known,false);
            if (in_array('alternate',$rel,true)&&$l->hasAttribute('hreflang')) {++$langLinks;if (!preg_match('/^(?:[a-z]{2,3}(?:-[a-z0-9]{2,8})*|x-default)$/iD',$l->getAttribute('hreflang'))||cms_diag_crawl_target($l->getAttribute('href'),$base,$known,true)===null) ++$invalidLang;}
        }
        $ld=0;$ldInvalid=0;foreach($dom->getElementsByTagName('script') as $s) if (strtolower(trim($s->getAttribute('type')))==='application/ld+json') {
            ++$ld;try {$j=json_decode($s->textContent,true,128,JSON_THROW_ON_ERROR);if(!is_array($j)||!$j) ++$ldInvalid;}catch(Throwable){++$ldInvalid;}
        }
        $links=[];$assets=[];$resourceCounts=['script'=>0,'stylesheet'=>0,'icon'=>0,'preload'=>0,'media'=>0,'poster'=>0];$responsiveImages=0;$responsiveUnverified=0;$missingDimensions=0;$skipped=0;$skipReasons=['outside_policy'=>0,'external_disabled'=>0,'unknown_query'=>0];$linkCount=0;$images=0;$missingAlt=0;$externalCount=0;
        foreach(['a'=>['href'],'img'=>['src'],'script'=>['src'],'link'=>['href'],'source'=>['src'],'video'=>['src','poster'],'audio'=>['src'],'track'=>['src']] as $tag=>$attrs) foreach($dom->getElementsByTagName($tag) as $el) foreach($attrs as $attr) {
            $raw=$el->getAttribute($attr);$resource=null;$image=$tag==='img'||$attr==='poster';
            if ($tag==='img') {++$images;if(!$el->hasAttribute('alt')) ++$missingAlt;if(!preg_match('/^[1-9][0-9]*$/D',$el->getAttribute('width'))||!preg_match('/^[1-9][0-9]*$/D',$el->getAttribute('height'))) ++$missingDimensions;}
            elseif ($tag==='a') ++$linkCount;
            if ($tag==='script') $resource='script';
            elseif ($tag==='link') { $rels=preg_split('/\s+/',strtolower(trim($el->getAttribute('rel'))));foreach(['stylesheet','icon','preload','modulepreload'] as $rel) if(in_array($rel,$rels,true)) {$resource=$rel==='modulepreload'?'preload':$rel;break;}if($resource===null) continue; }
            elseif ($attr==='poster') $resource='poster';
            elseif (in_array($tag,['source','video','audio','track'],true)) $resource='media';
            if ($resource!==null&&$raw!=='') ++$resourceCounts[$resource];
            if ($raw===''||str_starts_with($raw,'#')) continue;
            $candidate=$baseInvalid&&!preg_match('~^https://~i',$raw)?null:cms_diag_url($raw,$base,true);
            if ($candidate!==null&&cms_security_origin($candidate,true)!==cms_security_origin($url,true)) ++$externalCount;
            $target=$candidate===null?null:cms_diag_crawl_target($candidate,$base,$known,$external);
            if ($target===null) {++$skipped;
                $reason=$candidate===null?'outside_policy':(str_contains($candidate,'?')?'unknown_query':'external_disabled');
                ++$skipReasons[$reason];continue;}

            // One target per page, image flag preserved even for linked images.
            $links[$target]=($links[$target]??false)||$image;
            if ($resource!==null) $assets[$target]=true;
        }
        foreach(['img','source'] as $tag) foreach($dom->getElementsByTagName($tag) as $el) {
            if(!$el->hasAttribute('srcset')) continue;
            $set=cms_diag_srcset($el->getAttribute('srcset'));
            $responsiveImages+=count($set['urls'])+$set['invalid'];$responsiveUnverified+=$set['invalid'];
            foreach($set['urls'] as $raw) {
                $candidate=$baseInvalid&&!preg_match('~^https://~i',$raw)?null:cms_diag_url($raw,$base,true);
                $target=$candidate===null?null:cms_diag_crawl_target($candidate,$base,$known,$external);
                if($target===null) {++$responsiveUnverified;continue;}
                $links[$target]=true;
            }
        }
        foreach(['script','style','template','noscript'] as $tag) { $nodes=$dom->getElementsByTagName($tag);while($nodes->length) {$node=$nodes->item(0);$node->parentNode->removeChild($node);} }
        $text=cms_diag_text_fingerprint($dom->getElementsByTagName('body')->item(0)?->textContent??'');
        return ['title_count'=>$titles->length,'title'=>cms_diag_text_fingerprint($titles->item(0)?->textContent??''),
            'description_count'=>count($desc),'description'=>cms_diag_text_fingerprint($desc[0]??''),'h1_count'=>$dom->getElementsByTagName('h1')->length,
            'canonical_count'=>count($canonical),'canonical_matches'=>count($canonical)===1&&$canonical[0]===$url,'canonical_invalid'=>in_array(null,$canonical,true),
            'noindex'=>$noindex,'hreflang_count'=>$langLinks,'hreflang_invalid'=>$invalidLang,'jsonld_count'=>$ld,'jsonld_invalid'=>$ldInvalid,
            'body'=>$text,'images'=>$images,'missing_alt'=>$missingAlt,'links_count'=>$linkCount,'external_links'=>$externalCount,'skipped_links'=>$skipped,'skipped_reasons'=>$skipReasons,
            'base_unverified'=>$baseInvalid,'resource_counts'=>$resourceCounts,'responsive_source_candidates'=>$responsiveImages,'responsive_sources_unverified'=>$responsiveUnverified,'images_without_dimensions'=>$missingDimensions,'links'=>$links,'assets'=>$assets];
    } catch(Throwable){return null;} finally {libxml_clear_errors();libxml_use_internal_errors($old);}
}
function cms_diag_document_facts(array $probe,string $kind,array|callable $known,bool $external): array {
    $body=$probe['body'];$type=$probe['type'];unset($probe['body']);
    $probe['kind']=$kind;$probe['html']=null;$probe['document']=null;
    // HEAD evidence: declared length and media type, never decoded pixels or transfer size.
    if ($kind==='image'&&$probe['status']==='ok') {
        $mime=$type===''?null:str_starts_with($type,'image/');
        $probe['document']=['image_mime'=>$mime,'declared_size_bytes'=>$probe['declared_bytes']];
        if ($mime===false) {$probe['status']='warning';$probe['reason']='image-type-mismatch';}
        elseif ($mime===null) {$probe['status']='unavailable';$probe['reason']='image-type-unavailable';}
    }
    if ($probe['status']!=='ok'||!is_string($body)) return $probe;
    if ($kind==='page'&&in_array($type,['text/html','application/xhtml+xml'],true)) {
        $probe['html']=cms_diag_html_facts($body,$probe['final_url'],$known,$external);
        if ($probe['html']===null) {$probe['reason']='html-parser-unavailable';$probe['status']='unavailable';}
        else {
            $h=$probe['html'];
            if ($h['title_count']!==1||$h['title']['length']===0||$h['description_count']!==1||$h['description']['length']===0||$h['h1_count']!==1||$h['canonical_count']!==1||!$h['canonical_matches']||$h['noindex']||$h['jsonld_invalid']||$h['hreflang_invalid']||$h['missing_alt']||$h['body']['length']===0||$h['base_unverified']||$probe['headers']['robots_noindex']) $probe['status']='warning';
        }
    } elseif ($kind==='robots') {
        // Observe advertised sitemap and blanket disallow. Not a complete
        // robots matching engine, and never proof of indexing permission.
        $sitemaps=0;$blanket=false;$agents=[];$rules=false;
        foreach(preg_split('/\r\n|\n|\r/',$body) as $line) {
            $line=trim(explode('#',$line,2)[0]);if (!str_contains($line,':')) continue;
            [$key,$val]=array_map('trim',explode(':',$line,2));$key=strtolower($key);
            if ($key==='sitemap') ++$sitemaps;
            elseif ($key==='user-agent') {if($rules){$agents=[];$rules=false;}$agents[]=strtolower($val);}
            elseif (in_array($key,['allow','disallow'],true)) {$rules=true;if($key==='disallow'&&$val==='/'&&in_array('*',$agents,true)) $blanket=true;}
        }
        $probe['document']=['sitemap_directives'=>$sitemaps,'blanket_disallow_candidate'=>$blanket];
        if ($type!=='text/plain'||$blanket) $probe['status']='warning';
    } elseif ($kind==='sitemap') {
        $probe['document']=['xml'=>null,'root'=>null,'entries'=>null,'invalid_locations'=>null,'parts'=>[]];
        if (class_exists('DOMDocument')) {
            $old=libxml_use_internal_errors(true);
            try {
                $dom=new DOMDocument();$ok=$dom->loadXML($body,LIBXML_NONET)&&$dom->doctype===null&&$dom->documentElement?->namespaceURI==='http://www.sitemaps.org/schemas/sitemap/0.9';
                $root=$dom->documentElement?->localName;$ok=$ok&&in_array($root,['urlset','sitemapindex'],true);
                $probe['document']['xml']=$ok;$probe['document']['root']=$ok?$root:null;
                if ($ok) $probe['document']['entries']=$dom->getElementsByTagNameNS('http://www.sitemaps.org/schemas/sitemap/0.9',$root==='urlset'?'url':'sitemap')->length;
                if ($ok) $probe['document']['invalid_locations']=0;
                if ($ok) foreach($dom->getElementsByTagNameNS('http://www.sitemaps.org/schemas/sitemap/0.9','loc') as $loc) {
                    $u=cms_diag_url($loc->textContent,$probe['final_url'],true);
                    if ($u===null||$u!==$loc->textContent||cms_security_origin($u,true)!==cms_security_origin($probe['url'],true)) ++$probe['document']['invalid_locations'];
                }
                if ($ok&&$root==='sitemapindex') foreach($dom->getElementsByTagNameNS('http://www.sitemaps.org/schemas/sitemap/0.9','loc') as $loc) {
                    $part=cms_diag_url($loc->textContent,$probe['final_url'],true);
                    if ($part!==null&&preg_match('~^'.preg_quote(cms_security_origin($probe['url'],true),'~').'/sitemap\.xml\?(?:lang=[a-z0-9-]+&)?part=[1-9][0-9]*$~D',$part)) $probe['document']['parts'][]=$part;
                }
                $probe['document']['parts']=array_values(array_unique($probe['document']['parts']));
                if (!$ok) $probe['status']='error';
                elseif ($probe['document']['invalid_locations']||($root==='sitemapindex'&&count($probe['document']['parts'])!==$probe['document']['entries'])) $probe['status']='warning';
            } catch(Throwable){$probe['status']='unavailable';} finally {libxml_clear_errors();libxml_use_internal_errors($old);}
        } else {$probe['status']='unavailable';$probe['reason']='xml-parser-unavailable';}
    } elseif ($kind==='page') {$probe['status']='unavailable';$probe['reason']='not-html';}
    return $probe;
}
