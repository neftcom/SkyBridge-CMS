<?php
require_once __DIR__.'/network/transport.php';
require_once __DIR__.'/network/profiles.php';
// Provider-only HTTPS transport. Never display or log a URL or raw cURL error:
// Telegram's request URL contains its bot token.
function sps_bot_network_host(string $service): string {
    return match($service) {
        'telegram','digest'=>'api.telegram.org',
        'max'=>'platform-api2.max.ru',
        default=>throw new InvalidArgumentException('Неизвестный сервис.')
    };
}
function sps_bot_network_error(int $errno): string {
    return match($errno) {
        5=>'Не удалось разрешить имя прокси хостинга',
        6=>'DNS не смог определить адрес API',
        7=>'Не удалось установить TCP-соединение с API',
        23=>'Не удалось принять ответ API (ошибка записи или слишком большой ответ)',
        28=>'Истекло время ожидания сетевого запроса',
        35=>'Ошибка согласования защищенного TLS-соединения',
        51,60=>'Не удалось проверить SSL-сертификат API',
        52=>'Сервис закрыл соединение без HTTP-ответа',
        55,56=>'Ошибка передачи данных по сети',
        58,77=>'Ошибка локальных TLS-сертификатов или хранилища доверенных сертификатов',
        default=>'Сетевой запрос не завершен'
    };
}
// Do not retry an uncertain publication, contact delivery or webhook mutation.
// DNS and TCP connect errors occur before the request can be sent.
function sps_bot_network_retry(int $errno,bool $readOnly): bool {
    return cms_net_retryable(0,$errno,$readOnly,false,[28,35,52,55,56],true);
}
function sps_bot_network_attempt(string $url,string $method,array $headers,?string $body,string $family,int $timeout=15,?array $network=null): array {
    if (!function_exists('curl_init')) throw new RuntimeException('Для подключения требуется PHP cURL.');
    $p=cms_net_url_parts($url);
    if (!in_array($p['host'],[sps_bot_network_host('telegram'),sps_bot_network_host('max')],true)||isset($p['port']))
        throw new InvalidArgumentException('Недопустимый адрес API.');
    $target=$p['host']===sps_bot_network_host('telegram')?'telegram':'max';
    $network??=cms_network_snapshot($target);
    cms_network_assert($network,$target);
    $reply=cms_net_attempt($url,$method,$headers,$body,['connect_ms'=>5000,'timeout_ms'=>$timeout*1000,'limit'=>1048576,'family'=>$family,'route'=>$network['route']]);
    // A changed route must not be used by a transparent retry. A caller
    // whose send was already attempted treats such a result as uncertain.
    cms_network_assert($network,$target);
    return ['errno'=>$reply['errno'],'http'=>$reply['http'],
        'value'=>json_decode($reply['body'],true,64,JSON_BIGINT_AS_STRING),'family'=>$family];
}
// The alternate address family is attempted only when safe. Prefer IPv4 for
// Telegram on shared hosting; automatic selection remains available as fallback.
function sps_bot_network_run(callable $attempt,bool $readOnly,string $first='auto'): array {
    $result=$attempt($first);
    $last=$result;
    if ($result['http']===0&&$result['errno']!==0&&sps_bot_network_retry($result['errno'],$readOnly))
        $last=$attempt($first==='IPv4'?'auto':'IPv4');
    if ($last['errno']!==0) {
        $message=$last['family'].': '.sps_bot_network_error($last['errno']).' (cURL '.$last['errno'].').';
        if ($last['family']!==$result['family'])
            $message=$result['family'].': '.sps_bot_network_error($result['errno']).' (cURL '.$result['errno'].'). '.$message;
        throw new RuntimeException($message);
    }
    return [$last['http'],$last['value']];
}
function sps_bot_http(string $url,string $method,array $headers,?string $body=null,bool $readOnly=false): array {
    if (function_exists('cms_db_exists')&&cms_db_exists()&&cms_db()->inTransaction())
        throw new LogicException('Bot HTTP requires no database transaction.');
    $host=parse_url($url,PHP_URL_HOST);
    if($host===sps_bot_network_host('telegram')) $target='telegram';
    elseif($host===sps_bot_network_host('max')) $target='max';
    else throw new InvalidArgumentException('Unknown bot API destination.');
    $network=cms_network_snapshot($target);
    $first=$target==='telegram'?'IPv4':'auto';
    return sps_bot_network_run(static fn($family)=>sps_bot_network_attempt($url,$method,$headers,$body,$family,15,$network),$readOnly,$first);
}
// Public provider endpoint only: no bot token, no incoming data sent elsewhere.
// HTTP response, even an error/redirect, proves an HTTPS exchange, not bot access.
function sps_bot_network_diagnose(string $service,?callable $attempt=null): array {
    $url='https://'.sps_bot_network_host($service).'/';
    if($attempt===null) {
        $network=cms_network_snapshot($service==='digest'?'telegram':$service);
        $attempt=static fn($family)=>sps_bot_network_attempt($url,'GET',[],null,$family,6,$network);
    }
    $rows=[];
    foreach (['auto','IPv4','IPv6'] as $family) {
        $r=$attempt($family);
        $rows[]=['family'=>$family,'ok'=>$r['errno']===0 && $r['http']>=100,
            'message'=>$r['errno']===0?'HTTP '.$r['http'].' — получен ответ HTTPS.'
                :sps_bot_network_error($r['errno']).' (cURL '.$r['errno'].').'];
    }
    return $rows;
}
