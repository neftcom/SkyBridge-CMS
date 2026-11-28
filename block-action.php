<?php
require __DIR__.'/system/global.dat';
require_once DR.'/system/core/block-actions.php';
header('Cache-Control: private, no-store');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');http_response_code(405);exit;}
try {$ctx=cms_block_action_context($_POST,$User,$Config);}
catch(Throwable $e){http_response_code(403);exit(cms_t('unavailable'));}
try {
    $response=($ctx['provider']['action'])($ctx['block'],$User,$act,$_POST);
    $result=$response['result']??'saved';
    if (!in_array($result,['saved','pending','error','limit','busy','unavailable'],true)) $result='error';
    $params=$response['params']??[];
} catch(Throwable $e) {
    error_log('CMS: block action failed: '.get_class($e));$result='error';$params=[];
}
header('Location: '.cms_block_return($ctx,$result,$params),true,303);exit;
