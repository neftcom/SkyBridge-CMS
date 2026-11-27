<?php
// The same saved connection is used by the admin UI, CLI and webhook.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
$action=$argv[1] ?? 'status';
if (!in_array($action,['status','connect','disconnect','remove','disable-local'],true) || count($argv)>2) {
    fwrite(STDERR,"Usage: php system/cli/telegram-digest.php [status|connect|disconnect|remove|disable-local]\n");exit(2);
}
define('DR',dirname(__DIR__,2));
require_once DR.'/modules/news-digest/bot-connection.php';
try {
    echo json_encode(sps_digest_bot_control($action),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR,"Команда не выполнена: ".($e instanceof RuntimeException||$e instanceof InvalidArgumentException?$e->getMessage():'ошибка обработки ответа').PHP_EOL);exit(1);
}
