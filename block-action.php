<?php
require __DIR__.'/system/global.dat';
require_once DR.'/system/core/block-actions.php';
header('Cache-Control: private, no-store');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');http_response_code(405);exit;}
// A read-only author lookup reuses the authenticated block-action boundary.
// A malformed lookup must never fall through to a content write.
if (array_key_exists('author_lookup',$_POST)) {
    header('Content-Type: application/json; charset=UTF-8');
    try {
        if ($_POST['author_lookup']!=='1'||!in_array($_POST['act']??null,['content_submit','content_comment'],true)) throw new DomainException('Request denied.');
        $ctx=cms_block_action_context($_POST,$User,$Config);
        if ($ctx['block']['module_id']!=='@content') throw new DomainException('Request denied.');
        require_once DR.'/system/core/content-author-picker.php';
        if (!cms_rate_reserve('content-author-picker',(string)$User->id,60,60)) {http_response_code(429);echo '{"error":true}';exit;}
        $result=cms_transaction(cms_db(),static fn(PDO $db)=>cms_content_author_picker($db,$ctx['block'],$User,$_POST));
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    } catch(Throwable $e) {http_response_code(403);echo '{"error":true}';}
    exit;
}
if (($_POST['act']??null)==='form_submit') {
    require_once DR.'/system/core/content-form.php';
    cms_content_form_submit_http($_POST,$Config);
}
if (in_array($_POST['act']??null,['guest_chat_send','guest_chat_clear'],true)) {
    require_once DR.'/modules/ai-chat/guest.php';
    cms_chat_guest_http($_POST,$User,$Config);
}
if (($_POST['act']??null)==='inline_manage') {
    require_once DR.'/system/core/content-inline.php';
    cms_inline_http($_POST,$User,$Config);
}
try {$ctx=cms_block_action_context($_POST,$User,$Config);}
catch(Throwable $e){http_response_code(403);exit(cms_t('j0397'));}
try {
    $action=$_POST['act']??null;
    if (!is_string($action)) throw new InvalidArgumentException('Invalid block action.');
    $response=($ctx['provider']['action'])($ctx['block'],$User,$action,$_POST);
    if (($response['view']??null)==='chat-search'&&$ctx['block']['module_id']==='ai-chat'&&$action==='chat_search') {
        $form=cms_block_form($ctx['block'],cms_content_access_actor($User));
        if (!$form['allowed']) throw new DomainException('Conversation unavailable.');
        header('Content-Type: text/html; charset=UTF-8');
        header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
        require_once DR.'/system/core/theme-contract.php';
        $viewFile=cms_theme_source_file(cms_active_theme_root(),'blocks/chat-search.php');
        if ($viewFile===null) throw new RuntimeException('Chat search view unavailable.');
        $response['search']=cms_chat_search_links($response['search'],$ctx['path'],(int)$ctx['block']['id'],$response['chat'],cms_locale());
        require $viewFile;
        exit;
    }
    $result=$response['result']??'saved';
    if (!in_array($result,['saved','pending','error','limit','busy','unavailable'],true)) $result='error';
    $params=$response['params']??[];
} catch(Throwable $e) {
    error_log('CMS: block action failed: '.get_class($e));$result='error';$params=[];$response=[];
}
if($ctx['block']['module_id']==='ai-chat'&&cms_block_chat_response_requested($_POST))
    cms_block_chat_respond($ctx,$_POST,['result'=>$result,'params'=>$params,'message_id'=>$response['message_id']??null]);
header('Location: '.cms_block_return($ctx,$result,$params),true,303);exit;
