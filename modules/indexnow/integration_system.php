<?php
if (!defined('DR')) {http_response_code(404);exit;}
if (in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)
    && preg_match('~^/([a-zA-Z0-9-]{8,128})\.txt$~D',parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH),$requestKey)) {
    $indexNowStore=new EngineStorage('module.indexnow');
    $configuredKey=$indexNowStore->get('key');
    if (is_string($configuredKey) && hash_equals($configuredKey,$requestKey[1])) {
        header('Content-Type: text/plain; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD']==='GET') echo $configuredKey;
        exit;
    }
}
