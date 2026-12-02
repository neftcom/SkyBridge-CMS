<?php
require_once dirname(__DIR__).'/core/locale.php';
require_once __DIR__.'/policy.php';
require_once __DIR__.'/web-format.php';

// DNS pinning is required for a destination entered in the web interface.
// All answers must be global addresses; a rebinding cannot change cURL's IP.
function cms_ai_public_addresses(array $records): array {
    $ips=[];
    foreach($records as $record) {
        $ip=$record['ip']??$record['ipv6']??null;
        if ($ip===null) continue;
        if (!is_string($ip)||!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE)) throw new DomainException(cms_t('ai_endpoint_invalid'));
        $packed=inet_pton($ip);
        // Reject multicast, special-use transition and translation prefixes as well.
        if ($packed===false||(strlen($packed)===4&&ord($packed[0])>=224)||
            (strlen($packed)===16&&(ord($packed[0])&224)!==32))
            throw new DomainException(cms_t('ai_endpoint_invalid'));
        $ips[]=$ip;
    }
    if (!$ips) throw new DomainException(cms_t('ai_endpoint_invalid'));
    return array_values(array_unique($ips));
}
function cms_ai_public_resolve(string $url,?callable $lookup=null): array {
    $lookup??=dns_get_record(...);
    $host=parse_url($url,PHP_URL_HOST);
    if (!is_string($host)) throw new DomainException(cms_t('ai_endpoint_invalid'));
    $records=$lookup($host,DNS_A|DNS_AAAA);
    if (!is_array($records)) throw new DomainException(cms_t('ai_endpoint_invalid'));
    $ips=cms_ai_public_addresses($records);
    return [$host.':443:'.implode(',',array_map(static fn($ip)=>str_contains($ip,':')?'['.$ip.']':$ip,$ips))];
}
// Numeric usage only; never record a prompt, response body, credential,
// destination URL or raw HTTP headers. Provider-native counts are normalized.
function cms_ai_usage_metrics(array $result): array {
    $usage=$result['usage']??null;if (!is_array($usage)) return [];
    $fields=['prompt_tokens'=>$usage['prompt_tokens']??$usage['input_tokens']??null,
        'completion_tokens'=>$usage['completion_tokens']??$usage['output_tokens']??null,
        'reasoning_tokens'=>$usage['completion_tokens_details']['reasoning_tokens']??$usage['reasoning_tokens']??null,
        'total_tokens'=>$usage['total_tokens']??null];
    return array_filter($fields,static fn($v)=>is_int($v)&&$v>=0);
}
function cms_ai_track_id($value): ?string {
    return is_string($value)&&preg_match('/\A[A-Za-z0-9._:-]{1,128}\z/D',$value)?$value:null;
}
function cms_ai_transport_receipt(array $connection,string $operation,int $status,int $milliseconds,array $result,?string $track): void {
    // Diagnostic logging is deliberately separate from authorization and billing.
    $row=['provider'=>$connection['provider'],'model'=>$connection['model'],'operation'=>$operation,
        'status'=>$status,'elapsed_ms'=>$milliseconds]+cms_ai_usage_metrics($result);
    $key=$connection['key'];
    if ($track!==null&&($key===''||!str_contains($track,$key))) $row['track_id']=$track;
    if ($key!==''&&str_contains($row['model'],$key)) unset($row['model']);
    error_log('CMS AI '.json_encode($row,JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE));
}
final class CmsAiHttpException extends RuntimeException {
    public function __construct(public readonly int $status,public readonly ?int $retryAfter,string $message) {
        parent::__construct($message,$status);
    }
}
function cms_ai_retry_after(string $value,?int $now=null): ?int {
    $value=trim($value);
    if (preg_match('/\A[0-9]{1,9}\z/D',$value)) return (int)$value;
    if (!preg_match('/\A(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun), [0-9]{2} (?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) [0-9]{4} [0-9]{2}:[0-9]{2}:[0-9]{2} GMT\z/D',$value)) return null;
    $date=DateTimeImmutable::createFromFormat('!D, d M Y H:i:s \G\M\T',$value,new DateTimeZone('UTC'));
    if ($date===false||$date->format('D, d M Y H:i:s \G\M\T')!==$value) return null;
    return max(0,$date->getTimestamp()-($now??time()));
}
function sps_ai_request($connection,$url,$payload=null) {
    $start=hrtime(true);
    $operation=$payload===null?'models':($url===$connection['url']?'completion':'web');
    $deadline=$start+25_000_000_000;
    // Only the read-only catalogue request can be retried automatically.
    // Replaying an ambiguous completion/tool POST can bill twice.
    for($attempt=0;;++$attempt) {
        $reply=cms_ai_request_once($connection,$url,$payload,max(1,(int)ceil(($deadline-hrtime(true))/1_000_000_000)));
        [$status,$body,$error,$track,$retryAfter]=$reply;
        $retry=$payload===null&&$attempt<2&&($status===429||($status>=500&&$status<=599)||
            ($status===0&&in_array($error,[5,6,7,28,55,56],true)));
        $delay=$retryAfter??(1<<$attempt);
        if (!$retry||hrtime(true)+($delay+1)*1_000_000_000>=$deadline) break;
        if ($delay>0) usleep($delay*1_000_000);
    }
    $result=json_decode($body,true);
    cms_ai_transport_receipt($connection,$operation,$status,(int)round((hrtime(true)-$start)/1_000_000),is_array($result)?$result:[],$track);
    if ($error!==0) throw new RuntimeException(cms_t('ai_transport_failed'));
    if ($status!==200) throw new CmsAiHttpException($status,$retryAfter,match ($status) {
        401,403=>cms_t('ai_access_rejected'),
        402=>cms_t('ai_balance'),
        429=>cms_t('ai_rate_limit'),
        default=>sprintf(cms_t('ai_http_rejected'),$status)
    });
    if (!is_array($result)||isset($result['error'])) throw new RuntimeException(cms_t('ai_invalid_response'));
    return $result;
}
function cms_ai_request_once(array $connection,string $url,?array $payload,int $timeout): array {
    if (!function_exists('curl_init')) throw new RuntimeException(cms_t('ai_curl_required'));
    if (!cms_ai_transport_url($connection,$url)) throw new RuntimeException(cms_t('ai_endpoint_invalid'));
    $key=$connection['key'];
    if (preg_match('/[\r\n]/',$key)) throw new RuntimeException(cms_t('ai_key_format'));
    $ch=curl_init($url);
    $body='';$track=null;$retryAfter=null;$headers=['Accept: application/json'];
    $adapter=cms_ai_adapter($connection);
    if (($adapter['protocol']??null)==='anthropic') {
        $headers[]='anthropic-version: 2023-06-01';$headers[]='x-api-key: '.$key;
    } elseif ($key!=='') $headers[]='Authorization: Bearer '.$key;
    if ($connection['provider']==='compatible'&&empty($connection['server_key'])) {
        if (!cms_ai_custom_url($connection['url'])) throw new DomainException(cms_t('ai_endpoint_invalid'));
        curl_setopt_array($ch,[CURLOPT_RESOLVE=>cms_ai_public_resolve($url),CURLOPT_PROXY=>'',
            CURLOPT_PROTOCOLS_STR=>'https',CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
    }
    if ($payload!==null) {
        $headers[]='Content-Type: application/json';
        curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($payload,JSON_THROW_ON_ERROR));
    }
    curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>$headers,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>min(5,$timeout),CURLOPT_TIMEOUT=>$timeout,
        CURLOPT_HEADERFUNCTION=>static function($ch,$line) use (&$track,&$retryAfter) {
            if (preg_match('/^X-Msh-Track-Id:\s*([^\r\n]+)\s*$/iD',trim($line),$m)) $track=cms_ai_track_id(trim($m[1]));
            if (preg_match('/^Retry-After:\s*([^\r\n]+)$/iD',trim($line),$m)) $retryAfter=cms_ai_retry_after($m[1]);
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION=>static function($ch,$part) use (&$body) {
            if (strlen($body)+strlen($part)>262144) return 0;
            $body.=$part; return strlen($part);
        }]);
    curl_exec($ch);
    return [(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE),$body,curl_errno($ch),$track,$retryAfter];
}
function sps_ai_list_models(array $c,?callable $request=null): array {
    $request??=sps_ai_request(...);
    if (empty($c['configured'])) throw new RuntimeException(cms_t('ai_save_model_key'));
    $result=$request($c,cms_ai_models_endpoint($c));
    $rows=$result['data']??null;
    if (!is_array($rows)||!array_is_list($rows)) throw new RuntimeException(cms_t('ai_invalid_response'));
    $ids=[];
    foreach($rows as $row) {
        if (!is_array($row)) continue;
        try {$id=sps_ai_profile_model($row['id']??null);} catch(InvalidArgumentException $e) {continue;}
        $ids[$id]=$id;
    }
    return cms_ai_sorted_model_ids(array_values($ids));
}
function sps_ai_check($c,?callable $request=null) {
    if (!in_array($c['model'],sps_ai_list_models($c,$request),true)) throw new RuntimeException(cms_t('ai_model_missing'));
}
// Every supported inference call has an owner and a declared task. The
// module never receives a connection object or API key. Call these entrypoints
// directly from a reviewed file in the declaring package, not a shared wrapper.
function cms_ai_model(string $module,string $task,array $messages,?string $expected=null): string {
    if (in_array($task,['web-search','web-fetch'],true)) throw new DomainException(cms_t('access_denied'));
    $file=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'';
    cms_ai_check_caller($module,$file);
    return cms_ai_exchange($messages,static fn()=>cms_ai_resolve($module,$task),'sps_ai_request',$expected);
}

// A tool uses the same reviewed profile and grant, never a separate secret.
function cms_ai_web(string $module,string $task,array $input,string $stamp): array {
    cms_ai_check_caller($module,debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    return cms_ai_web_exchange($task,$input,$stamp,static fn()=>cms_ai_resolve($module,$task),'sps_ai_request');
}
