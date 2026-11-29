<?php
require __DIR__.'/system/global.dat';
require_once DR.'/system/core/block-actions.php';
header('Cache-Control: private, no-store');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');http_response_code(405);exit;}
if (($_POST['act']??null)==='form_submit') {
    require_once DR.'/system/core/content-form.php';
    cms_content_form_submit_http($_POST,$Config);
}
if (in_array($_POST['act']??null,['guest_chat_send','guest_chat_clear'],true)) {
    require_once DR.'/modules/ai-chat/guest.php';
    cms_chat_guest_http($_POST,$User,$Config);
}
try {$ctx=cms_block_action_context($_POST,$User,$Config);}
catch(Throwable $e){http_response_code(403);exit(cms_t('unavailable'));}
try {
    $action=$_POST['act']??null;
    if (!is_string($action)) throw new InvalidArgumentException('Invalid block action.');
    $response=($ctx['provider']['action'])($ctx['block'],$User,$action,$_POST);
    if (($response['view']??null)==='chat-search'&&$ctx['block']['module_id']==='ai-chat'&&$action==='chat_search') {
        $form=cms_block_form($ctx['block']);
        if (!$form['allowed']) throw new DomainException('Conversation unavailable.');
        header('Content-Type: text/html; charset=UTF-8');
        header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
        require DR.'/templates/base-minimal/blocks/chat-search.php';
        exit;
    }
    $result=$response['result']??'saved';
    if (!in_array($result,['saved','pending','error','limit','busy','unavailable'],true)) $result='error';
    $params=$response['params']??[];
} catch(Throwable $e) {
    error_log('CMS: block action failed: '.get_class($e));$result='error';$params=[];
}
header('Location: '.cms_block_return($ctx,$result,$params),true,303);exit;
