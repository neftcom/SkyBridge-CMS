<?php
// Internal companion of transport.php.
// Shared anonymous HTTPS document reader. Consumers authorize each URL;
// the kernel owns DNS pinning, transport, bounded retries and redirects.
// No credentials, proxy profile, cookies or arbitrary headers are accepted.
// The resolver, attempt and monotonic clock are trusted fixture seams only.
final class CmsPublicReadFailure extends RuntimeException {
    public function __construct(public readonly string $reason,public readonly int $http=0,public readonly int $errno=0,public readonly bool $oversize=false) {
        parent::__construct('Public HTTPS read failed: '.$reason);
    }
}
function cms_net_public_read(string $url,callable $authorize,int $budgetMs,int $limit,string $agent,string $family='auto',
    ?callable $resolve=null,?callable $attempt=null,?callable $clock=null,int $maxHops=4): array {
    if($budgetMs<1||$limit<1||$maxHops<1||!in_array($family,['auto','IPv4','IPv6'],true)) throw new InvalidArgumentException('Invalid public read policy.');
    if(function_exists('cms_db_exists')&&cms_db_exists()&&cms_db()->inTransaction())
        throw new LogicException('Public read requires idle database.');
    $clock??=static fn()=>hrtime(true)/1000000;
    $resolve??=static fn($host)=>cms_net_public_dns('https://'.$host.'/');
    $attempt??=static fn($url,$host,$ip,$timeout)=>cms_net_attempt($url,'GET',[],null,
        ['trust'=>'public-dns','ips'=>[$ip],'family'=>$family,'connect_ms'=>min(4000,$timeout),
            'timeout_ms'=>$timeout,'limit'=>$limit,'agent'=>$agent,'decode'=>true]);
    $deadline=$clock()+$budgetMs;$seen=[];
    for($hop=0;$hop<$maxHops;++$hop) {
        $url=$authorize($url);
        $host=cms_net_public_host($url);
        if(isset($seen[$url])) throw new CmsPublicReadFailure('redirect-loop');
        $seen[$url]=true;
        if($deadline<=$clock()) throw new CmsPublicReadFailure('timeout');
        try {
            $answers=$resolve($host);
            if(!is_array($answers)) throw new DomainException('Invalid DNS answers.');
            $ips=cms_net_public_ips($answers,$family);
        } catch(DomainException $e) {throw new CmsPublicReadFailure('dns');}
        $redirect=false;
        foreach($ips as $index=>$ip) {
            $remaining=(int)($deadline-$clock());
            if($remaining<=0) throw new CmsPublicReadFailure('timeout');
            // Share the remaining budget without treating an address batch
            // as a product-level limit on the number of sources.
            $timeout=min(10000,max(1,intdiv($remaining,min(3,count($ips)-$index))));
            $result=$attempt($url,$host,$ip,$timeout);
            if($deadline<$clock()) throw new CmsPublicReadFailure('timeout');
            $http=(int)$result['http'];$errno=(int)$result['errno'];$large=(bool)$result['oversize'];
            if($result['ok']&&!$large&&$http===200)
                return ['body'=>$result['body'],'url'=>$url,'type'=>$result['type']];
            if($result['ok']&&!$large&&is_string($result['redirect'])&&$result['redirect']!==''&&in_array($http,[301,302,303,307,308],true)) {
                $url=$result['redirect'];$redirect=true;break;
            }
            if($index+1<count($ips)&&cms_net_retryable($http,$errno,true,$large,[7,28,52,55,56])) continue;
            throw new CmsPublicReadFailure('response',$http,$errno,$large);
        }
        if(!$redirect) throw new CmsPublicReadFailure('response');
    }
    throw new CmsPublicReadFailure('redirect-budget');
}
