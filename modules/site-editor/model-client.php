<?php
require_once dirname(__DIR__).'/newstape/related.php';
function sps_editor_model($messages) {
    if (!function_exists('curl_init')) throw new RuntimeException('Для подключения модели требуется расширение PHP cURL.');
    $model=getenv('SPS_NEWS_AI_MODEL');$url=getenv('SPS_NEWS_AI_URL');$key=getenv('SPS_NEWS_AI_KEY');
    if (!$model || !$url) throw new RuntimeException('Задайте SPS_NEWS_AI_MODEL и SPS_NEWS_AI_URL в окружении сервера.');
    if (!sps_news_web_url($url) || (parse_url($url,PHP_URL_SCHEME)!=='https' && !in_array(parse_url($url,PHP_URL_HOST),['localhost','127.0.0.1','[::1]'],true))) throw new RuntimeException('Укажите HTTPS endpoint модели или loopback на сервере.');
    if ($key && preg_match('/[\r\n]/',$key)) throw new RuntimeException('Ошибка настройки ключа модели.');
    $ch=curl_init($url);$buf='';$headers=['Content-Type: application/json'];
    if($key)$headers[]='Authorization: Bearer '.$key;
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>$headers,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>25,
        CURLOPT_POSTFIELDS=>json_encode(['model'=>$model,'messages'=>$messages,'response_format'=>['type'=>'json_object']],JSON_THROW_ON_ERROR),
        CURLOPT_WRITEFUNCTION=>static function($ch,$part) use (&$buf) {if(strlen($buf)+strlen($part)>262144)return 0;$buf.=$part;return strlen($part); }]);
    if(!curl_exec($ch) || curl_getinfo($ch,CURLINFO_RESPONSE_CODE)!==200) throw new RuntimeException('Модель недоступна или отклонила запрос.');
    return json_decode($buf,true)['choices'][0]['message']['content'] ?? '';
}
