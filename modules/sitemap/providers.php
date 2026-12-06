<?php
// Protocol adapters only. Credentials and raw responses never enter reports.
// All network I/O uses the common HTTPS transport. No provider-supplied URL
// is followed; sitemap URLs are arguments, not transport destinations.
function mod_sitemap__providers(): array {return ['google','yandex','bing','indexnow'];}
function mod_sitemap__map_providers(): array {return array_values(array_diff(mod_sitemap__providers(),['indexnow']));}
function mod_sitemap__validate_action(string $provider,string $action,string $target): void {
    if (!in_array($provider,mod_sitemap__providers(),true)||
        ($provider==='indexnow'?$action!=='notify':!in_array($action,['submit','monitor','inspect'],true))||
        in_array($action,['inspect','notify'],true)!==($target!=='')) throw new InvalidArgumentException('Invalid indexing operation.');
}
function mod_sitemap__origin(string $origin): string {
    if (!preg_match('~^https://([a-z0-9](?:[a-z0-9.-]*[a-z0-9])?)(?::([1-9][0-9]{0,4}))?$~D',$origin,$m)||
        !filter_var($origin,FILTER_VALIDATE_URL)||isset($m[2])&&((int)$m[2]>65535||(int)$m[2]===443))
        throw new InvalidArgumentException('Invalid HTTPS site origin.');
    return $origin;
}
function mod_sitemap__property(string $provider,string $origin,string $property=''): string {
    mod_sitemap__origin($origin);
    if (!in_array($provider,mod_sitemap__providers(),true)) throw new InvalidArgumentException('Unknown provider.');
    if ($property===''||$property===$origin.'/') return $origin.'/';
    $host=parse_url($origin,PHP_URL_HOST);
    if ($provider==='google'&&str_starts_with($property,'sc-domain:')) {
        $domain=substr($property,10);
        if (preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/D',$domain)&&
            ($host===$domain||str_ends_with($host,'.'.$domain))) return $property;
    }
    throw new InvalidArgumentException('Property does not cover the configured site.');
}
function mod_sitemap__secret_fields(string $provider): array {
    return match($provider) {
        'google'=>['client_id','client_secret','refresh_token'],
        'yandex'=>['access_token'],
        'bing'=>['api_key'],
        'indexnow'=>['key'],
        default=>throw new InvalidArgumentException('Unknown provider.')
    };
}
function mod_sitemap__secrets(string $provider,array $raw): array {
    $out=[];foreach(mod_sitemap__secret_fields($provider) as $key) {
        $v=$raw[$key]??null;
        if (!is_string($v)||$v===''||strlen($v)>8192||preg_match('/[^\x21-\x7e]/D',$v))
            throw new InvalidArgumentException('Invalid or missing provider credential.');
        if ($provider==='indexnow'&&!preg_match('/^[a-f0-9]{32}$/D',$v)) throw new InvalidArgumentException('Invalid IndexNow verification key.');
        $out[$key]=$v;
    }
    return $out;
}
function mod_sitemap__json(array $data): string {return json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
function mod_sitemap__count($v): ?int {
    if (is_int($v)) return $v>=0?$v:null;
    if (!is_string($v)||!preg_match('/^(?:0|[1-9][0-9]*)$/D',$v)) return null;
    $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    return $n===false?null:$n;
}
function mod_sitemap__date($v): ?string {
    if (!is_string($v)||strlen($v)>64) return null;
    if (preg_match('~^/Date\(([0-9]{1,14})(?:[+-][0-9]{4})?\)/$~D',$v,$m))
        return gmdate('c',intdiv((int)$m[1],1000));
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:[.,][0-9]{1,9})?(?:Z|[+-][0-9]{2}:?[0-9]{2})$/D',$v)) return null;
    // DateTime accepts impossible dates by normalization. Such values are
    // unavailable evidence, never a different valid provider timestamp.
    if (!checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4))||
        (int)substr($v,11,2)>23||(int)substr($v,14,2)>59||(int)substr($v,17,2)>59||
        preg_match('/[+-](?:2[4-9]|[3-9][0-9]):?[0-9]{2}$/D',$v)||preg_match('/[+-][0-9]{2}:?[6-9][0-9]$/D',$v)) return null;
    try {$d=new DateTimeImmutable(str_replace(',','.',$v));$errors=DateTimeImmutable::getLastErrors();
        if ($errors!==false&&($errors['warning_count']||$errors['error_count'])) return null;
        return $d->setTimezone(new DateTimeZone('UTC'))->format('c');}
    catch(Throwable $e) {return null;}
}
function mod_sitemap__result(string $state,int $http=0,array $facts=[]): array {
    if (!in_array($state,['accepted','observed','not_found','partial','authorization','quota','rejected','unavailable','unknown','unchanged','cancelled'],true)) throw new LogicException('Invalid observation state.');
    $r=['state'=>$state,'http'=>$http>=100&&$http<=599?$http:0];
    foreach(['discovered','warnings','errors','site_indexed','site_excluded','children'] as $k) $r[$k]=mod_sitemap__count($facts[$k]??null);
    foreach(['submitted_at','downloaded_at'] as $k) $r[$k]=mod_sitemap__date($facts[$k]??null);
    $r['pending']=is_bool($facts['pending']??null)?$facts['pending']:null;
    $r['processing']=in_array($facts['processing']??null,['success','error','pending','unknown'],true)?$facts['processing']:null;
    $r['index_status']=in_array($facts['index_status']??null,['indexed','excluded','error','unknown'],true)?$facts['index_status']:null;
    $r['crawl_at']=mod_sitemap__date($facts['crawl_at']??null);
    $code=mod_sitemap__count($facts['page_http']??null);
    $r['page_http']=$code!==null&&$code>=100&&$code<=599?$code:null;
    // Keep protocol-defined codes, not free-form provider messages or raw responses.
    $r['robots']=mod_sitemap__code($facts['robots']??null,['ALLOWED','DISALLOWED']);
    $r['reason']=mod_sitemap__code($facts['reason']??null,mod_sitemap__index_reasons());
    return $r;
}
function mod_sitemap__code($value,array $allowed): ?string {return is_string($value)&&in_array($value,$allowed,true)?$value:null;}
function mod_sitemap__index_reasons(): array {
    return ['BLOCKED_BY_META_TAG','BLOCKED_BY_HTTP_HEADER','BLOCKED_BY_ROBOTS_TXT','SOFT_404','BLOCKED_ROBOTS_TXT','NOT_FOUND','ACCESS_DENIED',
        'SERVER_ERROR','REDIRECT_ERROR','ACCESS_FORBIDDEN','BLOCKED_4XX','INTERNAL_CRAWL_ERROR','INVALID_URL','NOTHING_FOUND','HOST_ERROR',
        'REDIRECT_NOTSEARCHABLE','HTTP_ERROR','NOT_CANONICAL','NOT_MAIN_MIRROR','PARSER_ERROR','ROBOTS_HOST_ERROR','ROBOTS_URL_ERROR','DUPLICATE',
        'LOW_QUALITY','CLEAN_PARAMS','NO_INDEX','OTHER'];
}
function mod_sitemap__target(string $origin,string $url): string {
    mod_sitemap__origin($origin);
    if (!str_starts_with($url,$origin.'/')||strlen($url)>2048||!filter_var($url,FILTER_VALIDATE_URL)||
        preg_match('/[\x00-\x20\x7f#\\\\]/',$url)) throw new InvalidArgumentException('Invalid public inspection URL.');
    return $url;
}
function mod_sitemap__transport(string $url,string $method,array $headers,?string $body): array {
    require_once dirname(__DIR__,2).'/system/network/transport.php';
    return cms_net_attempt($url,$method,$headers,$body,['connect_ms'=>4000,'timeout_ms'=>10000,'limit'=>4*1024*1024,'response'=>'body','trust'=>'https']);
}
function mod_sitemap__call(callable $request,string $url,string $method,array $headers,?string $body=null,bool $effect=false): array {
    try {$r=$request($url,$method,['Accept: application/json',...$headers],$body);}
    catch(Throwable $e) {return ['failure'=>mod_sitemap__result($effect?'unknown':'unavailable')];}
    $http=mod_sitemap__count($r['http']??null)??0;
    if ($http===401||$http===403) return ['failure'=>mod_sitemap__result('authorization',$http)];
    if ($http===429) return ['failure'=>mod_sitemap__result('quota',$http)];
    if (($r['ok']??false)!==true||$http<200||$http===408||$http>=500||$http>=300&&$http<400)
        return ['failure'=>mod_sitemap__result($effect?'unknown':'unavailable',$http)];
    $raw=$r['body']??null;$data=null;
    if (is_string($raw)&&$raw!=='') {
        try {$data=json_decode($raw,true,32,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);}
        catch(JsonException $e) {return ['failure'=>mod_sitemap__result($effect?'unknown':'unavailable',$http)];}
    }
    return ['http'=>$http,'data'=>$data];
}
function mod_sitemap__google_token(array $secret,callable $request): array {
    $refresh=mod_sitemap__call($request,'https://oauth2.googleapis.com/token','POST',['Content-Type: application/x-www-form-urlencoded'],
        http_build_query($secret+['grant_type'=>'refresh_token'],'','&',PHP_QUERY_RFC3986));
    if (isset($refresh['failure'])) return $refresh['failure'];
    $token=$refresh['data']['access_token']??null;
    if ($refresh['http']!==200) return mod_sitemap__result($refresh['http']===400?'authorization':'rejected',$refresh['http']);
    if (!is_string($token)||$token===''||strlen($token)>8192||preg_match('/[^\x21-\x7e]/D',$token)) return mod_sitemap__result('unavailable',$refresh['http']);
    return ['token'=>$token];
}
function mod_sitemap__google(string $origin,string $property,array $secret,string $action,callable $request,string $target=''): array {
    $auth=mod_sitemap__google_token($secret,$request);
    if (!isset($auth['token'])) return $auth;
    $token=$auth['token'];
    if ($action==='inspect') {
        $r=mod_sitemap__call($request,'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect','POST',
            ['Authorization: Bearer '.$token,'Content-Type: application/json'],
            mod_sitemap__json(['inspectionUrl'=>$target,'siteUrl'=>$property,'languageCode'=>'en-US']));
        if (isset($r['failure'])) return $r['failure'];
        if ($r['http']!==200) return mod_sitemap__result('rejected',$r['http']);
        $d=$r['data']['inspectionResult']['indexStatusResult']??null;
        if (!is_array($d)) return mod_sitemap__result('unavailable',200);
        $status=match($d['verdict']??null) {'PASS'=>'indexed','NEUTRAL'=>'excluded','FAIL'=>'error',default=>'unknown'};
        return mod_sitemap__result('observed',200,['index_status'=>$status,'crawl_at'=>$d['lastCrawlTime']??null,
            'robots'=>$d['robotsTxtState']??null,'reason'=>mod_sitemap__code($d['indexingState']??null,mod_sitemap__index_reasons())??
                mod_sitemap__code($d['pageFetchState']??null,mod_sitemap__index_reasons())]);
    }
    $url='https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($property).'/sitemaps/'.rawurlencode($origin.'/sitemap.xml');
    $r=mod_sitemap__call($request,$url,$action==='submit'?'PUT':'GET',['Authorization: Bearer '.$token],null,$action==='submit');
    if (isset($r['failure'])) return $r['failure'];
    $http=$r['http'];$d=$r['data'];
    if ($action==='submit') return mod_sitemap__result($http>=200&&$http<300?'accepted':'rejected',$http);
    if ($http===404) return mod_sitemap__result('not_found',$http);
    if ($http!==200) return mod_sitemap__result('rejected',$http);
    if (!is_array($d)||($d['path']??null)!==$origin.'/sitemap.xml') return mod_sitemap__result('unavailable',$http);
    $web=null;
    // Google deprecated contents.indexed. Never report that field as indexing.
    foreach(is_array($d['contents']??null)?$d['contents']:[] as $c) if (is_array($c)&&($c['type']??null)==='web') {$web=mod_sitemap__count($c['submitted']??null);break;}
    return mod_sitemap__result('observed',$http,['discovered'=>$web,'warnings'=>$d['warnings']??null,'errors'=>$d['errors']??null,
        'submitted_at'=>$d['lastSubmitted']??null,'downloaded_at'=>$d['lastDownloaded']??null,'pending'=>$d['isPending']??null]);
}
function mod_sitemap__yandex(string $origin,array $secret,string $action,callable $request,string $target=''): array {
    $headers=['Authorization: OAuth '.$secret['access_token']];
    $base='https://api.webmaster.yandex.net/v4/user';
    $r=mod_sitemap__call($request,$base,'GET',$headers);
    if (isset($r['failure'])) return $r['failure'];
    $user=mod_sitemap__count($r['data']['user_id']??null);
    if ($r['http']!==200||!$user) return mod_sitemap__result($r['http']===200?'unavailable':'rejected',$r['http']);
    $host=parse_url($origin,PHP_URL_HOST);$port=parse_url($origin,PHP_URL_PORT)??443;
    $base.='/'.$user.'/hosts/'.rawurlencode('https:'.$host.':'.$port);
    $map=$origin.'/sitemap.xml';
    if ($action==='inspect') {
        // Only URLs chosen in Webmaster's important-pages list are returned.
        // Absence means unobserved, never "not indexed".
        $r=mod_sitemap__call($request,$base.'/important-urls','GET',$headers);
        if (isset($r['failure'])) return $r['failure'];
        if ($r['http']!==200) return mod_sitemap__result('rejected',$r['http']);
        $rows=$r['data']['urls']??null;
        if (!is_array($rows)||!array_is_list($rows)) return mod_sitemap__result('unavailable',200);
        foreach($rows as $d) if (is_array($d)&&($d['url']??null)===$target) {
            $s=$d['search_status']??[];$i=$d['indexing_status']??[];
            if (!is_array($s)||!is_array($i)) return mod_sitemap__result('unavailable',200);
            $search=$s['searchable']??null;
            return mod_sitemap__result('observed',200,['index_status'=>$search===true?'indexed':($search===false?'excluded':'unknown'),
                'crawl_at'=>$i['access_date']??$s['last_access']??null,'page_http'=>$i['http_code']??$s['bad_http_status']??null,
                'reason'=>$s['excluded_url_status']??null]);
        }
        return mod_sitemap__result('not_found',200,['index_status'=>'unknown']);
    }
    if ($action==='submit') {
        $r=mod_sitemap__call($request,$base.'/user-added-sitemaps','POST',[...$headers,'Content-Type: application/json'],mod_sitemap__json(['url'=>$map]),true);
        if (isset($r['failure'])) return $r['failure'];
        $accepted=$r['http']===201&&is_string($r['data']['sitemap_id']??null);
        $already=$r['http']===409&&($r['data']['error_code']??null)==='SITEMAP_ALREADY_ADDED';
        return mod_sitemap__result($accepted||$already?'accepted':($r['http']===201?'unknown':'rejected'),$r['http']);
    }
    // Site indexing statistics are independent of sitemap processing.
    $summary=mod_sitemap__call($request,$base.'/summary','GET',$headers);
    $facts=[];
    if (($summary['http']??null)===200&&is_array($summary['data'])) {
        $facts=['site_indexed'=>$summary['data']['searchable_pages_count']??null,'site_excluded'=>$summary['data']['excluded_pages_count']??null];
    }
    $cursor=null;$seen=[];$deadline=hrtime(true)+15000000000;
    do {
        $query=['limit'=>100];if ($cursor!==null) $query['from']=$cursor;
        $r=mod_sitemap__call($request,$base.'/sitemaps?'.http_build_query($query,'','&',PHP_QUERY_RFC3986),'GET',$headers);
        if (isset($r['failure'])) return array_replace($r['failure'],array_filter(mod_sitemap__result('partial',0,$facts),static fn($k)=>in_array($k,['site_indexed','site_excluded'],true),ARRAY_FILTER_USE_KEY));
        if ($r['http']!==200) return mod_sitemap__result('rejected',$r['http'],$facts);
        $rows=$r['data']['sitemaps']??null;
        if (!is_array($rows)||!array_is_list($rows)) return mod_sitemap__result('unavailable',200,$facts);
        foreach($rows as $d) if (is_array($d)&&($d['sitemap_url']??null)===$map)
            return mod_sitemap__result('observed',200,$facts+['discovered'=>$d['urls_count']??null,'errors'=>$d['errors_count']??null,
                'children'=>$d['children_count']??null,'downloaded_at'=>$d['last_access_date']??null]);
        if (count($rows)<100) return mod_sitemap__result('not_found',200,$facts);
        $last=$rows[array_key_last($rows)];$cursor=$last['sitemap_id']??null;
        if (!is_string($cursor)||$cursor===''||strlen($cursor)>512||isset($seen[$cursor])) return mod_sitemap__result('partial',200,$facts);
        $seen[$cursor]=true;
    } while(hrtime(true)<$deadline);
    return mod_sitemap__result('partial',200,$facts);
}
function mod_sitemap__bing(string $origin,array $secret,string $action,callable $request,string $target=''): array {
    // Official supported JSON/HTTP endpoints. The provider's API-key
    // protocol places the key in the query; never log this request URL.
    $base='https://ssl.bing.com/webmaster/api.svc/json/';$map=$origin.'/sitemap.xml';
    if ($action==='inspect') {
        $r=mod_sitemap__call($request,$base.'GetUrlInfo?'.http_build_query(['siteUrl'=>$origin.'/',
            'url'=>json_encode($target,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),'apikey'=>$secret['api_key']],'','&',PHP_QUERY_RFC3986),'GET',[]);
        if (isset($r['failure'])) return $r['failure'];
        if ($r['http']===404) return mod_sitemap__result('not_found',404,['index_status'=>'unknown']);
        if ($r['http']!==200) return mod_sitemap__result('rejected',$r['http']);
        $d=$r['data']['d']??null;
        if (!is_array($d)||($d['Url']??null)!==$target) return mod_sitemap__result('unavailable',200);
        // GetUrlInfo provides crawl details. HTTP 200 / IsPage do not prove indexing.
        return mod_sitemap__result('observed',200,['index_status'=>'unknown','crawl_at'=>$d['LastCrawledDate']??null,
            'page_http'=>$d['HttpStatus']??null]);
    }
    if ($action==='submit') {
        $r=mod_sitemap__call($request,$base.'SubmitFeed?'.http_build_query(['apikey'=>$secret['api_key']],'','&',PHP_QUERY_RFC3986),
            'POST',['Content-Type: application/json'],mod_sitemap__json(['siteUrl'=>$origin.'/','feedUrl'=>$map]),true);
        if (isset($r['failure'])) return $r['failure'];
        $accepted=$r['http']===200&&is_array($r['data'])&&array_key_exists('d',$r['data'])&&$r['data']['d']===null;
        return mod_sitemap__result($accepted?'accepted':($r['http']===200?'unknown':'rejected'),$r['http']);
    }
    $r=mod_sitemap__call($request,$base.'GetFeeds?'.http_build_query(['siteUrl'=>$origin.'/','apikey'=>$secret['api_key']],'','&',PHP_QUERY_RFC3986),'GET',[]);
    if (isset($r['failure'])) return $r['failure'];
    if ($r['http']!==200) return mod_sitemap__result('rejected',$r['http']);
    $rows=$r['data']['d']??null;
    if (!is_array($rows)||!array_is_list($rows)) return mod_sitemap__result('unavailable',200);
    foreach($rows as $d) if (is_array($d)&&($d['Url']??null)===$map) {
        $processing=match(strtolower(is_string($d['Status']??null)?$d['Status']:'')) {
            'success'=>'success','error','failed'=>'error','pending','processing'=>'pending',default=>'unknown'
        };
        return mod_sitemap__result('observed',200,['discovered'=>$d['UrlCount']??null,'submitted_at'=>$d['Submitted']??null,
            'downloaded_at'=>$d['LastCrawled']??null,'processing'=>$processing]);
    }
    return mod_sitemap__result('not_found',200);
}
// IndexNow has its own effect semantics, but shares the transport and receipts.
// A successful notification is not a search-index observation.
function mod_sitemap__indexnow(string $origin,array $secret,string $target,callable $request): array {
    $key=mod_sitemap__secrets('indexnow',$secret)['key'];
    $target=mod_sitemap__target($origin,$target);
    $url='https://api.indexnow.org/indexnow?'.http_build_query(['url'=>$target,'key'=>$key,'keyLocation'=>$origin.'/'.$key.'.txt'],'','&',PHP_QUERY_RFC3986);
    try {$r=$request($url,'GET',[],null);} catch(Throwable $e) {return mod_sitemap__result('unknown');}
    $http=mod_sitemap__count($r['http']??null)??0;
    if ($http===429) return mod_sitemap__result('quota',$http);
    if (in_array($http,[401,403],true)) return mod_sitemap__result('authorization',$http);
    if (($r['ok']??false)!==true||$http<200||$http===408||$http>=500||($http>=300&&$http<400)) return mod_sitemap__result('unknown',$http);
    return mod_sitemap__result(in_array($http,[200,202],true)?'accepted':'rejected',$http);
}
function mod_sitemap__execute(string $provider,string $origin,string $property,array $secret,string $action,?callable $request=null,string $target=''): array {
    mod_sitemap__validate_action($provider,$action,$target);
    if ($target!=='') mod_sitemap__target($origin,$target);
    $property=mod_sitemap__property($provider,$origin,$property);$secret=mod_sitemap__secrets($provider,$secret);
    $request??='mod_sitemap__transport';
    return match($provider) {
        'google'=>mod_sitemap__google($origin,$property,$secret,$action,$request,$target),
        'yandex'=>mod_sitemap__yandex($origin,$secret,$action,$request,$target),
        'bing'=>mod_sitemap__bing($origin,$secret,$action,$request,$target),
        'indexnow'=>mod_sitemap__indexnow($origin,$secret,$target,$request)
    };
}
