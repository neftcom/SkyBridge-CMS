<?php
require_once dirname(__DIR__).'/core/module-store.php';
require_once dirname(__DIR__).'/page-routes.php';
require_once __DIR__.'/media-aliases.php';
require_once dirname(__DIR__).'/publication-links.php';
require_once dirname(__DIR__).'/site-origin.php';
require_once dirname(__DIR__).'/competencies.php';
require_once dirname(__DIR__).'/editor-revision.php';
require_once dirname(__DIR__).'/core/media-identity.php';

// No CMS bootstrap is required for a public attachment authorization decision.
function sps_media_ref_path($url,?string $site=null): string {
    if (!is_string($url)) return '';
    $url=trim(html_entity_decode($url,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    // The visual editor also emits absolute same-site URLs. Do not trust HTTP_HOST.
    if (preg_match('~^https?://~i',$url)) {
        $parts=parse_url($url);
        if (!$parts || isset($parts['user']) || isset($parts['pass'])) return '';
        try {
            $configured=sps_site_origin_configured($site);
            $origins=[$configured!==''?$configured:sps_site_origin_from_server()];
            if (isset($GLOBALS['cms_host']['origin'])&&($site===null||$site===(defined('DR')?DR:dirname(__DIR__,2))))
                $origins[]=$GLOBALS['cms_host']['origin'];
            $match=false;
            foreach($origins as $value) {
                $origin=parse_url($value);
                if ($origin && strcasecmp($parts['scheme']??'',$origin['scheme']??'')===0
                    && strcasecmp($parts['host']??'',$origin['host']??'')===0
                    && ($parts['port']??(($parts['scheme']??'')==='https'?443:80))===($origin['port']??(($origin['scheme']??'')==='https'?443:80))) {$match=true;break;}
            }
            if (!$match&&$configured!=='') {
                // A registered subdomain is a trusted origin, even when the
                // same authored page is viewed through another site address.
                require_once dirname(__DIR__).'/core/hosts.php';
                $scheme=strtolower($parts['scheme']??'');
                $host=($parts['host']??'').(isset($parts['port'])?':'.$parts['port']:'');
                $candidate=cms_host_origin($host,$scheme);
                $db=cms_store_db($site??(defined('DR')?DR:dirname(__DIR__,2)));
                $match=$db!==null&&$scheme==='https'&&
                    cms_query($db,'SELECT 1 FROM core_site_hosts WHERE origin=?',[$candidate])->fetchColumn()!==false;
            }
            if (!$match) return '';
        } catch(Throwable $e) {return '';}
        $url=$parts['path'] ?? '';
    }
    if (str_starts_with($url,'files/')) $url='/'.$url;
    if (!str_starts_with($url,'/files/')) return '';
    // A query or fragment describes a view of the same file, not its name.
    $path=rawurldecode(substr($url,0,strcspn($url,'?#')));
    $relative=substr($path,7);
    return cms_media_relative_valid($relative)?$relative:'';
}
function sps_media_html_paths(string $html,?string $site=null): array {
    // Only real tags and their URL attributes, not comments or data-href.
    $tokens=<<<'REGEX'
~<!--.*?-->|<(?:script|style|template|textarea)\b[^>]*>.*?</(?:script|style|template|textarea)\s*>|<(?:"[^"]*"|'[^']*'|[^'"<>])*>~is
REGEX;
    $attrs=<<<'REGEX'
~\s+([^\s=/>]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'<>]+)))?~
REGEX;
    if (preg_match_all($tokens,$html,$matches)===false) throw new RuntimeException('Не удалось проверить ссылки в тексте.');
    $out=[];
    foreach ($matches[0] as $tag) {
        if (!preg_match('/^<(a|img|video|audio|source)(?=\s|\/?>)/i',$tag,$m)) continue;
        $names=match(strtolower($m[1])) {'a'=>['href'],'video'=>['src','poster'],default=>['src']};
        if (preg_match_all($attrs,$tag,$fields,PREG_SET_ORDER|PREG_UNMATCHED_AS_NULL)===false)
            throw new RuntimeException('Не удалось проверить атрибуты ссылки.');
        foreach($fields as $field) {
            if (!in_array(strtolower($field[1]),$names,true)) continue;
            $relative=sps_media_ref_path($field[2] ?? $field[3] ?? $field[4] ?? '',$site);
            if ($relative!=='') $out[$relative]=true;
        }
    }
    return array_keys($out);
}
function sps_media_access_many(string $site,array $relatives,bool $authenticated=false): array {
    require_once dirname(__DIR__).'/core/media-references.php';
    $requested=[];$aliasMap=null;$canonical=[];
    foreach($relatives as $relative) {
        if (!is_string($relative)||!cms_media_relative_valid($relative)) throw new InvalidArgumentException('Invalid file path.');
        $target=sps_media_alias_target($site,$relative,$aliasMap);
        $requested[$relative]=$target;$canonical[$target]=true;
    }
    if (!$requested) return [];
    $marks=cms_media_marks($site,array_keys($canonical),null,$authenticated);$out=[];
    foreach($requested as $relative=>$target) {
        $url=cms_media_url($target);
        // Keep the existing general library sharing policy. Editorial
        // directories and every claimed identity are private until an actual
        // published reference permits anonymous access.
        $controlled=array_key_exists($url,$marks)||in_array(explode('/',$target,2)[0],
            ['experts','news','jobs','scientific','events','documents','article','patent','gratitude','advantages','editor'],true);
        $out[$relative]=['allowed'=>$marks[$url]??!$controlled,'controlled'=>$controlled];
    }
    return $out;
}
function sps_media_access(string $site,string $relative,bool $authenticated=false): array {
    return sps_media_access_many($site,[$relative],$authenticated)[$relative];
}
