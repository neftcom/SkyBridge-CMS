<?php
require_once __DIR__.'/profile-format.php';
// Internal HTTP transport. The trusted caller owns endpoint authorization,
// credentials, operation policy and response parsing. Never pass request
// parameters or a module manifest as a transport policy. No automatic replay.
function cms_net_public_ip($ip,string $family='auto'): bool {
    if (!is_string($ip)||!in_array($family,['auto','IPv4','IPv6'],true)) return false;
    $flag=match($family) {'IPv4'=>FILTER_FLAG_IPV4,'IPv6'=>FILTER_FLAG_IPV6,default=>0};
    if (!filter_var($ip,FILTER_VALIDATE_IP,$flag|FILTER_FLAG_GLOBAL_RANGE)) return false;
    $packed=inet_pton($ip);
    return $packed!==false&&(strlen($packed)===4?ord($packed[0])<224:(strlen($packed)===16&&(ord($packed[0])&224)===32));
}
function cms_net_public_ips(array $ips,string $family='auto'): array {
    if (!$ips) throw new DomainException('No public DNS answers.');
    foreach($ips as $ip) if (!cms_net_public_ip($ip,$family)) throw new DomainException('Nonpublic DNS answer.');
    return array_values(array_unique($ips));
}
function cms_net_url_parts(string $url,bool $operator=false): array {
    if (preg_match('~[\x00-\x20\x7f\\\\<>"\x27]~',$url)) throw new InvalidArgumentException('Invalid network endpoint.');
    $p=parse_url($url);
    if (!is_array($p)||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])||
        (($p['scheme']??'')!=='https'&&!($operator&&($p['scheme']??'')==='http'&&in_array($p['host'],['localhost','127.0.0.1','[::1]'],true))))
        throw new InvalidArgumentException('Invalid network endpoint.');
    return $p;
}
function cms_net_public_host(string $url): string {
    $p=cms_net_url_parts($url);
    if (($p['port']??443)!==443||strlen($p['host'])>253||!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z][a-z0-9-]{0,61}[a-z0-9]|[a-z])$/iD',$p['host']))
        throw new InvalidArgumentException('Invalid public DNS host.');
    return $p['host'];
}
function cms_net_pin(string $url,array $ips,string $family='auto'): array {
    $host=cms_net_public_host($url);$ips=cms_net_public_ips($ips,$family);
    return [$host.':443:'.implode(',',array_map(static fn(string $ip)=>str_contains($ip,':')?'['.$ip.']':$ip,$ips))];
}
function cms_net_public_dns(string $url,?callable $lookup=null): array {
    $host=cms_net_public_host($url);
    $lookup??=dns_get_record(...);$records=$lookup($host,DNS_A|DNS_AAAA);
    if (!is_array($records)) throw new DomainException('DNS resolution failed.');
    $ips=[];foreach($records as $record) {
        if (!is_array($record)) throw new DomainException('Invalid DNS answer.');
        $ip=$record['ip']??$record['ipv6']??null;
        if ($ip!==null) $ips[]=$ip;
    }
    return cms_net_public_ips($ips);
}
// Security classes are independent of provider/module names. Each consumer
// declares its own timeout, budget, response representation and exact URL.
function cms_net_plan(string $url,string $method,array $headers,?string $body,array $policy): array {
    $defaults=['trust'=>'https','family'=>'auto','ips'=>[],'response'=>'body','agent'=>null,'decode'=>false,'capture'=>[],'route'=>null];
    $keys=['connect_ms','timeout_ms','limit',...array_keys($defaults)];
    if (array_diff(array_keys($policy),$keys)||array_diff(['connect_ms','timeout_ms','limit'],array_keys($policy))) throw new InvalidArgumentException('Invalid transport policy.');
    $p=$policy+$defaults;$trust=$p['trust'];$family=$p['family'];$mode=$p['response'];
    if (!in_array($trust,['https','public-dns','operator'],true)||!in_array($family,['auto','IPv4','IPv6'],true)||
        !in_array($mode,['body','sink','discard'],true)||!is_int($p['connect_ms'])||$p['connect_ms']<1||!is_int($p['timeout_ms'])||$p['timeout_ms']<1||
        ($p['limit']===null?$mode!=='discard':(!is_int($p['limit'])||$p['limit']<0))||!is_array($p['ips'])||!array_is_list($p['ips'])||
        !is_bool($p['decode'])||($p['agent']!==null&&(!is_string($p['agent'])||preg_match('/[\x00-\x1f\x7f]/',$p['agent'])))||
        !is_array($p['capture'])||!array_is_list($p['capture'])) throw new InvalidArgumentException('Invalid transport policy.');
    $route=$p['route'];
    if($route!==null) {
        if($trust!=='https'||!is_array($route)) throw new InvalidArgumentException('Proxy route not allowed for this trust class.');
        $route=cms_network_route($route);
    }
    $parts=cms_net_url_parts($url,$trust==='operator');
    if (!in_array($method,['GET','HEAD','POST','PUT','PATCH','DELETE'],true)||(in_array($method,['GET','HEAD'],true)&&$body!==null)||!array_is_list($headers)) throw new InvalidArgumentException('Invalid network request.');
    foreach($headers as $header) if (!is_string($header)||!preg_match('/^[A-Za-z0-9!#$%&\x27*+.^_`|~-]+:[\x20-\x7e\x80-\xff]*$/D',$header)||preg_match('/^(?:host|content-length|transfer-encoding|connection|proxy-authorization):/i',$header))
        throw new InvalidArgumentException('Invalid network header.');
    foreach($p['capture'] as $name) if (!is_string($name)||!preg_match('/^[a-z0-9-]+$/D',$name)||in_array($name,['authorization','proxy-authorization','cookie','set-cookie'],true)) throw new InvalidArgumentException('Invalid response header selection.');
    if ($trust==='public-dns') $resolve=cms_net_pin($url,$p['ips'],$family);
    else {
        if ($p['ips']) throw new InvalidArgumentException('Unexpected DNS override.');
        $resolve=[];
        if ($parts['scheme']==='http'&&$parts['host']==='localhost') $resolve=['localhost:'.($parts['port']??80).':127.0.0.1,[::1]'];
    }
    return ['protocol'=>$parts['scheme'],'resolve'=>$resolve,'direct'=>$trust==='public-dns'||$parts['scheme']==='http'||($route['mode']??null)==='direct','family'=>$family,'route'=>$route,
        'connect_ms'=>min($p['connect_ms'],$p['timeout_ms']),'timeout_ms'=>$p['timeout_ms'],'limit'=>$p['limit'],'response'=>$mode,
        'agent'=>$p['agent'],'decode'=>$p['decode'],'capture'=>$p['capture']];
}
// Shared bounded response collector, including streamed release archives. A
// refused chunk never reaches the destination writer. Header values from
// previous HTTP status blocks (proxy, interim response) are discarded.
final class CmsNetResponse {
    private string $body='';private int $bytes=0;private bool $oversize=false;private array $headers=[];
    public function __construct(private array $plan,private $sink=null) {
        if (($plan['response']==='sink')!==is_callable($sink)) throw new InvalidArgumentException('Invalid network response sink.');
    }
    public function write(string $part): int {
        $n=strlen($part);
        if ($this->oversize||$n>($this->plan['limit']??PHP_INT_MAX)-$this->bytes) {$this->oversize=true;return 0;}
        if ($this->plan['response']==='sink') ($this->sink)($part);
        elseif ($this->plan['response']==='body') $this->body.=$part;
        $this->bytes+=$n;return $n;
    }
    public function header(string $line): int {
        if (!$this->plan['capture']) return strlen($line);
        if (preg_match('~^HTTP/\S+\s+\d{3}\b~i',$line)) $this->headers=[];
        elseif (strlen($line)<=4096&&preg_match('/^([A-Za-z0-9-]+):[ \t]*([^\r\n]*)$/D',rtrim($line,"\r\n"),$m)) {
            $key=strtolower($m[1]);
            if (in_array($key,$this->plan['capture'],true)&&!preg_match('/[\x00-\x1f\x7f]/',trim($m[2]))) $this->headers[$key]=trim($m[2]);
        }
        return strlen($line);
    }
    public function result(): array {return ['body'=>$this->body,'bytes'=>$this->bytes,'oversize'=>$this->oversize,'headers'=>$this->headers];}
}
// Map the closed profile contract to cURL internally. Explicit routes
// ignore environment proxy bypass lists. TLS to both HTTPS endpoints and
// HTTPS proxies is mandatory; no arbitrary cURL options are accepted.
function cms_net_proxy_options(array $raw): array {
    $r=cms_network_route($raw);$mode=$r['mode'];
    if($mode==='environment') return [];
    if($mode==='direct') return [CURLOPT_PROXY=>''];
    $type=match($mode) {'http'=>'CURLPROXY_HTTP','https'=>'CURLPROXY_HTTPS','socks5'=>'CURLPROXY_SOCKS5','socks5h'=>'CURLPROXY_SOCKS5_HOSTNAME'};
    $required=['CURLOPT_PROXYTYPE','CURLOPT_NOPROXY',$type];
    if(in_array($mode,['http','https'],true)) $required[]='CURLOPT_HTTPPROXYTUNNEL';
    if($mode==='https') array_push($required,'CURLOPT_PROXY_SSL_VERIFYPEER','CURLOPT_PROXY_SSL_VERIFYHOST');
    if($r['user']!=='') array_push($required,'CURLOPT_PROXYUSERNAME','CURLOPT_PROXYPASSWORD');
    foreach($required as $name) if(!defined($name)) throw new RuntimeException('Configured proxy mode unavailable in this cURL runtime.');
    $host=str_contains($r['host'],':')?'['.$r['host'].']':$r['host'];
    $out=[CURLOPT_PROXY=>$host.':'.$r['port'],CURLOPT_PROXYTYPE=>constant($type),CURLOPT_NOPROXY=>''];
    if(in_array($mode,['http','https'],true)) $out[CURLOPT_HTTPPROXYTUNNEL]=true;
    if($mode==='https') {$out[CURLOPT_PROXY_SSL_VERIFYPEER]=true;$out[CURLOPT_PROXY_SSL_VERIFYHOST]=2;}
    if($r['user']!=='') {$out[CURLOPT_PROXYUSERNAME]=$r['user'];$out[CURLOPT_PROXYPASSWORD]=$r['password'];}
    return $out;
}
function cms_net_attempt(string $url,string $method,array $headers,?string $body,array $policy,?callable $sink=null): array {
    $plan=cms_net_plan($url,$method,$headers,$body,$policy);
    $response=new CmsNetResponse($plan,$sink);
    if (!function_exists('curl_init')) throw new RuntimeException('HTTPS transport unavailable.');
    $ch=curl_init($url);
    if (!$ch) throw new RuntimeException('Could not initialize transport.');
    try {
        $options=[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT_MS=>$plan['connect_ms'],CURLOPT_TIMEOUT_MS=>$plan['timeout_ms'],
            CURLOPT_IPRESOLVE=>match($plan['family']) {'auto'=>CURL_IPRESOLVE_WHATEVER,'IPv4'=>CURL_IPRESOLVE_V4,'IPv6'=>CURL_IPRESOLVE_V6},
            CURLOPT_WRITEFUNCTION=>static fn($ch,string $part)=>$response->write($part),
            CURLOPT_HEADERFUNCTION=>static fn($ch,string $line)=>$response->header($line)];
        if (defined('CURLOPT_PROTOCOLS_STR')) $options[constant('CURLOPT_PROTOCOLS_STR')]=$plan['protocol'];
        else $options[CURLOPT_PROTOCOLS]=$plan['protocol']==='https'?CURLPROTO_HTTPS:CURLPROTO_HTTP;
        if ($method==='HEAD') $options[CURLOPT_NOBODY]=true;
        if ($plan['direct']) $options[CURLOPT_PROXY]='';
        if($plan['route']!==null) $options+=cms_net_proxy_options($plan['route']);
        if ($plan['resolve']) $options[CURLOPT_RESOLVE]=$plan['resolve'];
        if ($plan['agent']!==null) $options[CURLOPT_USERAGENT]=$plan['agent'];
        if ($plan['decode']) $options[CURLOPT_ENCODING]='';
        if ($body!==null) $options[CURLOPT_POSTFIELDS]=$body;
        if (!curl_setopt_array($ch,$options)) throw new RuntimeException('Could not configure transport.');
        $ok=curl_exec($ch)!==false;$errno=curl_errno($ch);
        return ['ok'=>$ok,'errno'=>$ok?0:($errno?:-1),'http'=>(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE),
            'redirect'=>(string)curl_getinfo($ch,CURLINFO_REDIRECT_URL),'type'=>(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE)]+$response->result();
    } finally {curl_close($ch);}
}
// The only retry classifier. A consumer chooses narrower read-only errors,
// eligible HTTP statuses and whether DNS/TCP failures can retry a write.
// A write is never replayed after an ambiguous error or an HTTP response.
function cms_net_retryable(int $http,int $errno,bool $readOnly,bool $oversize,array $readErrors,bool $preconnect=false,bool $httpBackoff=false): bool {
    if ($oversize) return false;
    if ($http===0&&$preconnect&&in_array($errno,[6,7],true)) return true;
    if (!$readOnly) return false;
    return ($http===0&&in_array($errno,$readErrors,true))||($httpBackoff&&$errno===0&&($http===429||($http>=500&&$http<=599)));
}

require_once __DIR__.'/public-read.php';
