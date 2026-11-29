<?php
require_once __DIR__.'/policy.php';
require_once __DIR__.'/web-format.php';

function cms_ai_endpoint_url($value): bool {
    if (!is_string($value)||$value===''||preg_match('~[\x00-\x20\x7f\\\\<>"\x27]~',$value)) return false;
    $parts=parse_url($value);
    return is_array($parts)&&in_array($parts['scheme']??'',['https','http'],true)&&!empty($parts['host'])&&!isset($parts['user'])&&!isset($parts['pass'])&&!isset($parts['fragment']);
}
function sps_ai_request($connection,$url,$payload=null) {
    if (!function_exists('curl_init')) throw new RuntimeException('Для подключения модели требуется расширение PHP cURL.');
    if (!cms_ai_endpoint_url($url) || (parse_url($url,PHP_URL_SCHEME)!=='https'
        && !in_array(parse_url($url,PHP_URL_HOST),['localhost','127.0.0.1','[::1]'],true))) {
        throw new RuntimeException('Укажите адрес модели с HTTPS или локальный адрес сервера.');
    }
    $key=$connection['key'];
    if (preg_match('/[\r\n]/',$key)) throw new RuntimeException('Ошибка настройки ключа модели.');
    $ch=curl_init($url);
    $body=''; $headers=['Accept: application/json'];
    if ($key!=='') $headers[]='Authorization: Bearer '.$key;
    if ($payload!==null) {
        $headers[]='Content-Type: application/json';
        curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($payload,JSON_THROW_ON_ERROR));
    }
    curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>$headers,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>25,
        CURLOPT_WRITEFUNCTION=>static function($ch,$part) use (&$body) {
            if (strlen($body)+strlen($part)>262144) return 0;
            $body.=$part; return strlen($part);
        }]);
    if (!curl_exec($ch)) throw new RuntimeException('Не удалось связаться с сервисом ИИ. Проверьте соединение сервера.');
    $status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    if ($status!==200) throw new RuntimeException(match ($status) {
        401,403=>'Сервис ИИ отклонил ключ или доступ к модели.',
        402=>'Недостаточно средств на балансе API.',
        429=>'Достигнут лимит запросов. Повторите позднее.',
        default=>'Сервис ИИ отклонил запрос (HTTP '.(int)$status.').'
    });
    $result=json_decode($body,true);
    if (!is_array($result)) throw new RuntimeException('Сервис ИИ вернул некорректный ответ.');
    return $result;
}
function sps_ai_check($c,$request='sps_ai_request') {
    if (!$c['model'] || ($c['deepseek'] && !$c['key'])) throw new RuntimeException('Сначала сохраните модель и ключ.');
    if (!str_ends_with($c['url'],'/chat/completions')) throw new RuntimeException('Для проверки нужен совместимый адрес /chat/completions.');
    $result=$request($c,substr($c['url'],0,-strlen('/chat/completions')).'/models');
    if (!in_array($c['model'],array_column($result['data'] ?? [],'id'),true)) throw new RuntimeException('Выбранной модели нет в списке доступных для ключа.');
}
// Every supported inference call has an owner and a declared task. The
// module never receives a connection object or API key.
function cms_ai_model(string $module,string $task,array $messages): string {
    if (in_array($task,['web-search','web-fetch'],true)) throw new DomainException('Web tasks do not authorize inference.');
    $file=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'';
    cms_ai_check_caller($module,$file);
    return cms_ai_exchange($messages,static fn()=>cms_ai_resolve($module,$task),'sps_ai_request');
}

// A tool uses the same reviewed profile and grant, never a separate secret.
function cms_ai_web(string $module,string $task,array $input,string $stamp): array {
    cms_ai_check_caller($module,debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    return cms_ai_web_exchange($task,$input,$stamp,static fn()=>cms_ai_resolve($module,$task),'sps_ai_request');
}
